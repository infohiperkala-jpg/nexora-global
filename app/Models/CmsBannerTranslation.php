<?php
declare(strict_types=1);
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CmsBannerTranslation extends Model {
 protected $fillable=['banner_id','locale','title','subtitle','button_label'];
}