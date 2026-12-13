<?php

namespace App\Services\Costs;

use App\Models\UsageEvent;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Counts chargeable actions. Rows are added up per day, category, provider, unit and source,
 * so the table stays small. Metering never breaks the action being metered.
 */
class Usage
{
    public static function add(string $category, string $purpose, string $provider, string $unit, float $quantity, ?string $source = null, ?int $studentId = null): void
    {
        if ($quantity <= 0) {
            return;
        }
        try {
            $source = $studentId ? ($source ?? 'student').':s'.$studentId : $source;
            $key = ['category' => $category, 'provider' => $provider, 'unit' => $unit, 'day' => now()->toDateString(), 'source' => $source];
            $updated = UsageEvent::query()->where($key)->update(['quantity' => DB::raw('quantity + '.(float) $quantity)]);
            if (! $updated) {
                UsageEvent::create($key + ['purpose' => $purpose, 'quantity' => $quantity, 'student_id' => $studentId]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Sets a day's total (for figures read from a provider, e.g. video GB per day). */
    public static function put(string $category, string $purpose, string $provider, string $unit, float $quantity, string $day, ?string $source = null): void
    {
        UsageEvent::query()->updateOrCreate(
            ['category' => $category, 'provider' => $provider, 'unit' => $unit, 'day' => $day, 'source' => $source],
            ['purpose' => $purpose, 'quantity' => $quantity],
        );
    }
}
