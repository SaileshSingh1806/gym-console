<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('expense_categories', 'type')) {
            Schema::table('expense_categories', function (Blueprint $table) {
                $table->string('type', 20)->default('operating')->after('name');
            });

            DB::table('expense_categories')
                ->where(function ($q) {
                    $q->where('name', 'like', 'Interior%Renovation%')
                        ->orWhere('name', 'like', 'Capital%')
                        ->orWhere('name', 'like', 'Assets%')
                        ->orWhere('name', 'like', 'Equipment Purchase%');
                })
                ->update(['type' => 'capex']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('expense_categories', 'type')) {
            Schema::table('expense_categories', function (Blueprint $table) {
                $table->dropColumn('type');
            });
        }
    }
};
