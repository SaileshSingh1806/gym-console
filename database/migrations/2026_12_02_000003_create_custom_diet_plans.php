<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('custom_diet_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title',160);
            $table->date('plan_date');
            $table->longText('content_html');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id','member_id','published_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('custom_diet_plans'); }
};