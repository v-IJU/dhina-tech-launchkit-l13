@extends('layouts.admin')

@section('content')
    <x-admin.page-header :title="$category->exists ? 'Edit category' : 'Add category'"
        :breadcrumbs="['Categories' => route('admin.catalog.categories.index'), $category->exists ? 'Edit' : 'Add']" />

    <form method="POST" action="{{ $category->exists ? route('admin.catalog.categories.update', $category) : route('admin.catalog.categories.store') }}">
        @csrf
        @if ($category->exists) @method('PUT') @endif
        <x-admin.card>
            <div class="row g-3">
                <x-admin.form.input class="col-md-6" name="name" label="Name" :value="$category->name" required />
                <x-admin.form.select class="col-md-6" name="parent_id" label="Parent" :options="$parents" :value="$category->parent_id" />
                <x-admin.form.input class="col-md-3" type="number" name="sort_order" label="Order on the till" :value="$category->sort_order" />
                <x-admin.form.input class="col-md-3" type="color" name="color" label="Button colour" :value="$category->color ?: '#6c757d'" />
                <div class="col-md-6 d-flex align-items-end"><x-admin.form.checkbox name="is_active" label="Active" :checked="$category->is_active" /></div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-primary">{{ __('Save') }}</button>
                <a href="{{ route('admin.catalog.categories.index') }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
            </div>
        </x-admin.card>
    </form>
@endsection
