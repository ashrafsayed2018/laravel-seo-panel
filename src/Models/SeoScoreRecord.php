<?php

namespace Ashraf\SeoPanel\Models;

use Illuminate\Database\Eloquent\Model;

/** The last calculated score of a page, so lists and the dashboard need not score every page again. */
class SeoScoreRecord extends Model
{
    protected $table = 'seo_scores';

    protected $fillable = ['model_type', 'model_id', 'locale', 'score', 'readability', 'ruleset', 'issues'];

    protected $casts = ['score' => 'integer', 'readability' => 'integer', 'ruleset' => 'integer', 'issues' => 'array'];
}
