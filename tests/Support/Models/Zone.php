<?php

namespace Ashraf\SeoPanel\Tests\Support\Models;

use Ashraf\SeoPanel\Concerns\HasFocusKeywords;
use Ashraf\SeoPanel\Concerns\HasSeoMeta;
use Illuminate\Database\Eloquent\Model;

/** "name_ar" columns, text in two columns, its own SEO title. */
class Zone extends Model
{
    use HasFocusKeywords, HasSeoMeta;

    protected $table = 'zones';

    public $timestamps = false;

    protected $guarded = [];
}
