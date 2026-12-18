@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Products" :breadcrumbs="['Point of sale', 'Catalog', 'Products']">
        @can('catalog.create')
            <a href="{{ route('admin.catalog.products.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>
                {{ __('Add product') }}</a>
        @endcan
    </x-admin.page-header>

    <x-admin.datatable :table="$table" search="Name, SKU or barcode…">
        @include('catalog::admin.products._table')
    </x-admin.datatable>
@endsection
