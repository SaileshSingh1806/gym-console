<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\BelongsToTenant;

class StaffScheduleRequest extends Model {
    use BelongsToTenant;
    protected $fillable = ['tenant_id','user_id','type','start_date','end_date','replacement_date','leave_kind','reason','status','reviewed_by','reviewed_at','review_comment'];
    protected function casts(): array { return ['start_date'=>'date','end_date'=>'date','replacement_date'=>'date','reviewed_at'=>'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class,'reviewed_by'); }
}
