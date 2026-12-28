<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 段取りの組（2026-12-28・OR-Tools の版）。同じ機械で、同じ「段取りの組」の工程が続くと、段取りが短くなる（setup_minutes_same）。
 * 組み直しの記録に、組み直し方（mode）と段取りの合計を残す。
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['routing_steps', 'order_steps'] as $tb) {
            Schema::table($tb, function (Blueprint $t) {
                $t->string('setup_key', 40)->nullable();                 // 段取りの組（用紙・色・抜型など。空なら、いつも段取りは全部かかる）
                $t->unsignedInteger('setup_minutes_same')->nullable();   // 同じ組が続くときの段取り（分）
            });
        }
        Schema::table('plan_runs', function (Blueprint $t) {
            $t->string('mode', 10)->nullable();                          // keep=なるべく動かさない pack=段取りを減らして並べ直す
            $t->unsignedInteger('setup_minutes')->nullable();            // 動かした工程の段取りの合計（分）
            $t->unsignedInteger('setup_minutes_full')->nullable();       // 並びを考えないときの段取りの合計（分）
        });
    }

    public function down(): void
    {
        foreach (['routing_steps', 'order_steps'] as $tb) {
            Schema::table($tb, fn (Blueprint $t) => $t->dropColumn(['setup_key', 'setup_minutes_same']));
        }
        Schema::table('plan_runs', fn (Blueprint $t) => $t->dropColumn(['mode', 'setup_minutes', 'setup_minutes_full']));
    }
};
