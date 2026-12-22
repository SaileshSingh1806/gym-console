<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_package_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->enum('package_type', ['membership', 'pt']);
            $table->enum('direction', ['upgrade', 'downgrade']);
            $table->foreignId('source_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('target_membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignId('source_pt_package_id')->nullable()->constrained('member_pt_packages')->nullOnDelete();
            $table->foreignId('target_pt_package_id')->nullable()->constrained('member_pt_packages')->nullOnDelete();
            $table->unsignedBigInteger('source_paid_cents');
            $table->unsignedBigInteger('wallet_applied_cents')->default(0);
            $table->unsignedBigInteger('paid_now_cents')->default(0);
            $table->unsignedBigInteger('target_fee_cents');
            $table->unsignedBigInteger('target_paid_cents');
            $table->unsignedBigInteger('wallet_credited_cents')->default(0);
            $table->uuid('request_id');
            $table->text('reason')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'request_id']);
            $table->index(['tenant_id', 'member_id', 'package_type'], 'pkg_conversions_member_type_idx');
        });

        Schema::create('member_credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->foreignId('package_conversion_id')->nullable()->constrained('member_package_conversions')->nullOnDelete();
            $table->enum('type', ['credit', 'debit']);
            $table->unsignedBigInteger('amount_cents');
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'member_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_credit_transactions');
        Schema::dropIfExists('member_package_conversions');
    }
};
