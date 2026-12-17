<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            if (! Schema::hasColumn('inventory_items', 'brand')) {
                $table->string('brand', 120)->nullable()->after('category');
            }
            if (! Schema::hasColumn('inventory_items', 'size_label')) {
                $table->string('size_label', 120)->nullable()->after('brand');
            }
            if (! Schema::hasColumn('inventory_items', 'description')) {
                $table->text('description')->nullable()->after('size_label');
            }
            if (! Schema::hasColumn('inventory_items', 'image_path')) {
                $table->string('image_path')->nullable()->after('description');
            }
            if (! Schema::hasColumn('inventory_items', 'show_in_portal')) {
                $table->boolean('show_in_portal')->default(false)->after('image_path');
            }
        });

        if (! Schema::hasTable('supplement_orders')) {
            Schema::create('supplement_orders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
                $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
                $table->foreignId('member_id')->nullable()->constrained('members')->nullOnDelete();
                $table->foreignId('sold_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('member_payment_id')->nullable()->constrained('member_payments')->nullOnDelete();
                $table->string('reference', 64)->unique();
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('unit_cost_price', 10, 2)->default(0);
                $table->decimal('unit_selling_price', 10, 2)->default(0);
                $table->decimal('total_amount', 10, 2)->default(0);
                $table->decimal('profit_amount', 10, 2)->default(0);
                $table->string('payment_method', 32)->default('CASH');
                $table->string('payment_status', 24)->default('PAID');
                $table->string('order_status', 24)->default('COMPLETED');
                $table->string('source', 24)->default('COUNTER');
                $table->string('notes', 500)->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'branch_id', 'created_at']);
                $table->index(['member_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplement_orders');

        Schema::table('inventory_items', function (Blueprint $table) {
            foreach (['show_in_portal', 'image_path', 'description', 'size_label', 'brand'] as $col) {
                if (Schema::hasColumn('inventory_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
