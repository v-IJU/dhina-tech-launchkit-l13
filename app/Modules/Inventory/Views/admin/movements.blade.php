@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Stock history" :breadcrumbs="['Point of sale', 'Stock', 'History']" />

    <x-admin.datatable :table="$table" search="SKU or sale ID…">
        @include('inventory::admin._movements')
    </x-admin.datatable>
@endsection
