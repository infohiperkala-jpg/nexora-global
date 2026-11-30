<?php
declare(strict_types=1);
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class CmsBanner extends Model {
 protected $fillable=['placement','image_path','target_url','status','sort_order','starts_at','ends_at'];
 protected function casts(): array { return ['sort_order'=>'integer','starts_at'=>'datetime','ends_at'=>'datetime']; }
 public function translations(): HasMany { return $this->hasMany(CmsBannerTranslation::class,'banner_id'); }
}