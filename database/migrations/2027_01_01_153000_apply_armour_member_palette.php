<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $gym = DB::table('tenants')
                ->where('slug', 'armour-24-7-gym')
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first(['id', 'settings']);

            if (! $gym) {
                return;
            }

            $settings = json_decode($gym->settings ?? '{}', true, 512, JSON_THROW_ON_ERROR);
            $settings['member_accent_color'] = '#D50920';
            $settings['member_font_dark'] = '#FFFFFF';
            $settings['member_font_light'] = '#000000';

            DB::table('tenants')->where('id', $gym->id)->update([
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
            ]);
        });
    }

    public function down(): void
    {
        // Owner-editable preferences must survive rollback and subsequent colour changes.
    }
};
