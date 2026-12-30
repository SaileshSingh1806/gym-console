<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ViewSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_nested_views_reuse_settings_until_a_write(): void
    {
        Setting::setGlobal('view_probe', 10, 'integer');
        $this->assertSame(10, Setting::forViews()['view_probe']);

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->assertSame(10, Setting::forViews()['view_probe']);
            $this->assertCount(0, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }

        $row = Setting::setGlobal('view_probe', 20, 'integer');
        $this->assertSame(20, Setting::forViews()['view_probe']);
        $row->delete();
        $this->assertArrayNotHasKey('view_probe', Setting::forViews());
    }

    public function test_batch_reads_only_requested_global_keys_and_preserves_types(): void
    {
        Setting::setGlobal('probe_enabled', true, 'boolean');
        Setting::setGlobal('probe_other', 'unrelated');
        $this->assertSame(['probe_enabled' => true], Setting::getAllGlobal(['probe_enabled']));
        $this->assertSame([], Setting::getAllGlobal([]));
    }
}
