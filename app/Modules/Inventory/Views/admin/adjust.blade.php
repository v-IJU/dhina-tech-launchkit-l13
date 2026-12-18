@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Adjust stock" :breadcrumbs="['Stock' => route('admin.inventory.index'), 'Adjust']" />

    <form method="POST" action="{{ route('admin.inventory.adjust.store') }}">
        @csrf
        <x-admin.card>
            <p class="small text-secondary">{{ __('Every change is kept in the stock history with your name. Sales and returns from the tills change stock by themselves.') }}</p>
            <div class="row g-3">
                <x-admin.form.select class="col-md-4" name="store_id" label="Store" :options="$stores" required />
                <x-admin.form.input class="col-md-8" name="code" label="SKU or barcode" required hint="Scan the barcode or type the SKU." />
                <x-admin.form.select class="col-md-4" name="mode" label="What happened" required
                    :options="['add' => 'Stock came in', 'remove' => 'Stock went out', 'count' => 'I counted it']" />
                <x-admin.form.input class="col-md-4" name="quantity" label="Quantity" required />
                <x-admin.form.select class="col-md-4" name="reason" label="Reason" required
                    :options="['opening' => 'Opening stock', 'purchase' => 'Purchase', 'adjustment' => 'Stock count / correction', 'damage' => 'Damaged or lost']" />
                <x-admin.form.input class="col-12" name="note" label="Note" hint="Required except for opening stock." />
            </div>
            <div class="mt-4"><button class="btn btn-primary">{{ __('Save') }}</button></div>
        </x-admin.card>
    </form>
@endsection
