<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->dateTime('enquired_at')->nullable()->index();
            $t->date('crm_joined_on')->nullable();
            $t->unsignedBigInteger('crm_membership_id')->nullable()->unique();
            $t->unsignedBigInteger('referrer_id')->nullable()->index();
            $t->string('crm_phone', 32)->nullable()->index();
            $t->dateTime('last_contact_at')->nullable();
            $t->json('acquisition')->nullable();
        });
        DB::table('leads')->select('id','phone','created_at')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                $digits = preg_replace('/\D/', '', $row->phone ?? '');
                DB::table('leads')->where('id', $row->id)->update([
                    'enquired_at' => $row->created_at,
                    'crm_phone' => preg_replace('/^91(?=\d{10}$)/', '', $digits) ?: null,
                ]);
            }
        });
        Schema::create('crm_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('lead_id')->index();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('kind');
            $t->text('details');
            $t->dateTime('occurred_at');
        });
        Schema::create('crm_directory', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('kind', 24);
            $t->string('name', 100);
            $t->unique(['tenant_id','kind','name']);
        });
        Schema::table('expenses', fn (Blueprint $t) => $t->unsignedBigInteger('crm_campaign_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('expenses', fn (Blueprint $t) => $t->dropColumn('crm_campaign_id'));
        Schema::dropIfExists('crm_directory');
        Schema::dropIfExists('crm_events');
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn(['enquired_at','crm_joined_on','crm_membership_id','referrer_id','crm_phone','last_contact_at','acquisition']));
    }
};
