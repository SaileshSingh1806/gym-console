<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('diet_plans', function (Blueprint $table) {
            if (! Schema::hasColumn('diet_plans', 'is_general')) {
                $table->boolean('is_general')->default(false)->after('is_template');
                $table->index(['tenant_id', 'is_general']);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('diet_plans', function (Blueprint $table) {
            if (Schema::hasColumn('diet_plans', 'is_general')) {
                $table->dropIndex(['tenant_id', 'is_general']);
                $table->dropColumn('is_general');
            }
        });
    }
};
