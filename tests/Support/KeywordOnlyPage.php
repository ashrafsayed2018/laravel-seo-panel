<?php

namespace Ashraf\SeoPanel\Tests\Support;

use Ashraf\SeoPanel\Concerns\HasFocusKeywords;
use Illuminate\Database\Eloquent\Model;

class KeywordOnlyPage extends Model
{
    use HasFocusKeywords;

    protected $table = 'test_pages';

    public $timestamps = false;

    protected $guarded = [];
}
