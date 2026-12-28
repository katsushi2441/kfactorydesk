<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 組み直しの記録（いつ・だれが・なぜ・何件動いたか）。消さない */
class PlanRun extends Model
{
    protected $guarded = [];

    public const ENGINES = ['builtin' => '内蔵', 'frepple' => 'frePPLe'];

    protected function casts(): array { return ['at' => 'datetime']; }

    public function changes(): HasMany { return $this->hasMany(PlanChange::class); }

    public function materialPlans(): HasMany { return $this->hasMany(MaterialPlan::class)->orderBy('order_at'); }

    public function engineLabel(): string { return self::ENGINES[$this->engine] ?? (string) $this->engine; }
}
