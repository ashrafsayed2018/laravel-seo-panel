<?php

namespace Ashraf\SeoPanel\Models;

use Illuminate\Database\Eloquent\Model;

/** Google Search numbers of one path, replaced by every run of seo-panel:search-console. */
class SeoSearchStat extends Model
{
    protected $table = 'seo_search_stats';

    protected $fillable = ['path_hash', 'path', 'clicks', 'impressions', 'position', 'queries'];

    protected $casts = ['clicks' => 'integer', 'impressions' => 'integer', 'position' => 'float', 'queries' => 'array'];
}
