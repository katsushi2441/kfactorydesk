<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 倉庫管理へ送ったものの控え（1行が、入荷の予定か出荷の指示の1件） */
class WarehouseLinkRow extends Model
{
    protected $table = 'warehouse_links';

    protected $guarded = [];

    protected $casts = ['done_at' => 'datetime'];
}
