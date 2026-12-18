<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

use App\Modules\Catalog\Models\Variant;
use App\Modules\Inventory\Support\StockService;
use App\Modules\Pos\Models\Payment;
use App\Modules\Pos\Models\Sale;
use App\Modules\Pos\Models\SaleLine;
use App\Modules\Pos\Models\SaleReturn;
use App\Modules\Pos\Models\Shift;
use App\Modules\Pos\Models\SyncError;
use App\Modules\Stores\Models\InvoiceSeries;
use App\Modules\Stores\Models\Register;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Stores what a till sends. Rules (POS design doc, "Push rules"):
 *
 *  - records go in dependency order: shift, sale, return, void;
 *  - each record is saved in ONE transaction with its lines, payments and stock movements;
 *  - a UUID already stored answers "duplicate" (the till treats it as success): resending is always safe;
 *  - a return whose sale has not arrived yet answers "retry" and stays in the till's outbox;
 *  - anything else that cannot be stored answers "error" and lands in pos_sync_errors; it never
 *    blocks the rest of the batch;
 *  - what the customer paid is never recalculated. A GST mismatch is flagged, the sale is kept.
 */
final class SyncPusher
{
    private const ORDER = ['shift' => 1, 'sale' => 2, 'return' => 3, 'void' => 4];

    private ?string $batchId = null;

    public function __construct(private readonly StockService $stock) {}

    /**
     * @param  list<array{type?: string, data?: array<string, mixed>}>  $records
     * @return list<array{type: string, id: ?string, status: string, message?: string}>
     */
    public function push(Register $register, string $batchId, array $records): array
    {
        $this->batchId = $batchId;
        usort($records, fn ($a, $b) => (self::ORDER[$a['type'] ?? ''] ?? 9) <=> (self::ORDER[$b['type'] ?? ''] ?? 9));

        $results = [];
        foreach ($records as $record) {
            $type = (string) ($record['type'] ?? '');
            $data = is_array($record['data'] ?? null) ? $record['data'] : [];
            $id = isset($data['id']) ? (string) $data['id'] : (isset($data['sale_id']) ? (string) $data['sale_id'] : null);

            try {
                $status = match ($type) {
                    'shift' => $this->shift($register, $data),
                    'sale' => $this->sale($register, $data),
                    'return' => $this->return($register, $data),
                    'void' => $this->void($register, $data),
                    default => throw new SyncProblem('Unknown record type.'),
                };
                $results[] = ['type' => $type, 'id' => $id, 'status' => $status];
            } catch (RetryLater $e) {
                $results[] = ['type' => $type, 'id' => $id, 'status' => 'retry', 'message' => $e->getMessage()];
            } catch (ValidationException $e) {
                $results[] = $this->error($register, $type, $id, $data, collect($e->errors())->flatten()->implode(' '));
            } catch (SyncProblem $e) {
                $results[] = $this->error($register, $type, $id, $data, $e->getMessage());
            } catch (Throwable $e) {
                report($e);
                $results[] = $this->error($register, $type, $id, $data, 'Could not be stored: '.class_basename($e));
            }
        }

        return $results;
    }

    /** @param array<string, mixed> $data */
    private function shift(Register $register, array $data): string
    {
        $v = Validator::validate($data, [
            'id' => ['required', 'uuid'],
            'opened_by' => ['required', 'integer', 'exists:users,id'],
            'opened_at' => ['required', 'date'],
            'opening_float' => ['required', 'integer', 'min:0'],
            'status' => ['required', 'in:open,closed'],
            'closed_by' => ['nullable', 'integer', 'exists:users,id'],
            'closed_at' => ['nullable', 'date'],
            'expected_cash' => ['nullable', 'integer'],
            'counted_cash' => ['nullable', 'integer'],
            'difference' => ['nullable', 'integer'],
        ]);

        $existing = Shift::find($v['id']);
        // A shift is pushed when it opens and again when it closes: the close is the only update allowed.
        if ($existing) {
            if ($existing->status === 'closed' || $v['status'] !== 'closed') {
                return 'duplicate';
            }
            $existing->update([
                'status' => 'closed', 'closed_by' => $v['closed_by'] ?? null, 'closed_at' => $this->time($v['closed_at'] ?? null),
                'expected_cash' => $v['expected_cash'] ?? null, 'counted_cash' => $v['counted_cash'] ?? null, 'difference' => $v['difference'] ?? null,
            ]);

            return 'ok';
        }

        Shift::create([
            'id' => $v['id'], 'store_id' => $register->store_id, 'register_id' => $register->id,
            'opened_by' => $v['opened_by'], 'opened_at' => $this->time($v['opened_at']), 'opening_float' => $v['opening_float'],
            'status' => $v['status'], 'closed_by' => $v['closed_by'] ?? null, 'closed_at' => $this->time($v['closed_at'] ?? null),
            'expected_cash' => $v['expected_cash'] ?? null, 'counted_cash' => $v['counted_cash'] ?? null, 'difference' => $v['difference'] ?? null,
            'synced_at' => now(),
        ]);

        return 'ok';
    }

