@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Sales" :breadcrumbs="['Point of sale', 'Sales']" />

    <x-admin.datatable :table="$table" search="Invoice number…">
        @include('pos::admin.sales._table')
    </x-admin.datatable>
@endsection
