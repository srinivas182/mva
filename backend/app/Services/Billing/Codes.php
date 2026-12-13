<?php

namespace App\Services\Billing;

use App\Models\AccessCode;
use App\Models\Package;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Access codes for schools, partners and scholarships (Sprint 7C). Easy to read aloud: no 0/O or 1/I/L. */
class Codes
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function normalise(string $code): string
    {
        $c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        $c = str_starts_with($c, 'MVA') ? substr($c, 3) : $c;

        return strlen($c) === 8 ? 'MVA-'.substr($c, 0, 4).'-'.substr($c, 4) : $c;
    }

    /** @return list<string> */
    public function generate(Package $package, int $count, int $days, int $maxUses, ?string $batch, ?\DateTimeInterface $expires, ?User $by): array
    {
        $made = [];
        while (count($made) < $count) {
            $code = 'MVA-'.$this->chunk().'-'.$this->chunk();
            if (AccessCode::query()->where('code', $code)->exists() || in_array($code, $made, true)) {
                continue;
            }
            AccessCode::query()->create([
                'code' => $code, 'package_id' => $package->id, 'days' => $days, 'max_uses' => $maxUses, 'batch' => $batch, 'expires_at' => $expires, 'created_by' => $by?->id,
            ]);
            $made[] = $code;
        }

        return $made;
    }

    public function redeem(Student $student, string $input, Access $access): array
    {
        $code = self::normalise($input);
        $fail = fn (string $m) => throw ValidationException::withMessages(['code' => $m]);

        return DB::transaction(function () use ($student, $code, $access, $fail) {
            $row = AccessCode::query()->with('package')->where('code', $code)->lockForUpdate()->first();
            if (! $row) {
                $fail('That code is not right. Check the letters and try again.');
            }
            if ($row->expires_at && $row->expires_at->isPast()) {
                $fail('This code has expired. Ask whoever gave it to you for a new one.');
            }
            if (DB::table('code_redemptions')->where(['access_code_id' => $row->id, 'student_id' => $student->id])->exists()) {
                $fail('You have already used this code.');
            }
            if ($row->uses >= $row->max_uses) {
                $fail('This code has been used up.');
            }
            $row->increment('uses');
            DB::table('code_redemptions')->insert(['access_code_id' => $row->id, 'student_id' => $student->id, 'created_at' => now(), 'updated_at' => now()]);
            $sub = $access->extend($student, 'code', $row->package_id, 0, $row->days);

            return ['days' => $row->days, 'package' => $row->package->name, 'until' => $sub->ends_at->toIso8601String()];
        });
    }

    private function chunk(): string
    {
        $s = '';
        for ($i = 0; $i < 4; $i++) {
            $s .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $s;
    }
}
