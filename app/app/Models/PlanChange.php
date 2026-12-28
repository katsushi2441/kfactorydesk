<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 組み直しで動いた工程（前と後の時刻） */
class PlanChange extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['before_start' => 'datetime', 'before_end' => 'datetime', 'after_start' => 'datetime', 'after_end' => 'datetime'];
    }

    public function run(): BelongsTo { return $this->belongsTo(PlanRun::class, 'plan_run_id'); }

    public function step(): BelongsTo { return $this->belongsTo(OrderStep::class, 'order_step_id'); }

    /** 何分ずれたか（＋は後ろへ・−は前へ）。前の計画が無ければ null */
    public function shiftMinutes(): ?int
    {
        if (! $this->before_start || ! $this->after_start) {
            return null;
        }
        return (int) round(($this->after_start->getTimestamp() - $this->before_start->getTimestamp()) / 60);
    }
}
