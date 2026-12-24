<?php

namespace Ashraf\SeoPanel\Tests\Support;

use Illuminate\Database\Eloquent\SoftDeletes;

class SoftPage extends Page
{
    use SoftDeletes;
}
