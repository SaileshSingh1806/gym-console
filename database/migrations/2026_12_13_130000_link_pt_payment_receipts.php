<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('member_payments', function (Blueprint $table) {
            $table->foreignId('member_pt_package_id')->nullable()->constrained('member_pt_packages')->restrictOnDelete();
            $table->string('submission_key', 64)->nullable();
            $table->unique(['tenant_id', 'submission_key']);
        });
    }

    public function down(): void
    {
        Schema::table('member_payments', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'submission_key']);
            $table->dropConstrainedForeignId('member_pt_package_id');
            $table->dropColumn('submission_key');
        });
    }
};
