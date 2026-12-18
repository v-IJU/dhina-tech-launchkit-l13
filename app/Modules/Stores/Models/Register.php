<?php

declare(strict_types=1);

namespace App\Modules\Stores\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * A till. It owns a Sanctum token (the device signs in as the register, staff then use a PIN)
 * (that is why it is "authenticatable") and its own invoice series, so it can number invoices while offline.
 */
class Register extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'pos_registers';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $attributes = ['status' => 'active'];

    protected $fillable = ['store_id', 'code', 'name', 'device_label', 'status', 'activation_code_hash', 'activation_expires_at', 'activated_at', 'last_seen_at', 'last_synced_at'];

    protected $hidden = ['activation_code_hash'];

    protected function casts(): array
    {
        return ['activation_expires_at' => 'datetime', 'activated_at' => 'datetime', 'last_seen_at' => 'datetime', 'last_synced_at' => 'datetime'];
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return HasMany<InvoiceSeries, $this> */
    public function series(): HasMany
    {
        return $this->hasMany(InvoiceSeries::class, 'register_id');
    }

    /**
     * A one-time code (8 characters, valid 15 minutes) a manager types on the new device.
     * Creating a new code signs out any device already using this till.
     */
    public function newActivationCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // no 0/O, 1/I/L: easy to type
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $this->tokens()->delete();
        $this->update(['activation_code_hash' => hash('sha256', $code), 'activation_expires_at' => now()->addMinutes(15)]);

        return $code;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * The series for a kind (sale | credit_note) in the financial year of $at (India: 1 April to 31 March).
     */
    public function seriesFor(string $kind, ?\DateTimeInterface $at = null): InvoiceSeries
    {
        $at ??= now();
        $year = (int) $at->format('Y');
        $start = (int) $at->format('n') >= 4 ? $year : $year - 1;
        $fy = sprintf('%d-%02d', $start, ($start + 1) % 100);
        $short = substr((string) $start, 2).sprintf('%02d', ($start + 1) % 100);
        $store = $this->store;

        return InvoiceSeries::firstOrCreate(
            ['register_id' => $this->id, 'kind' => $kind, 'financial_year' => $fy],
            ['prefix' => ($kind === 'credit_note' ? 'CN-' : '').$store->code.'-'.$this->code.'-'.$short.'-', 'last_number' => 0],
        );
    }
}
