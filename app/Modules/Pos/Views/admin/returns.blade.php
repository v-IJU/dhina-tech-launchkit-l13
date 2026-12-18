@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Returns" :breadcrumbs="['Point of sale', 'Returns']" />
    <x-admin.datatable :table="$table" search="Credit note number…">
        @include('pos::admin._returns')
    </x-admin.datatable>
@endsection
