@extends('layouts.admin')

@php($money = fn ($p) => \App\Modules\Catalog\Support\Money::format($p))
@php($tz = $sale->store?->timezone ?? config('app.timezone'))
@section('content')
    <x-admin.page-header :title="__('Invoice') . ' ' . $sale->invoice_no" :breadcrumbs="['Sales' => route('admin.pos.sales.index'), $sale->invoice_no]">
        <a href="{{ route('admin.pos.sales.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>{{ __('Back') }}</a>
    </x-admin.page-header>

    <div class="row g-4">
        <div class="col-lg-8">
            <x-admin.card title="Items">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>{{ __('Item') }}</th>
                                <th class="text-end">{{ __('Qty') }}</th>
                                <th class="text-end">{{ __('Price') }}</th>
                                <th class="text-end">{{ __('Discount') }}</th>
                                <th class="text-end">{{ __('GST') }}</th>
                                <th class="text-end">{{ __('Amount') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sale->lines as $line)
                                <tr>
                                    <td>{{ $line->name }}<div class="small text-secondary">{{ $line->sku }} · {{ __('HSN') }} {{ $line->hsn_code ?: '—' }}
                                        @if ($line->unit_price !== $line->list_price)
                                            · <span class="text-warning">{{ __('price changed from :price', ['price' => $money($line->list_price)]) }}</span>
                                        @endif
                                        @if ((float) $line->returned_qty > 0)
                                            · <span class="text-danger">{{ __(':qty returned', ['qty' => (float) $line->returned_qty + 0]) }}</span>
                                        @endif
                                    </div></td>
                                    <td class="text-end">{{ (float) $line->quantity + 0 }}</td>
                                    <td class="text-end">{{ $money($line->unit_price) }}</td>
                                    <td class="text-end">{{ $line->discount ? $money($line->discount) : '—' }}</td>
                                    <td class="text-end small">{{ $line->tax_rate_bp / 100 }}%<div class="text-secondary">{{ $money($line->cgst + $line->sgst + $line->igst + $line->cess) }}</div></td>
                                    <td class="text-end fw-semibold">{{ $money($line->line_total) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <dl class="row mb-0 small">
                    <dt class="col-8 text-end fw-normal">{{ __('Taxable value') }}</dt><dd class="col-4 text-end">{{ $money($sale->taxable_total) }}</dd>
                    @if ($sale->igst_total)
                        <dt class="col-8 text-end fw-normal">{{ __('IGST') }}</dt><dd class="col-4 text-end">{{ $money($sale->igst_total) }}</dd>
                    @else
                        <dt class="col-8 text-end fw-normal">{{ __('CGST') }}</dt><dd class="col-4 text-end">{{ $money($sale->cgst_total) }}</dd>
                        <dt class="col-8 text-end fw-normal">{{ __('SGST') }}</dt><dd class="col-4 text-end">{{ $money($sale->sgst_total) }}</dd>
                    @endif
                    @if ($sale->discount_total)
                        <dt class="col-8 text-end fw-normal">{{ __('Discount') }}</dt><dd class="col-4 text-end">−{{ $money($sale->discount_total) }}</dd>
                    @endif
                    <dt class="col-8 text-end fw-normal">{{ __('Round off') }}</dt><dd class="col-4 text-end">{{ $money($sale->round_off) }}</dd>
                    <dt class="col-8 text-end fs-6">{{ __('Total') }}</dt><dd class="col-4 text-end fs-6 fw-bold">{{ $money($sale->total) }}</dd>
                </dl>
            </x-admin.card>

            @if ($sale->returns->isNotEmpty())
                <x-admin.card title="Returns" class="mt-4">
                    @foreach ($sale->returns as $return)
                        <div class="d-flex justify-content-between border-bottom py-2">
                            <div><span class="fw-semibold">{{ $return->credit_note_no }}</span> · {{ $return->reason }}
                                <div class="small text-secondary">{{ $return->returned_at?->timezone($tz)->format('d M Y H:i') }} · {{ $return->cashier?->name }} · {{ __(ucfirst(str_replace('_', ' ', $return->refund_method))) }}</div></div>
                            <div class="fw-semibold">−{{ $money($return->total) }}</div>
                        </div>
                    @endforeach
                </x-admin.card>
            @endif
        </div>
        <div class="col-lg-4">
            <x-admin.card title="Sale">
                <dl class="row mb-0 small">
                    <dt class="col-5">{{ __('Status') }}</dt><dd class="col-7">@include('pos::admin.sales._status', ['status' => $sale->status])</dd>
                    <dt class="col-5">{{ __('Sold') }}</dt><dd class="col-7">{{ $sale->sold_at?->timezone($tz)->format('d M Y H:i:s') }}</dd>
                    <dt class="col-5">{{ __('Received') }}</dt><dd class="col-7">{{ $sale->synced_at?->timezone($tz)->format('d M Y H:i:s') }}</dd>
                    <dt class="col-5">{{ __('Store / till') }}</dt><dd class="col-7">{{ $sale->store?->name }} · {{ $sale->register?->code }}</dd>
                    <dt class="col-5">{{ __('Cashier') }}</dt><dd class="col-7">{{ $sale->cashier?->name }}</dd>
                    <dt class="col-5">{{ __('Customer') }}</dt><dd class="col-7">{{ $sale->customer?->name ?? '—' }}{{ $sale->customer_gstin ? ' · ' . $sale->customer_gstin : '' }}</dd>
                    @if ($sale->status === 'voided')
                        <dt class="col-5 text-danger">{{ __('Voided') }}</dt><dd class="col-7">{{ $sale->void_reason }}</dd>
                    @endif
                </dl>
            </x-admin.card>
            <x-admin.card title="Payments" class="mt-4">
                @foreach ($sale->payments as $payment)
                    <div class="d-flex justify-content-between small py-1">
                        <span>{{ __(ucfirst(str_replace('_', ' ', $payment->method))) }}{{ $payment->reference ? ' · ' . $payment->reference : '' }}</span>
                        <span class="fw-semibold">{{ $money($payment->amount) }}</span>
                    </div>
                @endforeach
                @if ($sale->change_given)
                    <div class="d-flex justify-content-between small py-1 text-secondary"><span>{{ __('Change given') }}</span><span>{{ $money($sale->change_given) }}</span></div>
                @endif
            </x-admin.card>
        </div>
    </div>
@endsection
