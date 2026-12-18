@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Sync problems" :breadcrumbs="['Point of sale', 'Sync problems']" />
    <p class="text-secondary small">{{ __('Records a till sent that could not be stored as they were, or that were stored but need a check. Nothing here is lost: fix the cause, then mark it resolved.') }}</p>
    <x-admin.datatable :table="$table" search="Error text or record ID…">
        @include('pos::admin._sync-errors')
    </x-admin.datatable>
@endsection
