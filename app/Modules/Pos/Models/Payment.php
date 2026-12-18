<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasUuids;

    public const METHODS = ['cash', 'card', 'upi', 'store_credit', 'other'];

    public $timestamps = false;

    protected $table = 'pos_payments';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'received_at' => 'datetime'];
    }
}
