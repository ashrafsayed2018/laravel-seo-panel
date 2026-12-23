<?php

namespace Ashraf\SeoPanel\Tests\Support\Models;

use Ashraf\SeoPanel\Concerns\HasFocusKeywords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** JSON translations, no slug: the address comes from the zone. */
class ZoneService extends Model
{
    use HasFocusKeywords;

    protected $table = 'zone_services';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['title' => 'array', 'body' => 'array'];

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function seoUrl(string $locale): ?string
    {
        return $this->zone ? url("/{$locale}/zones/{$this->zone->{"slug_{$locale}"}}/dryers") : null;
    }
}
