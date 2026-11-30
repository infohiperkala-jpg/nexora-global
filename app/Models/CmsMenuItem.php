<?php
declare(strict_types=1);
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CmsMenuItem extends Model {
 protected $fillable=['menu_location','parent_id','label','url','locale','is_active','sort_order'];
 protected function casts(): array { return ['is_active'=>'boolean','sort_order'=>'integer']; }
}