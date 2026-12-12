<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('fuel_items', function (Blueprint $table) {
            $table->string('portion_label', 120)->nullable();
            $table->decimal('serving_weight', 7, 2)->nullable();
            $table->decimal('carbs', 7, 2)->nullable();
            $table->decimal('fat', 7, 2)->nullable();
            $table->decimal('fiber', 7, 2)->nullable();
            $table->boolean('nutrition_verified')->default(false);
        });
        Schema::table('fuel_orders', function (Blueprint $table) {
            $table->date('pickup_date')->nullable();
            $table->index(['tenant_id','branch_id','pickup_date','status'], 'fuel_pickup_index');
        });
        Schema::table('fuel_order_items', function (Blueprint $table) {
            $table->string('portion_label', 120)->nullable();
            $table->decimal('serving_weight', 7, 2)->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('fuel_order_items', function (Blueprint $table) {
            $table->dropColumn(['portion_label','serving_weight']);
        });
        Schema::table('fuel_orders', function (Blueprint $table) {
            $table->dropIndex('fuel_pickup_index');
            $table->dropColumn('pickup_date');
        });
        Schema::table('fuel_items', function (Blueprint $table) {
            $table->dropColumn(['portion_label','serving_weight','carbs','fat','fiber','nutrition_verified']);
        });
    }
};
