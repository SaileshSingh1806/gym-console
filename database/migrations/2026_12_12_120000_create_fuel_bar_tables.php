<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('fuel_payment_accounts', function (Blueprint $table) {
            $table->foreignId('tenant_id')->primary()->constrained()->restrictOnDelete();
            $table->string('key_id', 100);
            $table->text('secret_encrypted');
            $table->timestamps();
        });
        Schema::create('fuel_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('category', 60);
            $table->text('description');
            $table->string('photo_path')->nullable();
            $table->string('dietary_type', 20);
            $table->string('allergens', 255)->nullable();
            $table->unsignedInteger('price_paise');
            $table->unsignedInteger('stock');
            $table->unsignedInteger('calories')->nullable();
            $table->decimal('protein', 6, 2)->nullable();
            $table->boolean('available')->default(false);
            $table->timestamps();
            $table->index(['tenant_id', 'branch_id', 'available']);
        });
        Schema::create('fuel_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->uuid('reference')->unique();
            $table->string('status', 24)->default('pending_payment');
            $table->unsignedInteger('amount_paise');
            $table->string('pickup_preference', 20);
            $table->text('preparation_note')->nullable();
            $table->string('gateway_order_id')->nullable()->unique();
            $table->string('gateway_payment_id')->nullable()->unique();
            $table->string('pickup_pin_hash')->nullable();
            $table->text('pickup_pin_encrypted')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'branch_id', 'status']);
            $table->index(['member_id', 'status']);
        });
        Schema::create('fuel_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fuel_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('fuel_item_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price_paise');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_order_items');
        Schema::dropIfExists('fuel_orders');
        Schema::dropIfExists('fuel_items');
        Schema::dropIfExists('fuel_payment_accounts');
    }
};
