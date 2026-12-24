<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('member_alert_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('user_id');
            $t->json('disabled');
            $t->unique(['tenant_id','user_id']);
        });
        Schema::create('member_devices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('user_id');
            $t->char('fingerprint',64)->unique();
            $t->text('subscription');
            $t->timestamps();
            $t->index(['tenant_id','user_id']);
        });
        Schema::create('gym_broadcasts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('author_id');
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->string('audience');
            $t->json('selected');
            $t->string('title');
            $t->text('body');
            $t->string('category');
            $t->string('image')->nullable();
            $t->boolean('inbox');
            $t->boolean('push');
            $t->string('state')->default('scheduled');
            $t->unsignedBigInteger('due')->index();
            $t->unsignedBigInteger('cursor')->default(0);
            $t->uuid('request_id')->unique();
            $t->timestamps();
        });
        Schema::create('member_alerts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('member_id');
            $t->unsignedBigInteger('broadcast_id')->nullable()->index();
            $t->string('category');
            $t->string('event_key');
            $t->string('title');
            $t->text('body');
            $t->string('tab');
            $t->boolean('inbox');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id','member_id','event_key']);
            $t->index(['tenant_id','user_id','inbox','read_at']);
        });
        Schema::create('member_push_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('alert_id')->constrained('member_alerts')->cascadeOnDelete();
            $t->unsignedBigInteger('device_id');
            $t->string('state')->default('pending');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->unsignedBigInteger('due');
            $t->unsignedBigInteger('expires');
            $t->unique(['alert_id','device_id']);
            $t->index(['state','due']);
        });
    }

    public function down(): void
    {
        foreach (['member_push_jobs','member_alerts','gym_broadcasts','member_devices','member_alert_settings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
