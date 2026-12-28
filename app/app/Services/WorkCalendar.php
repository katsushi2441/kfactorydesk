<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * 稼働の時間（何曜日の何時から何時まで動かすか）。計画はこの時間の中にだけ置く。
 * 工程は夜や休みをまたいでよい（稼働が終わると止まり、次の稼働から続く）。
 *
 * 稼働は「交替（シフト）」の集まりで表す: [曜日の一覧, 開始, 終了]。終了が開始より前（か同じ）なら、次の日の朝まで（夜勤）。
 *  - 何も渡さなければ、工場の決まった稼働（設定の work_start〜work_end・workdays）
 *  - 機械ごとの稼働は、マスタ「稼働の型」を機械に付ける（forMachine()）
 * 休みの日は、その日に始まる交替が無い（前の日の夜勤の続きは動く）。臨時の出勤日は、その曜日の交替が無ければ、週の最初の稼働日と同じ交替で動く。
 */
class WorkCalendar
{
    /** @var array<int, array{days: int[], start: int, end: int}> end は start より大きい（1440 を超えたら次の日まで） */
    private array $shifts = [];

    /** @var array<string, array<int, array{0: int, 1: int}>> 日付 => その日の0時からの分で表した稼働 */
    private array $cache = [];

    /**
     * @param  string|array|null  $start  始業の時刻（'08:00'）か、交替の一覧 [['days' => [1,2,3,4,5], 'start' => '08:00', 'end' => '17:00'], …]
     */
    public function __construct(string|array|null $start = null, ?string $end = null, ?string $days = null)
    {
        if (is_array($start)) {
            foreach ($start as $s) {
                $a = self::toMin((string) ($s['start'] ?? ''));
                $b = self::toMin((string) ($s['end'] ?? ''));
                $d = array_values(array_unique(array_map('intval', (array) ($s['days'] ?? []))));
                if ($d) {
                    $this->shifts[] = ['days' => $d, 'start' => $a, 'end' => $b > $a ? $b : $b + 1440];
                }
            }
        } else {
            $a = self::toMin($start ?? (string) config('kfactorydesk.work_start', '08:00'));
            $b = self::toMin($end ?? (string) config('kfactorydesk.work_end', '17:00'));
            $d = array_map('intval', array_filter(explode(',', $days ?? (string) config('kfactorydesk.workdays', '1,2,3,4,5')), 'strlen'));
            if ($b > $a && $d) {
                $this->shifts[] = ['days' => $d, 'start' => $a, 'end' => $b];
            }
        }
        if (! $this->shifts) {
            throw new \InvalidArgumentException('稼働の時間が正しくありません（交替が1つ以上・稼働する曜日が1つ以上）。');
        }
    }

