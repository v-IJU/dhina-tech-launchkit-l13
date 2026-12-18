@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Price check" :breadcrumbs="['Point of sale', 'Price check']" />
    <p class="text-secondary small">{{ __('Bill lines not charged at the catalog price of that moment. "Old price": the till still had the earlier price, usually because it was offline when the price changed. "Changed at till": staff changed the price on the bill. Completed bills are never changed; this list is for checking.') }}</p>
    <x-admin.datatable :table="$table" search="Invoice number or SKU…">
        @include('pos::admin._price-check')
    </x-admin.datatable>
@endsection