    /** @param array<string, mixed> $data */
    private function sale(Register $register, array $data): string
    {
        if (isset($data['id']) && Sale::whereKey($data['id'])->exists()) {
            return 'duplicate';
        }

        $v = Validator::validate($data, [
            'id' => ['required', 'uuid'],
            'invoice_no' => ['required', 'string', 'max:40'],
            'shift_id' => ['nullable', 'uuid'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_gstin' => ['nullable', 'string', 'size:15'],
            'cashier_id' => ['required', 'integer', 'exists:users,id'],
            'sold_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
            ...array_fill_keys(['subtotal', 'discount_total', 'taxable_total', 'cgst_total', 'sgst_total', 'igst_total', 'cess_total', 'round_off', 'total', 'paid_total', 'change_given'], ['required', 'integer']),
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.id' => ['required', 'uuid', 'distinct'],
            'lines.*.line_no' => ['required', 'integer', 'min:1'],
            'lines.*.variant_id' => ['required', 'integer', 'exists:catalog_variants,id'],
            'lines.*.name' => ['required', 'string', 'max:255'],
            'lines.*.sku' => ['required', 'string', 'max:64'],
            'lines.*.hsn_code' => ['nullable', 'string', 'max:8'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            ...array_fill_keys(array_map(fn ($c) => "lines.*.{$c}", ['unit_price', 'list_price', 'discount', 'tax_rate_bp', 'cess_bp', 'taxable_value', 'cgst', 'sgst', 'igst', 'cess', 'line_total']), ['required', 'integer']),
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.id' => ['required', 'uuid', 'distinct'],
            'payments.*.method' => ['required', 'in:'.implode(',', Payment::METHODS)],
            'payments.*.amount' => ['required', 'integer'],
            'payments.*.reference' => ['nullable', 'string', 'max:80'],
            'payments.*.received_at' => ['nullable', 'date'],
        ]);

        $this->checkInvoiceNumber($register, $v['invoice_no'], 'sale');
        $mismatches = $this->gstMismatches($register, $v);

        DB::transaction(function () use ($register, $v) {
            $soldAt = $this->time($v['sold_at']);
            $sale = Sale::create([
                'id' => $v['id'], 'store_id' => $register->store_id, 'register_id' => $register->id, 'shift_id' => $v['shift_id'] ?? null,
                'invoice_no' => $v['invoice_no'], 'customer_id' => $v['customer_id'] ?? null, 'customer_gstin' => $v['customer_gstin'] ?? null,
                'cashier_id' => $v['cashier_id'], 'status' => 'completed', 'note' => $v['note'] ?? null, 'sold_at' => $soldAt, 'synced_at' => now(),
            ] + collect($v)->only(['subtotal', 'discount_total', 'taxable_total', 'cgst_total', 'sgst_total', 'igst_total', 'cess_total', 'round_off', 'total', 'paid_total', 'change_given'])->all());

            $tracked = Variant::with('product')->withTrashed()->whereKey(collect($v['lines'])->pluck('variant_id'))->get()->keyBy('id');
            foreach ($v['lines'] as $line) {
                $sale->lines()->create(collect($line)->only(['id', 'line_no', 'variant_id', 'name', 'sku', 'hsn_code', 'quantity', 'unit_price', 'list_price', 'discount', 'tax_rate_bp', 'cess_bp', 'taxable_value', 'cgst', 'sgst', 'igst', 'cess', 'line_total'])->all());
                if ($tracked[$line['variant_id']]?->product?->track_stock ?? true) {
                    $this->stock->move($register->store_id, (int) $line['variant_id'], '-'.$line['quantity'], 'sale', [
                        'source_type' => 'pos_sale', 'source_id' => $sale->id, 'user_id' => $v['cashier_id'], 'register_id' => $register->id, 'occurred_at' => $soldAt,
                    ]);
                }
            }
            foreach ($v['payments'] as $p) {
                $sale->payments()->create([
                    'id' => $p['id'], 'method' => $p['method'], 'amount' => $p['amount'], 'reference' => $p['reference'] ?? null,
                    'received_at' => $this->time($p['received_at'] ?? null) ?? $soldAt,
                ]);
            }
            $this->raiseSeries($register, 'sale', $v['invoice_no'], $soldAt);
        });

        foreach ($mismatches as $message) {
            $this->flag($register, 'sale', $v['id'], $data, $message);
        }

        return 'ok';
    }

    /** @param array<string, mixed> $data */
    private function return(Register $register, array $data): string
    {
        if (isset($data['id']) && SaleReturn::whereKey($data['id'])->exists()) {
            return 'duplicate';
        }

        $v = Validator::validate($data, [
            'id' => ['required', 'uuid'],
            'original_sale_id' => ['required', 'uuid'],
            'credit_note_no' => ['required', 'string', 'max:40'],
            'shift_id' => ['nullable', 'uuid'],
            'cashier_id' => ['required', 'integer', 'exists:users,id'],
            'reason' => ['required', 'string', 'max:120'],
            'refund_method' => ['required', 'in:cash,card,upi,store_credit'],
            'returned_at' => ['required', 'date'],
            ...array_fill_keys(['taxable_total', 'cgst_total', 'sgst_total', 'igst_total', 'cess_total', 'total'], ['required', 'integer']),
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.id' => ['required', 'uuid', 'distinct'],
            'lines.*.sale_line_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.restock' => ['required', 'boolean'],
            ...array_fill_keys(array_map(fn ($c) => "lines.*.{$c}", ['taxable_value', 'cgst', 'sgst', 'igst', 'cess', 'amount']), ['required', 'integer']),
        ]);

        $sale = Sale::find($v['original_sale_id']);
        if (! $sale) {
            throw new RetryLater('The original sale has not reached the server yet.');
        }
        $this->checkInvoiceNumber($register, $v['credit_note_no'], 'credit_note');

        DB::transaction(function () use ($register, $v, $sale) {
            $at = $this->time($v['returned_at']);
            $lines = SaleLine::where('sale_id', $sale->id)->lockForUpdate()->get()->keyBy('id');

            foreach ($v['lines'] as $line) {
                $saleLine = $lines[$line['sale_line_id']] ?? throw new SyncProblem('A returned line is not part of the original sale.');
                $left = (float) $saleLine->quantity - (float) $saleLine->returned_qty;
                if ((float) $line['quantity'] > $left + 0.0005) {
                    throw new SyncProblem("Returning {$line['quantity']} of {$saleLine->name}, but only {$left} is left to return.");
                }
            }

            $return = SaleReturn::create([
                'id' => $v['id'], 'original_sale_id' => $sale->id, 'credit_note_no' => $v['credit_note_no'], 'store_id' => $register->store_id,
                'register_id' => $register->id, 'shift_id' => $v['shift_id'] ?? null, 'cashier_id' => $v['cashier_id'], 'reason' => $v['reason'],
                'refund_method' => $v['refund_method'], 'returned_at' => $at, 'synced_at' => now(),
            ] + collect($v)->only(['taxable_total', 'cgst_total', 'sgst_total', 'igst_total', 'cess_total', 'total'])->all());

            foreach ($v['lines'] as $line) {
                $saleLine = $lines[$line['sale_line_id']];
                $return->lines()->create(collect($line)->only(['id', 'sale_line_id', 'quantity', 'taxable_value', 'cgst', 'sgst', 'igst', 'cess', 'amount', 'restock'])->all());
                $saleLine->update(['returned_qty' => (float) $saleLine->returned_qty + (float) $line['quantity']]);
                if ($line['restock']) {
                    $this->stock->move($register->store_id, $saleLine->variant_id, (string) $line['quantity'], 'return', [
                        'source_type' => 'pos_return', 'source_id' => $return->id, 'user_id' => $v['cashier_id'], 'register_id' => $register->id, 'occurred_at' => $at,
                    ]);
                }
            }

            $fresh = SaleLine::where('sale_id', $sale->id)->get();
            $all = $fresh->every(fn ($l) => (float) $l->returned_qty >= (float) $l->quantity - 0.0005);
            $sale->update(['status' => $all ? 'returned' : 'partly_returned']);
            $this->raiseSeries($register, 'credit_note', $v['credit_note_no'], $at);
        });

        return 'ok';
    }

    /**
     * Cancel a sale (wrong bill, customer walked away). Needs pos.void at the till; the stock comes back.
     *
     * @param  array<string, mixed>  $data
     */
    private function void(Register $register, array $data): string
    {
        $v = Validator::validate($data, [
            'sale_id' => ['required', 'uuid'],
            'voided_by' => ['required', 'integer', 'exists:users,id'],
            'voided_at' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $sale = Sale::find($v['sale_id']);
        if (! $sale) {
            throw new RetryLater('The sale has not reached the server yet.');
        }
        if ($sale->status === 'voided') {
            return 'duplicate';
        }
        if ($sale->status !== 'completed') {
            throw new SyncProblem('A sale with returns cannot be voided.');
        }

        DB::transaction(function () use ($register, $v, $sale) {
            $at = $this->time($v['voided_at']);
            $sale->update(['status' => 'voided', 'voided_at' => $at, 'voided_by' => $v['voided_by'], 'void_reason' => $v['reason']]);
            foreach (DB::table('stock_movements')->where(['source_type' => 'pos_sale', 'source_id' => $sale->id])->get() as $m) {
                $this->stock->move((int) $m->store_id, (int) $m->variant_id, (string) (-1 * (float) $m->qty_change), 'void', [
                    'source_type' => 'pos_sale', 'source_id' => $sale->id, 'user_id' => $v['voided_by'], 'register_id' => $register->id, 'occurred_at' => $at, 'note' => $v['reason'],
                ]);
            }
        });

        return 'ok';
    }

    /**
     * The invoice number must belong to this till's series (a till never uses another till's numbers).
     */
    private function checkInvoiceNumber(Register $register, string $number, string $kind): void
    {
        $prefix = ($kind === 'credit_note' ? 'CN-' : '').$register->store->code.'-'.$register->code.'-';
        if (! str_starts_with($number, $prefix)) {
            throw new SyncProblem("Invoice number {$number} does not belong to till {$register->code}.");
        }
        $column = $kind === 'credit_note' ? 'credit_note_no' : 'invoice_no';
        $table = $kind === 'credit_note' ? 'pos_returns' : 'pos_sales';
        if (DB::table($table)->where(['register_id' => $register->id, $column => $number])->exists()) {
            throw new SyncProblem("Number {$number} is already used by another record from this till.");
        }
    }

    private function raiseSeries(Register $register, string $kind, string $number, ?Carbon $at): void
    {
        $series = $register->seriesFor($kind, $at);
        $n = InvoiceSeries::numberFrom($number);
        if ($n > $series->last_number) {
            $series->update(['last_number' => $n]);
        }
    }

    /**
     * Check each line's GST with the server's rules. A difference over 1 paisa is reported, not fixed.
     *
     * @param  array<string, mixed>  $v
     * @return list<string>
     */
    private function gstMismatches(Register $register, array $v): array
    {
        $inter = Gst::interState($register->store->state_code, $v['customer_gstin'] ?? null);
        $variants = Variant::withTrashed()->whereKey(collect($v['lines'])->pluck('variant_id'))->get()->keyBy('id');
        $out = [];
        foreach ($v['lines'] as $line) {
            $amount = (int) round((float) $line['quantity'] * (int) $line['unit_price']) - (int) $line['discount'];
            $inclusive = (bool) ($variants[$line['variant_id']]->prices_include_tax ?? true);
            $expected = Gst::line($amount, (int) $line['tax_rate_bp'], (int) $line['cess_bp'], $inclusive, $inter);
            foreach (['taxable_value', 'cgst', 'sgst', 'igst', 'cess', 'line_total'] as $k) {
                if (abs($expected[$k] - (int) $line[$k]) > 1) {
                    $out[] = "GST check on line {$line['line_no']} ({$line['name']}): {$k} is {$line[$k]}, expected {$expected[$k]}. The sale was kept as charged.";
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, id: ?string, status: string, message: string}
     */
    private function error(Register $register, string $type, ?string $id, array $data, string $message): array
    {
        $this->flag($register, $type, $id, $data, $message);

        return ['type' => $type, 'id' => $id, 'status' => 'error', 'message' => $message];
    }

    /** @param array<string, mixed> $data */
    private function flag(Register $register, string $type, ?string $id, array $data, string $message): void
    {
        SyncError::create([
            'batch_id' => $this->batchId, 'register_id' => $register->id, 'record_type' => substr($type, 0, 20) ?: 'unknown',
            'record_id' => $id, 'error' => mb_substr($message, 0, 255), 'payload' => $data,
        ]);
    }

    private function time(mixed $value): ?Carbon
    {
        return $value ? Carbon::parse((string) $value)->utc() : null;
    }
}
