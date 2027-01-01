<?php

namespace App\Services\Costs;

use App\Models\UsageEvent;
use Throwable;

/**
 * Counts chargeable actions. Rows are added up per day, category, provider, unit and source,
 * so the table stays small. Metering never breaks the action being metered.
 */
class Usage
{
    /** Sprint 28C: while a Content Studio run's jobs work, their usage is tagged with the run, so its spend is exact. */
    public static ?string $context = null;

    /** Runs $fn with usage tagged as $source (for example "studio:12"). */
    public static function tagged(?string $source, callable $fn): mixed
    {
        $before = self::$context;
        self::$context = $source;
        try {
            return $fn();
        } finally {
            self::$context = $before;
        }
    }

    public static function add(string $category, string $purpose, string $provider, string $unit, float $quantity, ?string $source = null, ?int $studentId = null): void
    {
        if ($quantity <= 0) {
            return;
        }
        try {
            $source = $studentId ? ($source ?? 'student').':s'.$studentId : ($source ?? self::$context);
            $key = ['category' => $category, 'provider' => $provider, 'unit' => $unit, 'day' => now()->toDateString(), 'source' => $source];
            $updated = UsageEvent::query()->where($key)->increment('quantity', $quantity); // Sprint 26D: bound, not concatenated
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
