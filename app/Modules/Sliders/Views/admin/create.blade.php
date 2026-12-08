@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Add slider" :breadcrumbs="['Sliders' => route('admin.sliders.index'), 'Add']">
        <a href="{{ route('admin.sliders.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>
            {{ __('Back') }}</a>
    </x-admin.page-header>

    <form method="POST" action="{{ route('admin.sliders.store') }}" enctype="multipart/form-data">
        @csrf
        @include('sliders::admin._form')
    </form>
@endsection
