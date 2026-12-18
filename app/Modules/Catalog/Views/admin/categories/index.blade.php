@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Categories" :breadcrumbs="['Point of sale', 'Catalog', 'Categories']">
        @can('catalog.create')
            <a href="{{ route('admin.catalog.categories.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>
                {{ __('Add category') }}</a>
        @endcan
    </x-admin.page-header>

    <x-admin.datatable :table="$table" search="Search categories…">
        @include('catalog::admin.categories._table')
    </x-admin.datatable>
@endsection
