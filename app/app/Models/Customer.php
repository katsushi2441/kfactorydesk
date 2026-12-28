<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 得意先 */
class Customer extends Model
{
    protected $guarded = [];

    public function orders(): HasMany { return $this->hasMany(Order::class); }
}
