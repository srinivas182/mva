<?php

namespace Tests\Feature\Ops;

use App\Models\AppSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Sprint 25A: a setting is read from the database once per short window, and a change shows at once. */
class PerformanceBudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_are_read_once_and_changes_show_at_once(): void
    {
        AppSetting::put('community.weekly_goal', 100);
        DB::enableQueryLog();
        foreach (range(1, 50) as $i) {
            $this->assertSame(100, AppSetting::get('community.weekly_goal'));
        }
        $this->assertCount(1, DB::getQueryLog(), '50 reads, one query');
        AppSetting::put('community.weekly_goal', 150);
        $this->assertSame(150, AppSetting::get('community.weekly_goal'));
        $this->assertSame('x', AppSetting::get('missing.key', 'x'));
    }
}
