@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Stores and tills" :breadcrumbs="['Point of sale', 'Stores and tills']">
        @can('stores.create')
            <a href="{{ route('admin.stores.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>
                {{ __('Add store') }}</a>
        @endcan
    </x-admin.page-header>

    <x-admin.datatable :table="$table" search="Search stores…">
        @include('stores::admin._table')
    </x-admin.datatable>
@endsection
