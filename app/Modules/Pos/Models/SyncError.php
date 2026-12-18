<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Stores\Models\Register;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A record a till sent that could not be stored. Shown in the back office until resolved; never dropped. */
class SyncError extends Model
{
    protected $table = 'pos_sync_errors';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'resolved_at' => 'datetime'];
    }

    /** @return BelongsTo<Register, $this> */
    public function register(): BelongsTo
    {
        return $this->belongsTo(Register::class);
    }
}
