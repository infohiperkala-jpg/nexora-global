<?php
declare(strict_types=1);
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class CmsPage extends Model {
 protected $fillable=['slug','status','show_in_footer','sort_order','created_by'];
 protected function casts(): array { return ['show_in_footer'=>'boolean','sort_order'=>'integer']; }
 public function translations(): HasMany { return $this->hasMany(CmsPageTranslation::class,'page_id'); }
}