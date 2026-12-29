<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 倉庫管理（Kurage Warehouse Desk）へ送ったものの控え。つないだときだけ使う */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_links', function (Blueprint $t) {
            $t->id();
            $t->string('ext_ref', 80)->unique();      // 倉庫管理へ渡した番号（FD-IN-受注番号[-ロット]／FD-OUT-…）
            $t->string('kind', 10);                   // inbound=完成品の入荷の予定 outbound=出荷の指示
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_lot_id')->nullable();
            $t->string('warehouse_no', 20)->nullable();   // 倉庫管理の側の番号（IN…／OUT…）
            $t->string('status', 20)->nullable();         // 倉庫管理の側の状態
            $t->dateTime('done_at')->nullable();          // 受け入れが終わった／出荷済みになった時刻
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_links');
    }
};
