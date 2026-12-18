@extends('layouts.admin')

@section('content')
    <x-admin.page-header :title="$rate->exists ? 'Edit GST rate' : 'Add GST rate'"
        :breadcrumbs="['GST rates' => route('admin.catalog.tax-rates.index'), $rate->exists ? 'Edit' : 'Add']" />

    <form method="POST" action="{{ $rate->exists ? route('admin.catalog.tax-rates.update', $rate) : route('admin.catalog.tax-rates.store') }}">
        @csrf
        @if ($rate->exists) @method('PUT') @endif
        <x-admin.card>
            <div class="row g-3">
                <x-admin.form.input class="col-md-6" name="name" label="Name" :value="$rate->name" required hint="e.g. GST 18%" />
                <x-admin.form.input class="col-md-3" name="rate" label="Rate (%)" :value="$rate->exists ? $rate->rate_bp / 100 : null" required />
                <x-admin.form.input class="col-md-3" name="cess" label="Cess (%)" :value="$rate->exists ? $rate->cess_bp / 100 : 0" />
                <div class="col-12"><x-admin.form.checkbox name="is_active" label="Active" :checked="$rate->exists ? $rate->is_active : true" /></div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-primary">{{ __('Save') }}</button>
                <a href="{{ route('admin.catalog.tax-rates.index') }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
            </div>
        </x-admin.card>
    </form>
@endsection
