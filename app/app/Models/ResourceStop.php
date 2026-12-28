<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 機械を止める時間（故障・点検）。この間は計画を置かない */
class ResourceStop extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['from_at' => 'datetime', 'to_at' => 'datetime']; }

    public function resource(): BelongsTo { return $this->belongsTo(Machine::class, 'resource_id'); }
}
