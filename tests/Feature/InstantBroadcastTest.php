<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Services\MemberAlerts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class InstantBroadcastTest extends TestCase
{
    public function test_manual_delivery_respects_scope_schedule_and_retry_cursor(): void
    {
        \App\Services\TenantContext::reset();
        config(['database.connections.alert_test' => ['driver'=>'sqlite', 'database'=>':memory:']]);
        DB::setDefaultConnection('alert_test');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, tenant_id INTEGER, role TEXT, status TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE members (id INTEGER PRIMARY KEY, tenant_id INTEGER, user_id INTEGER, branch_id INTEGER, metadata TEXT, status TEXT, deleted_at TEXT)');
        (require database_path('migrations/2026_12_24_190000_create_member_alerts.php'))->up();
        (require database_path('migrations/2026_12_25_130000_add_broadcast_delivery_error.php'))->up();

        $gym = new Tenant();
        $gym->id = 1;
        $gym->timezone = 'Asia/Kolkata';
        foreach (range(1, 107) as $id) {
            DB::table('users')->insert(['id'=>$id, 'tenant_id'=>1, 'role'=>'member', 'status'=>'ACTIVE']);
            DB::table('members')->insert(['id'=>$id, 'tenant_id'=>1, 'user_id'=>$id, 'branch_id'=>$id === 102 ? 2 : 1,
                'status'=>$id === 105 ? 'SUSPENDED' : 'ACTIVE',
                'metadata'=>match ($id) {
                    103 => '{}',
                    104 => '{"portal_access_enabled":false}',
                    default => '{"portal_access_enabled":true}',
                },
            ]);
        }
        DB::table('users')->where('id',106)->update(['status'=>'SUSPENDED']);
        $this->assertSame(103, MemberAlerts::audience($gym)->count());
        $this->assertSame([107], MemberAlerts::audience($gym, 1, 'specific', [103,104,105,106,107])->pluck('id')->all());
        $campaign = DB::table('gym_broadcasts')->insertGetId([
            'tenant_id'=>1, 'author_id'=>200, 'branch_id'=>1, 'audience'=>'specific',
            'selected'=>json_encode(range(1,107)), 'title'=>'Test', 'body'=>'Message',
            'category'=>'announcement', 'inbox'=>true, 'push'=>false,
            'due'=>time()+3600, 'request_id'=>Str::uuid()->toString(),
        ]);
        // Revoke an otherwise eligible account after scheduling.
        DB::table('members')->where('id',107)->update(['metadata'=>'{"portal_access_enabled":false}']);
        $alerts = app(MemberAlerts::class);
        $this->assertSame('unchanged', $alerts->deliver($gym, $campaign, true));
        DB::table('gym_broadcasts')->update(['due'=>time()]);
        $other = clone $gym;
        $other->id = 2;
        $this->assertSame('unchanged', $alerts->deliver($other, $campaign, true));
        $this->assertSame(0, DB::table('member_alerts')->count());

        $this->assertSame(101, MemberAlerts::audience($gym, 1, 'specific', range(1,107))->count());
        $alerts->broadcasts($gym);
        $this->assertNull(DB::table('gym_broadcasts')->value('delivery_error'));
        $this->assertSame(100, DB::table('member_alerts')->count());
        DB::table('gym_broadcasts')->update(['delivery_error'=>'Interrupted']);
        $alerts->broadcasts($gym);
        $this->assertSame(100, DB::table('member_alerts')->count());
        $this->assertSame('processed', $alerts->deliver($gym, $campaign, true));
        $this->assertSame('unchanged', $alerts->deliver($gym, $campaign, true));
        $this->assertSame(101, DB::table('member_alerts')->where('inbox', true)->count());
        $this->assertNull(DB::table('gym_broadcasts')->value('delivery_error'));
        $this->assertFalse(DB::table('member_alerts')->where('member_id','>',101)->exists());
        $this->assertSame(0, DB::table('member_push_jobs')->count());
    }
}
