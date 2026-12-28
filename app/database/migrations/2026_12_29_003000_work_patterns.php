<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 交替勤務・機械ごとの稼働時間（2026-12-29）
 *  - work_patterns: 稼働の型。shifts は交替の一覧 [{name, days: [1,2,3,4,5], start: "08:00", end: "17:00"}]（end が start より前なら次の日まで）
 *  - resources.work_pattern_id: その機械の稼働の型（空なら、工場の決まった稼働）
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_patterns', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->json('shifts');
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::table('resources', fn (Blueprint $t) => $t->foreignId('work_pattern_id')->nullable());
    }

    public function down(): void
    {
        Schema::table('resources', fn (Blueprint $t) => $t->dropColumn('work_pattern_id'));
        Schema::dropIfExists('work_patterns');
    }
};
