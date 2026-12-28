<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 材料（2026-12-28）。在庫・仕入先の日数・入荷の予定・受注ごとの必要量を持つ。
 * 内蔵のエンジンは材料を見ない（過不足を数えて見せるだけ）。frePPLe のエンジンは、材料が入る日に合わせて計画し、発注の案（material_plans）を出す。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('materials', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->string('unit', 10)->default('枚');
            $t->decimal('on_hand', 14, 2)->default(0);          // いまの在庫
            $t->string('supplier')->nullable();                 // 仕入先
            $t->unsignedInteger('lead_days')->default(0);       // 発注してから入るまでの日数（暦の日）
            $t->decimal('order_min', 14, 2)->default(0);        // 発注の最小の数（0 は決まり無し）
            $t->decimal('order_multiple', 14, 2)->default(0);   // 発注の単位（0 は決まり無し）
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        // 工程の型で使う材料（製品1個あたり）。受注を入れるときに、数量を掛けて写す
        Schema::create('routing_materials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('routing_id')->constrained()->cascadeOnDelete();
            $t->foreignId('material_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity_per', 14, 4);
            $t->timestamps();
        });
        // 受注ごとの材料（その受注で使う数）。最初の工程に着手したときに、在庫から引く（issued_at）
        Schema::create('order_materials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('material_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity', 14, 2);
            $t->dateTime('issued_at')->nullable();
            $t->timestamps();
        });
        // 入荷の予定（発注済み）。受け入れると在庫に足す
        Schema::create('material_arrivals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity', 14, 2);
            $t->date('due_date');
            $t->string('note')->nullable();
            $t->dateTime('received_at')->nullable();
            $t->timestamps();
        });
        // 発注の案（frePPLe が組み直しのときに出す。次の組み直しで入れ替わる）
        Schema::create('material_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('material_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity', 14, 2);
            $t->dateTime('order_at');                 // この日までに発注する
            $t->dateTime('arrive_at');                // この日に入る
            $t->json('orders')->nullable();           // どの受注の分か（受注番号 => 数）
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['material_plans', 'material_arrivals', 'order_materials', 'routing_materials', 'materials'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
