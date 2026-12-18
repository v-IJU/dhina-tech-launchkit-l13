@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="GST rates" :breadcrumbs="['Point of sale', 'Catalog', 'GST rates']">
        @can('catalog.create')
            <a href="{{ route('admin.catalog.tax-rates.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>
                {{ __('Add GST rate') }}</a>
        @endcan
    </x-admin.page-header>

    <x-admin.datatable :table="$table" search="Search rates…">
        @include('catalog::admin.tax-rates._table')
    </x-admin.datatable>
@endsection
