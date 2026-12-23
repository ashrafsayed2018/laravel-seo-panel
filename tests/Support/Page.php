<?php

namespace Ashraf\SeoPanel\Tests\Support;

use Ashraf\SeoPanel\Concerns\HasFocusKeywords;
use Ashraf\SeoPanel\Concerns\HasSeoMeta;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    use HasFocusKeywords, HasSeoMeta;

    protected $table = 'test_pages';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['is_published' => 'boolean'];
}
