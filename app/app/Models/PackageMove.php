<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 移動の記録。書き換えも削除もしない */
class PackageMove extends Model
{
    protected $guarded = [];

    public const TYPES = ['store' => '棚に入れた', 'move' => '移した', 'ship' => '積み込んだ', 'use' => '使い切った'];

    protected function casts(): array { return ['at' => 'datetime']; }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \DomainException('移動の記録は書き換えられません。'));
        static::deleting(fn () => throw new \DomainException('移動の記録は削除できません。'));
    }

    public function package(): BelongsTo { return $this->belongsTo(Package::class); }

    public function fromRack(): BelongsTo { return $this->belongsTo(Rack::class, 'from_rack_id'); }

    public function toRack(): BelongsTo { return $this->belongsTo(Rack::class, 'to_rack_id'); }

    public function typeLabel(): string { return self::TYPES[$this->type] ?? (string) $this->type; }
}
