<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('desk_cash_closings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id');
            $t->date('business_date');
            $t->unsignedBigInteger('closed_by');
            foreach (['opening','receipts','refunds','expenses','expected','counted','variance'] as $key) {
                $t->bigInteger($key);
            }
            $t->text('notes')->nullable();
            $t->timestamp('closed_at');
            $t->unique(['tenant_id','branch_id','business_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('desk_cash_closings');
    }
};
