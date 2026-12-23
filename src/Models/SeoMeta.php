<?php

namespace Ashraf\SeoPanel\Models;

use Illuminate\Database\Eloquent\Model;

class SeoMeta extends Model
{
    /** Empty form values. */
    public const DEFAULTS = ['title' => '', 'canonical' => '', 'noindex' => false, 'nofollow' => false, 'og_title' => '', 'og_description' => '', 'og_image' => ''];

    protected $table = 'seo_meta';

    protected $fillable = ['model_type', 'model_id', 'locale', 'title', 'canonical', 'noindex', 'nofollow', 'og_title', 'og_description', 'og_image'];

    protected $casts = ['noindex' => 'boolean', 'nofollow' => 'boolean'];

    /** Values for a form, without nulls. */
    public function toForm(): array
    {
        return array_map(fn ($value) => $value ?? '', $this->only(array_keys(self::DEFAULTS)));
    }
}
