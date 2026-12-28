<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 人・金型。機械のほかに、工程がはじめから終わりまで使うもの（オペレーター・班・資格のある人、金型・抜型・版・治具）。
 * capacity は同時に使える数（1人の担当・1枚の型なら 1、2人の班なら 2）。計画は、この数を超えて重ねない。
 */
class SideResource extends Model
{
    protected $guarded = [];

    protected $attributes = ['kind' => 'person', 'capacity' => 1, 'active' => true, 'sort' => 0];

    public const KINDS = ['person' => '人・班', 'die' => '金型・抜型・版', 'other' => 'そのほか'];

    protected function casts(): array { return ['active' => 'boolean']; }

    public function kindLabel(): string { return self::KINDS[$this->kind] ?? (string) $this->kind; }

    public function label(): string { return $this->code.' '.$this->name; }

    /** 選ぶ欄の中身（id => 表示） */
    public static function options(): array
    {
        return static::where('active', true)->orderBy('sort')->orderBy('id')->get()->mapWithKeys(fn (self $r) => [$r->id => $r->label().($r->capacity > 1 ? '（同時に '.$r->capacity.'）' : '')])->all();
    }
}
