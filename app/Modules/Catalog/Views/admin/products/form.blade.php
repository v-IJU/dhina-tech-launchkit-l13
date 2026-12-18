@extends('layouts.admin')

@php($rupees = fn ($p) => \App\Modules\Catalog\Support\Money::toRupees($p))
@section('content')
    <x-admin.page-header :title="$product->exists ? $product->name : 'Add product'"
        :breadcrumbs="['Products' => route('admin.catalog.products.index'), $product->exists ? 'Edit' : 'Add']">
        <a href="{{ route('admin.catalog.products.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>
            {{ __('Back') }}</a>
    </x-admin.page-header>

    <form method="POST" action="{{ $product->exists ? route('admin.catalog.products.update', $product) : route('admin.catalog.products.store') }}">
        @csrf
        @if ($product->exists) @method('PUT') @endif
        <div class="row g-4">
            <div class="col-lg-8">
                <x-admin.card title="Product">
                    <div class="row g-3">
                        <x-admin.form.input class="col-md-8" name="name" label="Name" :value="$product->name" required />
                        <x-admin.form.select class="col-md-4" name="category_id" label="Category" :options="$categories" :value="$product->category_id" />
                        <x-admin.form.select class="col-md-4" name="tax_rate_id" label="GST rate" :options="$taxRates" :value="$product->tax_rate_id" required />
                        <x-admin.form.input class="col-md-4" name="hsn_code" label="HSN code" :value="$product->hsn_code" hint="Printed on the GST invoice." />
                        <x-admin.form.select class="col-md-4" name="unit" label="Unit" :options="$units" :value="$product->unit" required />
                    </div>
                </x-admin.card>

                <x-admin.card title="Variants" class="mt-4">
                    <p class="small text-secondary">{{ __('A variant is what is scanned, priced and stocked (for example size or colour). A product with no options has one variant with an empty option name. Prices include GST.') }}</p>
                    @error('variants')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
                    <div class="table-responsive">
                        <table class="table align-middle" id="variants">
                            <thead>
                                <tr>
                                    <th>{{ __('SKU') }}</th>
                                    <th>{{ __('Option') }}</th>
                                    <th>{{ __('Price (₹)') }}</th>
                                    <th>{{ __('MRP (₹)') }}</th>
                                    <th>{{ __('Cost (₹)') }}</th>
                                    <th>{{ __('Barcodes') }}</th>
                                    <th>{{ __('Active') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach (old('variants', $product->variants->map(fn ($v) => [
                                    'id' => $v->id, 'sku' => $v->sku, 'name' => $v->name, 'price' => $rupees($v->price), 'mrp' => $rupees($v->mrp),
                                    'cost' => $rupees($v->cost), 'barcodes' => $v->exists ? $v->barcodes->pluck('barcode')->implode(', ') : '', 'is_active' => $v->exists ? $v->is_active : true,
                                ])->all()) as $i => $v)
                                    <tr>
                                        <td><input type="hidden" name="variants[{{ $i }}][id]" value="{{ $v['id'] ?? '' }}">
                                            <input class="form-control form-control-sm @error("variants.$i.sku") is-invalid @enderror" name="variants[{{ $i }}][sku]" value="{{ $v['sku'] ?? '' }}" required aria-label="{{ __('SKU') }}">
                                            @error("variants.$i.sku")<div class="invalid-feedback">{{ $message }}</div>@enderror</td>
                                        <td><input class="form-control form-control-sm" name="variants[{{ $i }}][name]" value="{{ $v['name'] ?? '' }}" placeholder="{{ __('e.g. Blue / M') }}" aria-label="{{ __('Option') }}"></td>
                                        <td><input class="form-control form-control-sm @error("variants.$i.price") is-invalid @enderror" inputmode="decimal" name="variants[{{ $i }}][price]" value="{{ $v['price'] ?? '' }}" required aria-label="{{ __('Price') }}">
                                            @error("variants.$i.price")<div class="invalid-feedback">{{ $message }}</div>@enderror</td>
                                        <td><input class="form-control form-control-sm" inputmode="decimal" name="variants[{{ $i }}][mrp]" value="{{ $v['mrp'] ?? '' }}" aria-label="{{ __('MRP') }}"></td>
                                        <td><input class="form-control form-control-sm" inputmode="decimal" name="variants[{{ $i }}][cost]" value="{{ $v['cost'] ?? '' }}" aria-label="{{ __('Cost') }}"></td>
                                        <td><input class="form-control form-control-sm @error("variants.$i.barcodes") is-invalid @enderror" name="variants[{{ $i }}][barcodes]" value="{{ $v['barcodes'] ?? '' }}" placeholder="{{ __('comma-separated') }}" aria-label="{{ __('Barcodes') }}">
                                            @error("variants.$i.barcodes")<div class="invalid-feedback">{{ $message }}</div>@enderror</td>
                                        <td class="text-center"><input type="checkbox" class="form-check-input" name="variants[{{ $i }}][is_active]" value="1" @checked($v['is_active'] ?? false) aria-label="{{ __('Active') }}"></td>
                                        <td><label class="small text-danger text-nowrap"><input type="checkbox" class="form-check-input" name="variants[{{ $i }}][remove]" value="1"> {{ __('Remove') }}</label></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="add-variant"><i class="bi bi-plus-lg me-1"></i>{{ __('Add variant') }}</button>
                </x-admin.card>
            </div>
            <div class="col-lg-4">
                <x-admin.card title="At the till">
                    <div class="d-flex flex-column gap-3">
                        <x-admin.form.checkbox name="track_stock" label="Track stock" :checked="$product->track_stock" hint="Turn off for services and gift wrap." />
                        <x-admin.form.checkbox name="sold_by_weight" label="Sold by weight or length (decimal quantity)" :checked="$product->sold_by_weight" />
                        <x-admin.form.checkbox name="is_active" label="On sale" :checked="$product->is_active" />
                        <button class="btn btn-primary">{{ $product->exists ? __('Save changes') : __('Create product') }}</button>
                    </div>
                </x-admin.card>
            </div>
        </div>
    </form>

    @push('scripts')
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
        document.getElementById('add-variant').addEventListener('click', () => {
            const body = document.querySelector('#variants tbody');
            const row = body.rows[body.rows.length - 1].cloneNode(true);
            const i = body.rows.length;
            row.querySelectorAll('input').forEach((input) => {
                input.name = input.name.replace(/variants\[\d+\]/, `variants[${i}]`);
                input.classList.remove('is-invalid');
                if (input.type === 'checkbox') input.checked = input.name.endsWith('[is_active]');
                else input.value = '';
            });
            row.querySelectorAll('.invalid-feedback').forEach((el) => el.remove());
            body.appendChild(row);
            row.querySelector('input[name$="[sku]"]').focus();
        });
    </script>
    @endpush
@endsection
