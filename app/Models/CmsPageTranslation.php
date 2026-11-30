<?php
declare(strict_types=1);
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CmsPageTranslation extends Model {
 protected $fillable=['page_id','locale','title','meta_title','meta_description','content_blocks'];
 protected function casts(): array { return ['content_blocks'=>'array']; }
}