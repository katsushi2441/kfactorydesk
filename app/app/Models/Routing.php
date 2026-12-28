<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 工程の型（よく使う工程の並び）。受注を入れるときに写す */
class Routing extends Model
{
    protected $guarded = [];

    public function steps(): HasMany { return $this->hasMany(RoutingStep::class)->orderBy('seq'); }

    public function materials(): HasMany { return $this->hasMany(RoutingMaterial::class); }
}
