<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 部署。責任者（manager_employee_id）を1人持つ */
class Department extends Model
{
    protected $guarded = [];

    public function manager(): BelongsTo { return $this->belongsTo(Employee::class, 'manager_employee_id'); }

    public function employees(): HasMany { return $this->hasMany(Employee::class); }
}
