<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void {
        Schema::create('staff_schedule_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type',20);
            $table->date('start_date');
            $table->date('end_date');
            $table->date('replacement_date')->nullable();
            $table->string('leave_kind',20)->nullable();
            $table->text('reason');
            $table->string('status',20)->default('PENDING');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_comment')->nullable();
            $table->timestamps();
            $table->index(['tenant_id','user_id','status']);
            $table->index(['tenant_id','status','start_date']);
        });
        DB::table('permissions')->updateOrInsert(['name'=>'staff.leave_review'],['display_name'=>'Review Leave & Weekly Off Requests','group'=>'staff','description'=>'Approve or reject trainer leave and weekly off requests','created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void {
        Schema::dropIfExists('staff_schedule_requests');
    }
};
