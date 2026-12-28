<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 社員マスタ（kvgw の社員マスタと同じ項目）。アカウント（User）とは別に持つ。
 * 退職しても消さない。アカウントのある社員は削除できない（在籍の状態を「退職」にする）。
 */
class Employee extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'active'];

    public const STATUSES = ['active' => '在籍', 'leave' => '休職', 'retired' => '退職'];

    protected function casts(): array { return ['joined_on' => 'date', 'left_on' => 'date']; }

    protected static function booted(): void
    {
        static::deleting(function (Employee $e) {
            if ($e->recordCount() > 0) {
                throw new \DomainException('アカウントのある社員は削除できません。在籍の状態を「退職」にしてください。');
            }
        });
        static::created(fn (Employee $e) => auth()->check() ? AuditLog::note('employee', '社員を登録した: '.$e->label(), null, 'employee:'.$e->id) : null);
        static::updated(function (Employee $e) {
            if (auth()->check() && ($ch = array_diff(array_keys($e->getChanges()), ['updated_at']))) {
                AuditLog::note('employee', '社員を直した: '.$e->label().'（'.implode('・', $ch).'）', null, 'employee:'.$e->id);
            }
        });
        static::deleted(fn (Employee $e) => auth()->check() ? AuditLog::note('employee', '社員を削除した（記録なし）: '.$e->label(), null, 'employee:'.$e->id) : null);
    }

    public function department(): BelongsTo { return $this->belongsTo(Department::class); }

    public function user(): HasOne { return $this->hasOne(User::class); }

    public function recordCount(): int { return User::where('employee_id', $this->id)->count(); }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? (string) $this->status; }

    public function label(): string { return "{$this->no} {$this->name}"; }
}
