<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('recorded_refunds', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->foreignId('payment_id')->constrained('member_payments')->restrictOnDelete();
            $t->unsignedBigInteger('recorded_by');
            $t->unsignedBigInteger('amount_paise');
            $t->date('refunded_on');
            $t->string('method', 30);
            $t->string('reference', 100);
            $t->string('reason', 500);
            $t->uuid('request_id')->unique();
            $t->timestamps();
            $t->unique(['tenant_id','reference']);
            $t->index(['tenant_id','refunded_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recorded_refunds');
    }
};
