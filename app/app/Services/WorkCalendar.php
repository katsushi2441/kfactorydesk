<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * 稼働の時間（何曜日の何時から何時まで機械を動かすか）。計画はこの時間の中にだけ置く。
 * 工程は夜や休みをまたいでよい（終業で止まり、次の始業から続く）。
 */
class WorkCalendar
{
    /** @var int[] */
    private array $days;
    private int $start;   // 始業（その日の0時からの分）
    private int $end;

    public function __construct(?string $start = null, ?string $end = null, ?string $days = null)
    {
        $this->start = self::toMin($start ?? (string) config('kfactorydesk.work_start', '08:00'));
        $this->end = self::toMin($end ?? (string) config('kfactorydesk.work_end', '17:00'));
        $this->days = array_map('intval', array_filter(explode(',', $days ?? (string) config('kfactorydesk.workdays', '1,2,3,4,5')), 'strlen'));
        if ($this->end <= $this->start || ! $this->days) {
            throw new \InvalidArgumentException('稼働の時間の設定が正しくありません（始業 < 終業・稼働する曜日が1つ以上）。');
        }
    }

    private static function toMin(string $hm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hm) + [0, 0]);
        return $h * 60 + $m;
    }

    public function startMin(): int { return $this->start; }

    public function endMin(): int { return $this->end; }

    /** @return int[] */
    public function days(): array { return $this->days; }

    /** 休みの日・臨時の出勤日（日付 => off/work）。1回の処理のあいだは覚えておく */
    private static ?array $holidays = null;

    public static function forgetHolidays(): void { self::$holidays = null; }

    /** @return array<string, string> */
    public static function holidays(): array
    {
        if (self::$holidays === null) {
            try {
                self::$holidays = \App\Models\Holiday::query()->get(['date', 'kind'])->mapWithKeys(fn ($h) => [$h->date->toDateString() => $h->kind])->all();
            } catch (\Throwable) {
                self::$holidays = [];   // 表がまだ無いとき（入れた直後の移行の前）
            }
        }
        return self::$holidays;
    }

    /** 稼働する日か: 休みの日は稼働しない。臨時の出勤日は、休みの曜日でも稼働する */
    public function isWorkday(Carbon $d): bool
    {
        $k = self::holidays()[$d->toDateString()] ?? null;
        return $k === 'off' ? false : ($k === 'work' ? true : in_array($d->dayOfWeek, $this->days, true));
    }

    /** その時刻が稼働の外なら、次に稼働が始まる時刻へ進める */
    public function align(Carbon $t): Carbon
    {
        $t = $t->copy()->second(0);
        for ($i = 0; $i < 400; $i++) {
            $m = $t->hour * 60 + $t->minute;
            if ($this->isWorkday($t) && $m < $this->end) {
                return $m < $this->start ? $t->copy()->startOfDay()->addMinutes($this->start) : $t;
            }
            $t = $t->copy()->addDay()->startOfDay()->addMinutes($this->start);
        }
        return $t;
    }

    /** 稼働の時間だけを数えて、分を足す */
    public function add(Carbon $from, int $minutes): Carbon
    {
        $t = $this->align($from);
        $left = max(0, $minutes);
        for ($i = 0; $i < 2000 && $left > 0; $i++) {
            $room = $this->end - ($t->hour * 60 + $t->minute);
            if ($left <= $room) {
                return $t->copy()->addMinutes($left);
            }
            $left -= $room;
            $t = $this->align($t->copy()->addMinutes($room));
        }
        return $t;
    }

    /** 2つの時刻のあいだの、稼働の時間（分） */
    public function between(Carbon $from, Carbon $to): int
    {
        $t = $this->align($from);
        $sum = 0;
        for ($i = 0; $i < 2000 && $t->lt($to); $i++) {
            $dayEnd = $t->copy()->startOfDay()->addMinutes($this->end);
            $stop = $to->lt($dayEnd) ? $to : $dayEnd;
            $sum += max(0, (int) floor(($stop->getTimestamp() - $t->getTimestamp()) / 60));
            $t = $this->align($dayEnd);
        }
        return $sum;
    }
}
