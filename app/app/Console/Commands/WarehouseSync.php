<?php

namespace App\Console\Commands;

use App\Services\WarehouseLink;
use Illuminate\Console\Command;

/**
 * 倉庫管理（Kurage Warehouse Desk）と同期する。cron で数分ごとに動かす（例 5分ごと）。
 *   php artisan kfactorydesk:warehouse-sync          同期する
 *   php artisan kfactorydesk:warehouse-sync --ping   つながるかだけ確かめる
 */
class WarehouseSync extends Command
{
    protected $signature = 'kfactorydesk:warehouse-sync {--ping : つながるかだけ確かめる}';

    protected $description = '倉庫管理（Kurage Warehouse Desk）と同期する';

    public function handle(): int
    {
        if (! WarehouseLink::enabled()) {
            $this->line('倉庫管理とつなぐ設定がありません（.env の KFACTORYDESK_WAREHOUSE_URL と KFACTORYDESK_WAREHOUSE_TOKEN）。何もしません。');
            return self::SUCCESS;
        }
        try {
            if ($this->option('ping')) {
                $j = WarehouseLink::ping();
                $this->info('倉庫管理につながります: '.($j['name'] ?? '').'（倉庫 '.implode('・', array_keys((array) ($j['warehouses'] ?? []))).'）');
                return self::SUCCESS;
            }
            $r = WarehouseLink::sync();
            $this->info(WarehouseLink::summary($r));
            return $r['errors'] ? self::FAILURE : self::SUCCESS;
        } catch (\DomainException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
