<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 機械・ライン・外注先。同時に受けられる工程は1つ（計画で重ねない） */
class Machine extends Model
{
    protected $table = 'resources';   // 表の名前は frePPLe の呼び方（resource）のまま

    protected $guarded = [];

    protected $attributes = ['kind' => 'machine', 'active' => true, 'sort' => 0];

    public const KINDS = ['machine' => '社内の機械', 'outside' => '外注先'];

    protected function casts(): array { return ['active' => 'boolean']; }

    protected static function booted(): void
    {
        static::saved(fn () => \App\Services\WorkCalendar::forget());
    }

    public function workPattern(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(WorkPattern::class); }

    /** この機械の稼働（稼働の型が無ければ、工場の決まった稼働） */
    public function calendar(): \App\Services\WorkCalendar { return \App\Services\WorkCalendar::forMachine($this->id); }

    public function steps(): HasMany { return $this->hasMany(OrderStep::class, 'resource_id'); }

    public function stops(): HasMany { return $this->hasMany(ResourceStop::class, 'resource_id'); }
}
