<?php

namespace App\Models;

use App\Services\WorkCalendar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 稼働の型（交替勤務）。交替（シフト）ごとに、曜日・開始・終了を持つ。終了が開始より前なら、次の日の朝まで（夜勤）。
 * 機械に付けると、その機械の計画はこの時間の中にだけ置かれる。付けていない機械は、工場の決まった稼働（設定の work_start〜work_end）。
 */
class WorkPattern extends Model
{
    protected $guarded = [];

    public const DAYS = [1 => '月', 2 => '火', 3 => '水', 4 => '木', 5 => '金', 6 => '土', 0 => '日'];

    protected function casts(): array { return ['shifts' => 'array']; }

    protected static function booted(): void
    {
        static::saved(fn () => WorkCalendar::forget());
        static::deleted(fn () => WorkCalendar::forget());
    }

    public function machines(): HasMany { return $this->hasMany(Machine::class); }

    /** 交替を1行ずつの文にする（「日勤 月火水木金 08:00〜17:00」） @return string[] */
    public function lines(): array
    {
        return array_map(fn ($s) => trim(($s['name'] ?? '').' '.implode('', array_map(fn ($d) => self::DAYS[(int) $d] ?? '', (array) ($s['days'] ?? []))).' '.($s['start'] ?? '').'〜'.($s['end'] ?? '')
            .(($s['end'] ?? '') <= ($s['start'] ?? '') ? '（次の日）' : '')), (array) $this->shifts);
    }
}
