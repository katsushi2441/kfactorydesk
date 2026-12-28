<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kurage Factory Desk（kfactorydesk）の表（2026-12-28）。
 * 受注生産の工場の、受注 → 工程（計画・実績）→ 棚 → 出荷 を、受注番号を軸にして持つ。
 *   品番×数量で在庫を持つのではなく「この受注の何箱目がどの棚か」で持つ。
 *   計画の名前は frePPLe（計画のエンジン）の呼び方にそろえる: 受注=demand／工程=operation／機械=resource。
 * 社員マスタ（employees）とアカウント（users）は分けて持つ（kattend・kvgw と同じ）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->unsignedBigInteger('manager_employee_id')->nullable();   // 責任者
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->string('no', 20)->unique();           // 社員番号
            $t->string('name');
            $t->string('kana')->nullable();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title')->nullable();          // 役職
            $t->string('email')->nullable()->unique();
            $t->date('joined_on')->nullable();
            $t->date('left_on')->nullable();
            $t->string('status', 10)->default('active');   // active=在籍 leave=休職 retired=退職
            $t->text('note')->nullable();
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->string('ship_to')->nullable();        // 納品先
            $t->text('note')->nullable();
            $t->timestamps();
        });

        // 機械・ライン・外注先（計画で同時に1件しか受けられないもの）
        Schema::create('resources', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name');
            $t->string('kind', 10)->default('machine');   // machine=社内の機械 outside=外注先
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('active')->default(true);
            $t->text('note')->nullable();
            $t->timestamps();
        });

        // 機械を止める時間（故障・点検・休み）。この間は計画を置かない
        Schema::create('resource_stops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('resource_id')->constrained()->cascadeOnDelete();
            $t->dateTime('from_at');
            $t->dateTime('to_at');
            $t->string('reason')->nullable();
            $t->timestamps();
        });

        // 工程の型（よく使う工程の並び）。受注を入れるときに写す
        Schema::create('routings', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('routing_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('routing_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('seq');
            $t->string('name');
            $t->foreignId('resource_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('setup_minutes')->default(0);        // 段取り
            $t->decimal('seconds_per_unit', 10, 3)->default(0);      // 1個あたりの秒
            $t->timestamps();
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('no', 20)->unique();           // 受注番号（バーコードの鍵）
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('item_code', 20)->nullable();  // 品番（規格品。別注は空）
            $t->string('item_name');
            $t->unsignedInteger('quantity');
            $t->string('unit', 10)->default('枚');
            $t->date('due_date');                     // 納期
            $t->date('ship_date')->nullable();        // 出荷予定日
            $t->string('carrier')->nullable();        // 運送便
            $t->unsignedInteger('boxes')->default(1); // 箱数
            $t->unsignedTinyInteger('priority')->default(5);   // 1=急ぎ … 9=急がない
            $t->string('status', 12)->default('open');         // open=受注 making=製造中 made=完成 shipped=出荷済み cancelled=取り消し
            $t->dateTime('shipped_at')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
            $t->index('ship_date');
            $t->index('due_date');
        });

        // 受注ごとの工程。計画（いつ・どの機械で）と実績（着手・完了）を持つ
        Schema::create('order_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('seq');
            $t->string('name');
            $t->foreignId('resource_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('setup_minutes')->default(0);
            $t->decimal('seconds_per_unit', 10, 3)->default(0);
            $t->date('pickup_date')->nullable();      // 外注の引取日
            $t->dateTime('plan_start')->nullable();
            $t->dateTime('plan_end')->nullable();
            $t->boolean('locked')->default(false);    // 確定（組み直しで動かさない）
            $t->string('status', 10)->default('todo'); // todo=まだ started=着手 done=完了
            $t->dateTime('actual_start')->nullable();
            $t->dateTime('actual_end')->nullable();
            $t->unsignedBigInteger('started_by')->nullable();
            $t->unsignedBigInteger('done_by')->nullable();
            $t->timestamps();
            $t->unique(['order_id', 'seq']);
            $t->index(['resource_id', 'plan_start']);
        });

        // 組み直しの記録（いつ・だれが・なぜ・何が動いたか）
        Schema::create('plan_runs', function (Blueprint $t) {
            $t->id();
            $t->dateTime('at');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('engine', 20);                 // builtin=内蔵 frepple=frePPLe
            $t->string('reason')->nullable();
            $t->unsignedInteger('steps_total')->default(0);
            $t->unsignedInteger('steps_moved')->default(0);
            $t->unsignedInteger('orders_late')->default(0);
            $t->string('status', 10)->default('done'); // done / failed
            $t->text('message')->nullable();
            $t->timestamps();
        });
        Schema::create('plan_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_step_id')->constrained()->cascadeOnDelete();
            $t->dateTime('before_start')->nullable();
            $t->dateTime('before_end')->nullable();
            $t->dateTime('after_start')->nullable();
            $t->dateTime('after_end')->nullable();
            $t->timestamps();
        });

        // 棚（置き場所）
        Schema::create('racks', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();         // 棚番（バーコード）
            $t->string('zone')->nullable();           // 区画（製品倉庫・中間品置き場・出荷場 など）
            $t->string('name')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        // 現物（箱・パレット）。ラベルのバーコード1つが1件。どの棚にあるかを持つ
        Schema::create('packages', function (Blueprint $t) {
            $t->id();
            $t->string('label', 40)->unique();        // ラベルのバーコードの番号
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 10)->default('product');   // product=製品 wip=中間品
            $t->unsignedInteger('box_no')->default(1);
            $t->unsignedInteger('quantity')->nullable();
            $t->foreignId('rack_id')->nullable()->constrained()->nullOnDelete();
            $t->dateTime('stored_at')->nullable();
            $t->dateTime('shipped_at')->nullable();
            $t->timestamps();
            $t->index('rack_id');
        });

        // 移動の記録（棚に入れた・移した・積み込んだ）。書き換えも削除もしない
        Schema::create('package_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('package_id')->constrained()->cascadeOnDelete();
            $t->dateTime('at');
            $t->string('type', 10);                   // store=棚に入れた move=移した ship=積み込んだ
            $t->unsignedBigInteger('from_rack_id')->nullable();
            $t->unsignedBigInteger('to_rack_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->timestamps();
            $t->index('at');
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->dateTime('at');
            $t->string('actor', 20)->default('user'); // user / ai / system
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('action', 40);
            $t->string('target')->nullable();
            $t->string('summary', 500);
            $t->string('ip', 45)->nullable();
            $t->timestamps();
            $t->index('at');
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'package_moves', 'packages', 'racks', 'plan_changes', 'plan_runs', 'order_steps', 'orders', 'routing_steps', 'routings', 'resource_stops', 'resources', 'customers', 'employees', 'departments'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
