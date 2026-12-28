<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 人・金型と、分納・ロット（2026-12-29）
 *  - side_resources: 機械のほかに工程が使うもの（人・班、金型・抜型・版 など）。capacity は、同時に使える数
 *  - routing_steps / order_steps の side_resource_ids: その工程が、はじめから終わりまで使う人・金型
 *  - order_lots: 受注を分けたロット（数量・納期・出荷予定日・箱数）。ロットごとに工程が流れ、箱ができ、出荷する
 *  - order_steps.lot_id / packages.lot_id: どのロットの工程・箱か（分けていない受注は空）
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('side_resources', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->string('kind', 20)->default('person');
            $t->unsignedInteger('capacity')->default(1);
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::create('order_lots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('lot_no');
            $t->unsignedInteger('quantity');
            $t->date('due_date');
            $t->date('ship_date')->nullable();
            $t->unsignedInteger('boxes')->default(1);
            $t->string('status', 20)->default('open');
            $t->dateTime('shipped_at')->nullable();
            $t->timestamps();
            $t->unique(['order_id', 'lot_no']);
        });
        Schema::table('routing_steps', fn (Blueprint $t) => $t->json('side_resource_ids')->nullable());
        Schema::table('order_steps', function (Blueprint $t) {
            $t->json('side_resource_ids')->nullable();
            $t->foreignId('lot_id')->nullable()->index();
        });
        Schema::table('packages', fn (Blueprint $t) => $t->foreignId('lot_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('packages', fn (Blueprint $t) => $t->dropColumn('lot_id'));
        Schema::table('order_steps', fn (Blueprint $t) => $t->dropColumn(['side_resource_ids', 'lot_id']));
        Schema::table('routing_steps', fn (Blueprint $t) => $t->dropColumn('side_resource_ids'));
        Schema::dropIfExists('order_lots');
        Schema::dropIfExists('side_resources');
    }
};
