@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Stock levels" :breadcrumbs="['Point of sale', 'Stock']">
        @can('inventory.adjust')
            <a href="{{ route('admin.inventory.adjust') }}" class="btn btn-primary"><i class="bi bi-plus-slash-minus me-1"></i>
                {{ __('Adjust stock') }}</a>
        @endcan
    </x-admin.page-header>

    @if ($belowZero > 0 && request('level') !== 'negative')
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2">
            <i class="bi bi-exclamation-triangle"></i>
            <span>{{ trans_choice('{1} 1 item is below zero: it sold more than the system showed. Count the shelf and correct it.|[2,*] :count items are below zero: they sold more than the system showed. Count the shelves and correct them.', $belowZero, ['count' => $belowZero]) }}</span>
            <a href="{{ route('admin.inventory.index', ['level' => 'negative']) }}" class="btn btn-sm btn-warning ms-auto">{{ __('Show recount list') }}</a>
        </div>
    @endif

    <x-admin.datatable :table="$table" search="Product name or SKU…">
        @include('inventory::admin._table')
    </x-admin.datatable>
@endsection
