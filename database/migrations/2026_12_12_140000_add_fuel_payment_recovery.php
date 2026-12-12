<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('fuel_payment_accounts', function(Blueprint $table) {
            $table->text('webhook_secret_encrypted')->nullable();
            $table->boolean('live_enabled')->default(false);
        });
        Schema::table('fuel_orders', function(Blueprint $table) {
            $table->string('refund_id')->nullable()->unique();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('recovery_checked_at')->nullable();
        });
    }
    public function down(): void {
        Schema::table('fuel_orders', function(Blueprint $table) {
            $table->dropUnique(['refund_id']);
            $table->dropColumn(['refund_id','refunded_at','recovery_checked_at']);
        });
        Schema::table('fuel_payment_accounts', function(Blueprint $table) {
            $table->dropColumn(['webhook_secret_encrypted','live_enabled']);
        });
    }
};
