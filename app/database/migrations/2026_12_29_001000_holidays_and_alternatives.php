<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 休みの日・代わりに使える機械・手で動かした印（2026-12-29）。
 *  - holidays: 休みの日（祝日・会社の休み）と、休みの曜日に出る日（臨時の出勤日）
 *  - resource_options: その工程に使える機械の一覧（resource_id は、いま割り当てている機械）。空なら resource_id だけ
 *  - plan_changes: 機械が変わったときの前と後
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holidays', function (Blueprint $t) {
            $t->id();
            $t->date('date')->unique();
            $t->string('name')->nullable();
            $t->string('kind', 5)->default('off');   // off=休み work=出勤（休みの曜日に稼働する日）
            $t->timestamps();
        });
        foreach (['routing_steps', 'order_steps'] as $tb) {
            Schema::table($tb, fn (Blueprint $t) => $t->json('resource_options')->nullable());
        }
        Schema::table('plan_changes', function (Blueprint $t) {
            $t->unsignedBigInteger('before_resource_id')->nullable();
            $t->unsignedBigInteger('after_resource_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
        foreach (['routing_steps', 'order_steps'] as $tb) {
            Schema::table($tb, fn (Blueprint $t) => $t->dropColumn('resource_options'));
        }
        Schema::table('plan_changes', fn (Blueprint $t) => $t->dropColumn(['before_resource_id', 'after_resource_id']));
    }
};
