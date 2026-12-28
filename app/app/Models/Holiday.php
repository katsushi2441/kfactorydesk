<?php

namespace App\Models;

use App\Services\WorkCalendar;
use Illuminate\Database\Eloquent\Model;

/** 休みの日（祝日・会社の休み）と、臨時の出勤日。計画は、休みの日には置かない */
class Holiday extends Model
{
    protected $guarded = [];

    public const KINDS = ['off' => '休み', 'work' => '出勤（休みの曜日に稼働する日）'];

    protected $attributes = ['kind' => 'off'];

    protected function casts(): array { return ['date' => 'date']; }

    protected static function booted(): void
    {
        static::saved(fn () => WorkCalendar::forgetHolidays());
        static::deleted(fn () => WorkCalendar::forgetHolidays());
    }
}
