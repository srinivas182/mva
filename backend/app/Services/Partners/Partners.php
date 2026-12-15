<?php

namespace App\Services\Partners;

use App\Enums\PortalRole;
use App\Models\AuditLog;
use App\Models\BatchFaculty;
use App\Models\Consent;
use App\Models\LessonProgress;
use App\Models\Partner;
use App\Models\PartnerApplication;
use App\Models\PartnerShare;
use App\Models\PlanTask;
use App\Models\Referral;
use App\Models\Seat;
use App\Models\Student;
use App\Models\User;
use App\Services\Billing\Referrals;
use App\Services\Messaging\Messenger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 9B: partners (schools, coaching centres, teachers, NGOs; adults only). They apply on the
 * website, HQ approves, and their people sign in to the partner portal with two-step sign-in.
 * A partner sees which students joined with its code and whether they started; effort (study
 * days, lessons finished) only when the student chose to share it, with a parent's yes for
 * under-18s. Never marks, ranks or anything about wellbeing, and partners cannot message students.
 */
class Partners
{
    /** Partner terms version; bump it when resources/site/partner-terms.json changes in substance. */
    public const TERMS_VERSION = '2026-12-v1';

    public function __construct(private readonly Referrals $referrals, private readonly Messenger $messenger) {}

    public function apply(array $d, ?string $ip): PartnerApplication
    {
        $open = PartnerApplication::query()->where('phone', $d['phone'])->where('status', 'new')->first();
        if ($open) {
            $open->update($d + ['ip' => $ip]);

            return $open;
        }

        return PartnerApplication::query()->create($d + ['status' => 'new', 'ip' => $ip]);
    }

    /** @return array{partner: Partner, link: string} the owner's one-time set-password link (60 minutes) */
    public function approve(PartnerApplication $a, float $commissionPct, int $months, User $by): array
    {
        abort_unless($a->status === 'new', 409);
        $max = $this->referrals->maxSharePct();
        if ($commissionPct > $max) {
            throw ValidationException::withMessages(['commission_pct' => "That is above the margin floor (at most {$max}% today)."]);
        }
        if (User::query()->where('email', strtolower($a->email))->exists()) {
            throw ValidationException::withMessages(['email' => 'Someone already signs in with this email. Ask the partner for another one.']);
        }

        return DB::transaction(function () use ($a, $commissionPct, $months, $by) {
            $partner = Partner::query()->create([
                'name' => $a->organisation, 'kind' => $a->kind, 'contact_name' => $a->contact_name, 'phone' => $a->phone, 'email' => strtolower($a->email),
                'state' => $a->state, 'city' => $a->city, 'active' => true,
                // Sprint 11: sponsors pay for students; they earn no commission.
                'commission_pct' => $a->kind === 'sponsor' ? 0 : $commissionPct, 'commission_months' => $a->kind === 'sponsor' ? 0 : $months,
            ]);
            $this->referrals->codeForPartner($partner);
            $owner = $this->person($partner, $a->contact_name, $a->email, PortalRole::PartnerOwner);
            $a->update(['status' => 'approved', 'partner_id' => $partner->id, 'reviewed_by' => $by->id, 'reviewed_at' => now()]);

            return ['partner' => $partner, 'link' => $this->link($owner)];
        });
    }

    public function decline(PartnerApplication $a, ?string $note, User $by): void
    {
        abort_unless($a->status === 'new', 409);
        $a->update(['status' => 'declined', 'decline_note' => $note, 'reviewed_by' => $by->id, 'reviewed_at' => now()]);
    }

    /** A partner's owner or staff sign-in, verified (HQ checked the application). */
    public function person(Partner $partner, string $name, string $email, PortalRole $role): User
    {
        if (User::query()->where('email', strtolower($email))->exists()) {
            throw ValidationException::withMessages(['email' => 'Someone already signs in with this email.']);
        }
        $user = User::query()->create(['name' => $name, 'email' => strtolower($email), 'password' => Str::random(48)]);
        $user->forceFill(['role' => $role, 'partner_id' => $partner->id, 'email_verified_at' => now()])->save();

        return $user;
    }

