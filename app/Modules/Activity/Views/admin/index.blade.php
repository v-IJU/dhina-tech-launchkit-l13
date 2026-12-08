@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Activity log" :breadcrumbs="['System', 'Activity log']">
        @can('activity.delete')
            <form method="POST" action="{{ route('admin.activity.prune') }}" class="d-flex gap-2"
                data-confirm="{{ __('Delete old log entries?') }}" data-confirm-button="{{ __('Delete') }}">
                @csrf @method('DELETE')
                <select name="days" class="form-select" aria-label="{{ __('Older than') }}">
                    <option value="30">{{ __('Older than 30 days') }}</option>
                    <option value="90" selected>{{ __('Older than 90 days') }}</option>
                    <option value="365">{{ __('Older than 1 year') }}</option>
                </select>
                <button class="btn btn-outline-danger text-nowrap">{{ __('Clean up') }}</button>
            </form>
        @endcan
    </x-admin.page-header>

    <x-admin.datatable :table="$table" search="Search activity…">
        @include('activity::admin._table')
    </x-admin.datatable>
@endsection
