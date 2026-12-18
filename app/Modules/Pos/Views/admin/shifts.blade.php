@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Shifts" :breadcrumbs="['Point of sale', 'Shifts']" />
    <x-admin.datatable :table="$table">
        @include('pos::admin._shifts')
    </x-admin.datatable>
@endsection
