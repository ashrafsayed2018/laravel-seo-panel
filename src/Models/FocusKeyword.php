<?php

namespace Ashraf\SeoPanel\Models;

use Ashraf\SeoPanel\Support\KeywordNormalizer;
use Illuminate\Database\Eloquent\Model;

class FocusKeyword extends Model
{
    protected $table = 'seo_focus_keywords';

    protected $fillable = ['model_type', 'model_id', 'locale', 'keyword', 'secondary', 'synonyms', 'important'];

    protected $casts = ['secondary' => 'array', 'synonyms' => 'array', 'important' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (self $row) {
            $row->keyword_key = KeywordNormalizer::key($row->keyword);
        });
    }
}
