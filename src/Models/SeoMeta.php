<?php

namespace Ashraf\SeoPanel\Models;

use Illuminate\Database\Eloquent\Model;

class SeoMeta extends Model
{
    protected $table = 'seo_meta';

    protected $fillable = ['model_type', 'model_id', 'locale', 'title', 'canonical', 'noindex'];

    protected $casts = ['noindex' => 'boolean'];
}
