<?php
namespace App\Models;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class CustomDietPlan extends Model {
    use BelongsToTenant;
    protected $fillable=['tenant_id','member_id','created_by','title','plan_date','content_html','pdf_path','published_at'];
    protected $casts=['plan_date'=>'date','published_at'=>'datetime'];
    public function member(){return $this->belongsTo(Member::class);}
    public function author(){return $this->belongsTo(User::class,'created_by');}
}