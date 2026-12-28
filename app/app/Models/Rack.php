<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 棚（置き場所）。棚番のバーコードを読んで、現物を入れる */
class Rack extends Model
{
    protected $guarded = [];

    protected $attributes = ['active' => true];

    protected function casts(): array { return ['active' => 'boolean']; }

    public function packages(): HasMany { return $this->hasMany(Package::class)->whereNull('shipped_at'); }

    public function label(): string { return trim($this->code.' '.($this->zone ?? '')); }
}
