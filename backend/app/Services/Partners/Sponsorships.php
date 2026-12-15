<?php

namespace App\Services\Partners;

use App\Models\AuditLog;
use App\Models\CollegeStudent;
use App\Models\Package;
use App\Models\Partner;
use App\Models\Seat;
use App\Models\SeatOrder;
use App\Models\Sponsorship;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Identity\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sprint 11: sponsors first. A sponsor (company CSR, foundation, trust or donor) pays for every
 * student a college confirms, for one academic year. Billing reuses seat orders: paid in advance
 * for the estimated strength at the seat discount, topped up when more students are confirmed.
 * Confirmed students get the same plan as everyone else; nothing in the app marks them out.
 */
class Sponsorships
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly Seats $seats) {}

    /** The academic year a date falls in: June to May, sponsorship running until 30 June after it (exams end). */
    public static function year(?CarbonImmutable $on = null): string
    {
        $on ??= CarbonImmutable::now('Asia/Kolkata');
        $start = $on->month >= 6 ? $on->year : $on->year - 1;

        return $start.'-'.substr((string) ($start + 1), -2);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function window(string $year): array
    {
        $start = (int) substr($year, 0, 4);
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $from = CarbonImmutable::create($start, 6, 1, 0, 0, 0, 'Asia/Kolkata');

        return [$from->max($today), CarbonImmutable::create($start + 1, 6, 30, 0, 0, 0, 'Asia/Kolkata')];
    }

    /** @return list<string> this year and next */
    public static function years(): array
    {
        $y = self::year();

        return [$y, self::year(CarbonImmutable::now('Asia/Kolkata')->addYear())];
    }

    /** Yearly plans a sponsorship can cover: NEET, JEE, or both. */
    public function packages(): Collection
    {
        return Package::query()->where('active', true)->where('billing', 'one_time')->where('months', 12)->orderBy('sort')->get();
    }

    /** Colleges a sponsor can choose: colleges on MVA, government colleges looking for a sponsor first. */
    public function colleges(): Collection
    {
        return Partner::query()->where('kind', 'school')->where('active', true)->orderByDesc('seeking_sponsor')->orderByDesc('is_government')->orderBy('name')->get();
    }

    public function request(Partner $sponsor, array $d, User $by): Sponsorship
    {
        abort_unless($sponsor->isSponsor() && $sponsor->active, 403);
        $package = $this->packages()->firstWhere('id', (int) $d['package_id']) ?? throw ValidationException::withMessages(['package_id' => 'Choose NEET, JEE or both, for a year.']);
        abort_unless(in_array($d['academic_year'], self::years(), true), 422);
        $college = null;
        if (! empty($d['college_id'])) {
            $college = $this->colleges()->firstWhere('id', (int) $d['college_id']) ?? throw ValidationException::withMessages(['college_id' => 'Choose a college from the list.']);
            $taken = Sponsorship::query()->where('college_id', $college->id)->where('academic_year', $d['academic_year'])->whereIn('status', ['requested', 'invoiced', 'active'])->exists();
            if ($taken) {
                throw ValidationException::withMessages(['college_id' => "{$college->name} already has a sponsor for {$d['academic_year']}. Choose another college, or ask us for one that needs a sponsor."]);
            }
        } elseif (blank($d['college_request'] ?? null)) {
            throw ValidationException::withMessages(['college_id' => 'Choose a college, or tell us which college you want to sponsor.']);
        }
        [$from, $to] = self::window($d['academic_year']);
        $s = Sponsorship::query()->create([
            'sponsor_id' => $sponsor->id, 'college_id' => $college?->id, 'college_request' => $college ? null : trim((string) $d['college_request']),
            'package_id' => $package->id, 'academic_year' => $d['academic_year'], 'starts_on' => $from->toDateString(), 'ends_on' => $to->toDateString(),
            'est_students' => (int) $d['est_students'], 'status' => 'requested', 'created_by' => $by->id,
        ]);
        AuditLog::record('sponsorship.requested', $s, ['college_id' => $college?->id], 'user', $by->id);
        if ($college) {
            $this->invoice($s, (int) $d['est_students'], $d['buyer'], $d['method'] ?? 'bank', $by);
        }

        return $s->fresh();
    }

    /** HQ links a named college (once it is on MVA) and the proforma goes out. */
    public function link(Sponsorship $s, Partner $college, array $buyer, User $by): void
    {
        abort_unless($s->status === 'requested' && ! $s->college_id && $college->kind === 'school', 409);
        $s->update(['college_id' => $college->id]);
        $this->invoice($s, $s->est_students, $buyer, 'bank', $by);
    }

    /** A seat order for the sponsorship: the proforma, then (once paid) the GST invoice. */
    public function invoice(Sponsorship $s, int $students, array $buyer, string $method, User $by): SeatOrder
    {
        $order = $this->seats->order($s->sponsor, $s->package, $students, $method, $buyer, $by);
        $order->update(['sponsorship_id' => $s->id]);
        if ($s->status === 'requested') {
            $s->update(['status' => 'invoiced']);
        }

        return $order;
    }

    /** More students were confirmed than paid for: one order for the students waiting (at least the minimum). */
    public function topUp(Sponsorship $s, array $buyer, User $by): SeatOrder
    {
        abort_unless(in_array($s->status, ['invoiced', 'active'], true), 409);
        abort_if(SeatOrder::query()->where('sponsorship_id', $s->id)->where('status', 'awaiting_payment')->exists(), 409, 'A payment is already waiting.');
        $n = max($this->waiting($s), (int) Seats::settings()['min_seats']);

        return $this->invoice($s, $n, $buyer, 'bank', $by);
    }

    /** Called when a sponsorship's order is paid: seats last for the academic year and waiting students start. */
    public function paid(SeatOrder $order): void
    {
        $s = Sponsorship::query()->find($order->sponsorship_id);
        if (! $s) {
            return;
        }
        $order->update(['expires_at' => $s->endsAt()->utc()]);
        if (in_array($s->status, ['requested', 'invoiced'], true)) {
            $s->update(['status' => 'active']);
        }
        AuditLog::record('sponsorship.paid', $s, ['order_id' => $order->id], 'system');
        $this->allocate($s);
    }

    /** Gives seats to confirmed students still waiting for one. */
    public function allocate(Sponsorship $s): int
    {
        if (! $s->college_id) {
            return 0;
        }
        $n = 0;
        foreach (CollegeStudent::query()->where('partner_id', $s->college_id)->where('status', 'confirmed')->whereNotNull('student_id')->whereNull('seat_id')->orderBy('confirmed_at')->get() as $cs) {
            if (! $this->grant($cs)) {
                break;
            }
            $n++;
        }

        return $n;
    }

    /** The live sponsorship for a college today, if any. */
    public static function liveFor(int $collegeId): ?Sponsorship
    {
        return Sponsorship::query()->where('college_id', $collegeId)->where('status', 'active')
            ->whereDate('starts_on', '<=', now('Asia/Kolkata')->toDateString())->whereDate('ends_on', '>=', now('Asia/Kolkata')->toDateString())->latest('id')->first();
    }

    /** A confirmed student with an account gets a sponsored seat and the plan, if the college is sponsored and seats are left. */
    public function grant(CollegeStudent $cs): bool
    {
        if ($cs->status !== 'confirmed' || ! $cs->student_id || $cs->seat_id) {
            return (bool) $cs->seat_id;
        }
        $s = self::liveFor($cs->partner_id);
        if (! $s) {
            return false;
        }

        return DB::transaction(function () use ($cs, $s) {
            $seat = Seat::query()->whereIn('seat_order_id', SeatOrder::query()->where('sponsorship_id', $s->id)->where('status', 'paid')->pluck('id'))
                ->where('status', 'available')->lockForUpdate()->first();
            if (! $seat) {
                return false;
            }
            $student = $cs->student;
            $seat->update(['status' => 'used', 'student_id' => $student->id, 'used_at' => now(), 'phone' => $student->phone, 'label' => $cs->name]);
            $cs->update(['seat_id' => $seat->id]);
            $ends = $s->endsAt()->utc();
            $sub = Subscription::query()->where('student_id', $student->id)->where('sponsorship_id', $s->id)->first();
            $sub ? $sub->update(['status' => 'active', 'ends_at' => $ends])
                : Subscription::query()->create(['student_id' => $student->id, 'package_id' => $s->package_id, 'sponsorship_id' => $s->id, 'source' => 'sponsor',
                    'status' => 'active', 'starts_at' => now(), 'ends_at' => $ends]);
            AuditLog::record('sponsorship.seat', $cs, ['sponsorship_id' => $s->id, 'seat_id' => $seat->id], 'system');

            return true;
        });
    }

    public function waiting(Sponsorship $s): int
    {
        return $s->college_id ? CollegeStudent::query()->where('partner_id', $s->college_id)->where('status', 'confirmed')->whereNull('seat_id')->count() : 0;
    }

    // ---- The college's side: confirming its own students ----

    public function collegeCode(Partner $college): string
    {
        if (! $college->college_code) {
            do {
                $c = 'COL-';
                for ($i = 0; $i < 6; $i++) {
                    $c .= ($i === 4 ? '-' : '').self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
                }
            } while (Partner::query()->where('college_code', $c)->exists());
            $college->update(['college_code' => $c]);
        }

        return $college->college_code;
    }

    public static function looksLikeCollege(string $code): bool
    {
        return (bool) preg_match('/^COL[\s-]?[A-Z0-9]{4}[\s-]?[A-Z0-9]{2}$/i', trim($code));
    }

    /**
     * The college uploads its students, one per line: "Name, class, phone" (comma or tab). Each is
     * confirmed straight away; numbers already on MVA start at once.
     *
     * @return array{confirmed: int, updated: int, skipped: list<string>}
     */
    public function upload(Partner $college, string $text, User $by): array
    {
        abort_if($college->isSponsor(), 403);
        $confirmed = 0;
        $updated = 0;
        $skipped = [];
        foreach (preg_split('/\r?\n/', trim($text)) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', preg_split('/\t|,/', $line));
            $phone = null;
            foreach ($parts as $i => $p) {
                if ($n = Phone::normalise($p)) {
                    $phone = $n;
                    unset($parts[$i]);
                    break;
                }
            }
            if (! $phone || $confirmed + $updated >= 3000) {
                $skipped[] = mb_substr(trim($line), 0, 40);

                continue;
            }
            $parts = array_values(array_filter($parts, fn ($p) => $p !== ''));
            $class = collect($parts)->first(fn ($p) => in_array(preg_replace('/\D/', '', $p), ['11', '12'], true) && mb_strlen($p) <= 8);
            $name = collect($parts)->first(fn ($p) => $p !== $class);
            $cs = CollegeStudent::query()->firstOrNew(['partner_id' => $college->id, 'phone' => $phone]);
            $cs->exists ? $updated++ : $confirmed++;
            $cs->fill(['name' => $name ? mb_substr($name, 0, 120) : $cs->name, 'class_level' => $class ? preg_replace('/\D/', '', $class) : $cs->class_level,
                'status' => 'confirmed', 'source' => $cs->source ?? 'list', 'confirmed_by' => $by->id, 'confirmed_at' => $cs->confirmed_at ?? now(),
                'student_id' => $cs->student_id ?? Student::query()->where('phone', $phone)->value('id')])->save();
            $this->grant($cs);
        }
        AuditLog::record('college.students_uploaded', $college, ['confirmed' => $confirmed, 'updated' => $updated, 'skipped' => count($skipped)], 'user', $by->id);

        return ['confirmed' => $confirmed, 'updated' => $updated, 'skipped' => $skipped];
    }

    /** A student types the college code: they ask to be confirmed (or are matched to the college's list). */
    public function join(Student $student, string $code): array
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code));
        $college = strlen($clean) === 9 ? Partner::query()->where('active', true)->where('college_code', 'COL-'.substr($clean, 3, 4).'-'.substr($clean, 7, 2))->first() : null;
        if (! $college) {
            throw ValidationException::withMessages(['code' => 'That college code is not right. Ask your college office for it.']);
        }
        $cs = CollegeStudent::query()->where('partner_id', $college->id)->where(fn ($q) => $q->where('student_id', $student->id)->orWhere('phone', $student->phone))->first();
        if ($cs?->status === 'removed') {
            throw ValidationException::withMessages(['code' => "{$college->name} has not confirmed you as a student. Ask the college office if this is a mistake."]);
        }
        $cs ??= CollegeStudent::query()->create(['partner_id' => $college->id, 'phone' => $student->phone, 'name' => $student->name, 'status' => 'pending', 'source' => 'code']);
        $cs->update(['student_id' => $student->id, 'name' => $cs->name ?: $student->name]);
        $this->grant($cs);

        return $this->statusFor($cs->fresh());
    }

    public function confirm(Partner $college, CollegeStudent $cs, User $by): void
    {
        abort_unless($cs->partner_id === $college->id && $cs->status !== 'confirmed', 404);
        $cs->update(['status' => 'confirmed', 'confirmed_by' => $by->id, 'confirmed_at' => now()]);
        $this->grant($cs);
    }

    /** Not a student here (or no longer): the plan stops. A seat used for under 30 days goes back to the sponsor. */
    public function remove(Partner $college, CollegeStudent $cs, User $by): void
    {
        abort_unless($cs->partner_id === $college->id, 404);
        DB::transaction(function () use ($cs) {
            if ($cs->seat_id && ($seat = Seat::query()->find($cs->seat_id))) {
                $sub = Subscription::query()->where('student_id', $cs->student_id)->whereNotNull('sponsorship_id')
                    ->whereIn('sponsorship_id', SeatOrder::query()->whereKey($seat->seat_order_id)->pluck('sponsorship_id'))->first();
                $sub?->update(['status' => 'ended', 'ends_at' => now()]);
                if ($seat->used_at && $seat->used_at->diffInDays(now()) < (int) Seats::settings()['takeback_days']) {
                    $seat->update(['status' => 'available', 'student_id' => null, 'used_at' => null, 'phone' => null, 'label' => null]);
                }
            }
            $cs->update(['status' => 'removed', 'seat_id' => null]);
        });
        AuditLog::record('college.student_removed', $cs, [], 'user', $by->id);
    }

    /** When a number the college listed signs in, the student is matched and starts. */
    public function claim(Student $student): void
    {
        CollegeStudent::query()->whereNull('student_id')->where('phone', $student->phone)->get()->each(function (CollegeStudent $cs) use ($student) {
            $cs->update(['student_id' => $student->id]);
            $this->grant($cs);
        });
    }

    /** What the student sees about their college. */
    public function statusFor(CollegeStudent $cs): array
    {
        $college = $cs->college;

        return ['college' => $college->name, 'status' => $cs->status, 'covered' => (bool) $cs->seat_id];
    }

    // ---- Sprint 11E: an optional thank-you card ----

    public const THANKS = [
        'grateful' => 'Thank you for believing in students like me.',
        'studying' => 'I study every day with the app you gave us. Thank you!',
        'dream' => 'You are helping me chase my dream of becoming a doctor or engineer. Thank you.',
        'family' => 'My family and I are grateful for your support.',
    ];

    /** The sponsorship covering this student today, if any (for the thank-you card). */
    public static function coveringFor(Student $student): ?Sponsorship
    {
        $sub = Subscription::query()->where('student_id', $student->id)->where('source', 'sponsor')->where('status', 'active')->where('ends_at', '>', now())->latest('id')->first();

        return $sub ? Sponsorship::query()->with('sponsor')->find($sub->sponsorship_id) : null;
    }

    public function thank(Student $student, string $card): void
    {
        $s = self::coveringFor($student);
        abort_unless($s && isset(self::THANKS[$card]), 404);
        DB::table('sponsor_thanks')->updateOrInsert(['sponsorship_id' => $s->id, 'student_id' => $student->id], ['card' => $card, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** What the sponsor sees: how many cards and the lines chosen, never who sent them. */
    public static function thanksFor(Partner $sponsor): array
    {
        $rows = DB::table('sponsor_thanks')->join('sponsorships', 'sponsorships.id', '=', 'sponsor_thanks.sponsorship_id')
            ->where('sponsorships.sponsor_id', $sponsor->id)->select('sponsor_thanks.card')->get();

        return ['count' => $rows->count(), 'cards' => $rows->countBy('card')->map(fn ($n, $k) => ['text' => self::THANKS[$k] ?? '', 'count' => $n])->values()->all()];
    }
}
