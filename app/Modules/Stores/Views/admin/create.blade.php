@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Add store" :breadcrumbs="['Stores and tills' => route('admin.stores.index'), 'Add']" />

    <form method="POST" action="{{ route('admin.stores.store') }}">
        @csrf
        @include('stores::admin._form')
    </form>
@endsection
