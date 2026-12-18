<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Console;

use App\Modules\Inventory\Support\StockService;
use Illuminate\Console\Command;

class RebuildStockCommand extends Command
{
    protected $signature = 'inventory:rebuild';

    protected $description = 'Recalculate stock levels from the stock movement ledger';

    public function handle(StockService $stock): int
    {
        $this->components->info('Rebuilt '.$stock->rebuild().' stock level(s) from the ledger.');

        return self::SUCCESS;
    }
}
