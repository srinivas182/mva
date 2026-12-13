<?php

namespace App\Services\Billing;

use App\Models\ParentContact;
use App\Models\Student;
use App\Models\Subscription;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\ParentBot;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 9A: the phone app never sells, so the student and their parent hear about plans outside it.
 * Three days before free days or a plan end, and on the day it ends, both get a WhatsApp message
 * (SMS if WhatsApp fails) with a 7-day pay link for this student. Warm, never pressing: one message
 * of each kind per plan end, none to a parent who replied STOP, none when the plan renews itself.
 */
class PlanReminders
{
    public const SOON_DAYS = 3;

    public function __construct(private readonly Access $access, private readonly Messenger $messenger, private readonly ParentBot $bot) {}

    /** @return int how many students were reminded */
    public function send(): int
    {
        if (! $this->access->paymentsOpen() || ! Billing::settings()['enforce']) {
            return 0;
        }
        $ids = Subscription::query()->whereIn('status', ['active', 'past_due', 'cancelled'])
            ->whereBetween('ends_at', [now()->subHours(36), now()->addDays(self::SOON_DAYS)])->distinct()->pluck('student_id');
        $sent = 0;
        foreach (Student::query()->whereIn('id', $ids)->whereNotIn('status', ['deleted', 'blocked'])->get() as $student) {
            $sent += (int) $this->remind($student);
        }

        return $sent;
    }

    private function remind(Student $student): bool
    {
        $until = $this->access->until($student);
        if (! $until || $until->gt(now()->addDays(self::SOON_DAYS)) || $until->lt(now()->subHours(36))) {
            return false; // more time is already bought, or it ended long ago
        }
        if (Subscription::query()->where('student_id', $student->id)->where('renews', true)->where('status', 'active')->exists()) {
            return false; // autopay renews it
        }
        $kind = $until->isPast() ? 'ended' : 'soon';
        $row = DB::table('plan_reminders')->insertOrIgnore([
            'student_id' => $student->id, 'kind' => $kind, 'ends_on' => $until->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($row === 0) {
            return false; // already sent
        }
        $link = Billing::payLink($student);
        $first = trim(strtok((string) $student->name, ' ') ?: '') ?: 'there';
        $when = $this->when($until);

        $status = ['student_status' => $this->deliver($student->phone, $kind, [$first, $when, $link], 'student')];
        $parent = ParentContact::query()->with('student')->where('student_id', $student->id)->whereNull('stopped_at')->first();
        if ($parent && $this->bot->consented($parent)) {
            $status['parent_status'] = $this->deliver($parent->phone, $kind, [$first, $when, $link], 'parent');
        }
        DB::table('plan_reminders')->where('student_id', $student->id)->where('kind', $kind)->where('ends_on', $until->toDateString())->update($status);

        return true;
    }

    /** WhatsApp template "mva_plan_soon" / "mva_plan_ended": {{1}} first name, {{2}} when, {{3}} link. SMS if WhatsApp fails. */
    private function deliver(string $phone, string $kind, array $params, string $who): string
    {
        $status = $this->messenger->whatsappTemplate($phone, "plan_{$kind}_template", "mva_plan_{$kind}", $params, "plan_{$kind}", $who === 'parent' ? 'parent' : 'student');
        if ($status === 'failed') {
            $status = $this->messenger->smsTemplate($phone, "plan_{$kind}_template_id", ['name' => $params[0], 'when' => $params[1], 'link' => $params[2]], "plan_{$kind}");
        }

        return $status;
    }

    private function when(CarbonInterface $until): string
    {
        $d = $until->copy()->timezone('Asia/Kolkata');

        return match (true) {
            $d->isToday() => 'today',
            $until->isPast() => 'yesterday',
            $d->isTomorrow() => 'tomorrow',
            default => 'on '.$d->format('j M'),
        };
    }
}