    /** A one-time set-password link (60 minutes). */
    public function link(User $user): string
    {
        return route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email]);
    }

    public function removePerson(User $user): void
    {
        $user->forceFill(['role' => null, 'partner_id' => null, 'is_mentor' => false, 'password' => Str::random(48), 'remember_token' => null])->save();
        BatchFaculty::query()->where('user_id', $user->id)->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    public function termsAccepted(Partner $partner): bool
    {
        return $partner->terms_version === self::TERMS_VERSION;
    }

    public function acceptTerms(Partner $partner, User $user, ?string $ip): void
    {
        $partner->update(['terms_version' => self::TERMS_VERSION, 'terms_accepted_at' => now(), 'terms_accepted_ip' => $ip, 'terms_accepted_by' => $user->id]);
        AuditLog::record('partner.terms_accepted', $partner, ['version' => self::TERMS_VERSION], 'user', $user->id);
    }

    /** The partner that brought this student (through its code or a seat), if any. */
    public function partnerFor(Student $student): ?Partner
    {
        $seat = Seat::query()->with('partner')->where('student_id', $student->id)->first();
        if ($seat) {
            return $seat->partner;
        }

        return Referral::query()->where('student_id', $student->id)->whereHas('code', fn ($q) => $q->whereNotNull('partner_id'))
            ->with('code.partner')->first()?->code?->partner;
    }

    /** @return Collection<int, int> students who joined with the partner's code or used one of its seats */
    public function studentIds(Partner $partner): Collection
    {
        return Referral::query()->whereHas('code', fn ($q) => $q->where('partner_id', $partner->id))->pluck('student_id')
            ->merge(Seat::query()->where('partner_id', $partner->id)->whereNotNull('student_id')->pluck('student_id'))->unique()->values();
    }

    /** What the partner may see about each of its students. */
    public function students(Partner $partner): array
    {
        $ids = $this->studentIds($partner);
        $referrals = Referral::query()->whereIn('student_id', $ids)->get()->keyBy('student_id');
        $seats = Seat::query()->where('partner_id', $partner->id)->whereIn('student_id', $ids)->get()->keyBy('student_id');
        $shares = PartnerShare::query()->where('partner_id', $partner->id)->where('status', 'on')->pluck('student_id')->flip();
        $since = now()->subDays(7)->toDateString();

        return Student::query()->with('profile')->whereIn('id', $ids)->where('status', '!=', 'deleted')->orderByDesc('id')->get()
            ->map(function (Student $s) use ($referrals, $seats, $shares, $since) {
                $shared = isset($shares[$s->id]);
                $r = $referrals[$s->id] ?? null;
                $seat = $seats[$s->id] ?? null;

                return [
                    'id' => $s->id,
                    'name' => $s->name ?: 'New student',
                    'phone' => '••••'.substr((string) $s->phone, -4),
                    'joined' => ($seat?->used_at ?? $r?->created_at)?->toDateString(),
                    'started' => (bool) $s->profile?->onboarded_at,
                    'paid' => in_array($r?->status, ['converted', 'rewarded'], true),
                    'seat' => (bool) $seat,
                    'shared' => $shared,
                    'effort' => $shared ? [
                        'study_days_7' => PlanTask::query()->where('student_id', $s->id)->where('status', 'done')->where('day', '>=', $since)->distinct()->count('day'),
                        'lessons_finished' => LessonProgress::query()->where('student_id', $s->id)->whereNotNull('completed_at')->count(),
                    ] : null,
                ];
            })->all();
    }

    public function summary(Partner $partner, bool $money): array
    {
        $students = collect($this->students($partner));
        $next = now('Asia/Kolkata')->day < 5 ? now('Asia/Kolkata')->setDay(5) : now('Asia/Kolkata')->addMonthNoOverflow()->setDay(5);

        return [
            'joined' => $students->count(),
            'started' => $students->where('started', true)->count(),
            'paid' => $students->where('paid', true)->count(),
            'sharing' => $students->where('shared', true)->count(),
            'money' => $money ? $this->referrals->balance($partner) + ['next_payout' => $next->toDateString(), 'hold' => $partner->payouts_held_at ? Payouts::PARTNER_HOLD_TEXT : null] : null,
            'code_paused' => (bool) $partner->code?->paused_at,
        ];
    }

    // ---- The student's side: sharing effort -------------------------------------------------

    public function shareState(Student $student): ?array
    {
        $partner = $this->partnerFor($student);
        if (! $partner) {
            return null;
        }
        $share = PartnerShare::query()->where('student_id', $student->id)->where('partner_id', $partner->id)->first();

        return ['partner' => $partner->name, 'status' => $share?->status ?? 'off', 'needs_parent' => (bool) $student->isMinor()];
    }

    /** Turning sharing on for an under-18 asks the parent first (WhatsApp link); turning it off is immediate. */
    public function setShare(Student $student, bool $on): array
    {
        $partner = $this->partnerFor($student) ?? abort(404);
        $share = PartnerShare::query()->firstOrNew(['student_id' => $student->id, 'partner_id' => $partner->id]);
        if (! $on) {
            $share->fill(['status' => 'off'])->save();
        } elseif (! $student->isMinor()) {
            $share->fill(['status' => 'on'])->save();
        } else {
            $parent = Consent::query()->where('student_id', $student->id)->where('given_by', 'parent')->where('status', 'granted')->latest('id')->first();
            if (! $parent?->parent_phone) {
                throw ValidationException::withMessages(['share' => 'We need your parent\'s consent first.']);
            }
            $share->fill(['status' => 'waiting_parent', 'parent_answered_at' => null])->save();
            $link = URL::temporarySignedRoute('partner-share.show', now()->addDays(7), ['share' => $share->id]);
            $first = trim(strtok((string) $student->name, ' ') ?: '') ?: 'Your child';
            $this->messenger->whatsappTemplate($parent->parent_phone, 'partner_share_template', 'mva_partner_share', [$first, $partner->name, $link], 'partner_share', 'parent');
        }
        AuditLog::record('student.partner_share', $student, ['partner_id' => $partner->id, 'status' => $share->status], 'student', $student->id);

        return $this->shareState($student);
    }

    public function parentAnswer(PartnerShare $share, bool $yes): void
    {
        abort_unless($share->status === 'waiting_parent', 410);
        $share->update(['status' => $yes ? 'on' : 'parent_declined', 'parent_answered_at' => now()]);
        AuditLog::record('parent.partner_share', $share->student, ['partner_id' => $share->partner_id, 'yes' => $yes], 'parent');
    }
}
