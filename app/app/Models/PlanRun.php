<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 組み直しの記録（いつ・だれが・なぜ・何件動いたか）。消さない */
class PlanRun extends Model
{
    protected $guarded = [];

    public const ENGINES = ['builtin' => '内蔵', 'frepple_ortools' => 'frePPLe＋OR-Tools', 'ortools' => 'OR-Tools', 'frepple' => 'frePPLe'];

    public const MODES = ['keep' => 'なるべく動かさない', 'pack' => '段取りを減らして並べ直す'];

    protected function casts(): array { return ['at' => 'datetime']; }

    public function changes(): HasMany { return $this->hasMany(PlanChange::class); }

    public function materialPlans(): HasMany { return $this->hasMany(MaterialPlan::class)->orderBy('order_at'); }

    public function engineLabel(): string { return self::ENGINES[$this->engine] ?? (string) $this->engine; }
}