    private static function toMin(string $hm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hm) + [0, 0]);
        return max(0, min(1440, $h * 60 + $m));
    }

    /** 機械ごとの稼働（稼働の型が付いていなければ、工場の決まった稼働） */
    private static array $byMachine = [];

    public static function forMachine(?int $machineId): self
    {
        $key = (int) $machineId;
        if (! isset(self::$byMachine[$key])) {
            $shifts = null;
            try {
                $shifts = $machineId ? \App\Models\Machine::with('workPattern')->find($machineId)?->workPattern?->shifts : null;
            } catch (\Throwable) {
                // 表がまだ無いとき
            }
            try {
                self::$byMachine[$key] = $shifts ? new self($shifts) : new self();
            } catch (\InvalidArgumentException) {
                self::$byMachine[$key] = new self();   // 中身の無い型は、工場の決まった稼働にする
            }
        }
        return self::$byMachine[$key];
    }

    public static function forget(): void
    {
        self::$byMachine = [];
        self::$holidays = null;
    }

    /** いちばん早い始まり（その日の0時からの分）。夜勤で日をまたぐ交替があれば 0 */
    public function startMin(): int
    {
        return max(array_column($this->shifts, 'end')) > 1440 ? 0 : min(array_column($this->shifts, 'start'));
    }

    /** いちばん遅い終わり。夜勤で日をまたぐ交替があれば 1440 */
    public function endMin(): int { return min(1440, max(array_column($this->shifts, 'end'))); }

    /** 稼働する曜日（交替が始まる曜日） @return int[] */
    public function days(): array
    {
        $d = array_values(array_unique(array_merge(...array_column($this->shifts, 'days'))));
        sort($d);
        return $d;
    }

    /** 交替の一覧（frePPLe に渡すとき・確かめ用） */
    public function shifts(): array { return $this->shifts; }

    /** 休みの日・臨時の出勤日（日付 => off/work）。1回の処理のあいだは覚えておく */
    private static ?array $holidays = null;

    public static function forgetHolidays(): void { self::forget(); }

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

    /** その日に始まる交替 @return array<int, array{0: int, 1: int}> [開始, 終了]（終了は 1440 を超えることがある） */
    private function starting(Carbon $d): array
    {
        $k = self::holidays()[$d->toDateString()] ?? null;
        if ($k === 'off') {
            return [];
        }
        $w = $d->dayOfWeek;
        $pick = fn (int $w) => array_values(array_map(fn ($s) => [$s['start'], $s['end']], array_filter($this->shifts, fn ($s) => in_array($w, $s['days'], true))));
        $list = $pick($w);
        if (! $list && $k === 'work') {   // 臨時の出勤日: 週の最初の稼働日（月曜から数える）と同じ交替
            $first = collect([1, 2, 3, 4, 5, 6, 0])->first(fn ($x) => in_array($x, $this->days(), true));
            $list = $pick($first);
        }
        return $list;
    }

    /** 稼働する日か（その日に始まる交替があるか）。休みの日は稼働しない。臨時の出勤日は、休みの曜日でも稼働する */
    public function isWorkday(Carbon $d): bool { return (bool) $this->starting($d); }

    /** その日の稼働（0時からの分。重なりはまとめる）。前の日の夜勤の続きも入る @return array<int, array{0: int, 1: int}> */
    public function windows(Carbon $d): array
    {
        $key = $d->toDateString();
        if (! isset($this->cache[$key])) {
            $w = [];
            foreach ($this->starting($d) as [$a, $b]) {
                $w[] = [$a, min(1440, $b)];
            }
            foreach ($this->starting($d->copy()->subDay()) as [$a, $b]) {
                if ($b > 1440) {
                    $w[] = [0, $b - 1440];
                }
            }
            usort($w, fn ($x, $y) => $x[0] <=> $y[0]);
            $m = [];
            foreach ($w as [$a, $b]) {
                if ($m && $a <= $m[count($m) - 1][1]) {
                    $m[count($m) - 1][1] = max($m[count($m) - 1][1], $b);
                } elseif ($b > $a) {
                    $m[] = [$a, $b];
                }
            }
            $this->cache[$key] = $m;
        }
        return $this->cache[$key];
    }

    /** その時刻に稼働しているか */
    public function isWorking(Carbon $t): bool
    {
        $m = $t->hour * 60 + $t->minute;
        foreach ($this->windows($t) as [$a, $b]) {
            if ($m >= $a && $m < $b) {
                return true;
            }
        }
        return false;
    }

    /** その時刻が稼働の外なら、次に稼働が始まる時刻へ進める */
    public function align(Carbon $t): Carbon
    {
        $t = $t->copy()->second(0);
        $m = $t->hour * 60 + $t->minute;
        $day = $t->copy()->startOfDay();
        for ($i = 0; $i < 400; $i++) {
            foreach ($this->windows($day) as [$a, $b]) {
                if ($m < $b) {
                    return $day->copy()->addMinutes(max($a, $m));
                }
            }
            $day = $day->copy()->addDay();
            $m = 0;
        }
        return $t;
    }

    /** 稼働の時間だけを数えて、分を足す。ちょうど稼働の終わりで足し終わるときは、その終わりの時刻を返す */
    public function add(Carbon $from, int $minutes): Carbon
    {
        $t = $this->align($from);
        $left = max(0, $minutes);
        if ($left === 0) {
            return $t;
        }
        $m = $t->hour * 60 + $t->minute;
        $day = $t->copy()->startOfDay();
        for ($i = 0; $i < 4000; $i++) {
            foreach ($this->windows($day) as [$a, $b]) {
                if ($m >= $b) {
                    continue;
                }
                $s = max($a, $m);
                if ($left <= $b - $s) {
                    return $day->copy()->addMinutes($s + $left);
                }
                $left -= $b - $s;
            }
            $day = $day->copy()->addDay();
            $m = 0;
        }
        return $day;
    }

    /** 2つの時刻のあいだの、稼働の時間（分） */
    public function between(Carbon $from, Carbon $to): int
    {
        if ($to->lte($from)) {
            return 0;
        }
        $sum = 0;
        $day = $from->copy()->startOfDay();
        $last = $to->copy()->startOfDay();
        $fm = $from->hour * 60 + $from->minute;
        $tm = $to->hour * 60 + $to->minute;
        for ($i = 0; $i < 4000 && $day->lte($last); $i++) {
            $lo = $day->equalTo($from->copy()->startOfDay()) ? $fm : 0;
            $hi = $day->equalTo($last) ? $tm : 1440;
            foreach ($this->windows($day) as [$a, $b]) {
                $sum += max(0, min($b, $hi) - max($a, $lo));
            }
            $day = $day->copy()->addDay();
        }
        return $sum;
    }

    /**
     * この期間の稼働を、つながったものはまとめて返す（日をまたぐ夜勤は1つになる）
     *
     * @return array<int, array{0: Carbon, 1: Carbon}>
     */
    public function segments(Carbon $from, Carbon $to): array
    {
        $out = [];
        $day = $from->copy()->startOfDay();
        for ($i = 0; $i < 4000 && $day->lt($to); $i++) {
            foreach ($this->windows($day) as [$a, $b]) {
                $s = $day->copy()->addMinutes($a);
                $e = $day->copy()->addMinutes($b);
                if ($e->lte($from) || $s->gte($to)) {
                    continue;
                }
                $s = $s->lt($from) ? $from->copy() : $s;
                $e = $e->gt($to) ? $to->copy() : $e;
                if ($out && $out[count($out) - 1][1]->equalTo($s)) {
                    $out[count($out) - 1][1] = $e;
                } else {
                    $out[] = [$s, $e];
                }
            }
            $day = $day->copy()->addDay();
        }
        return $out;
    }
}
