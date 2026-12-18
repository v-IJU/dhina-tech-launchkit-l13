@extends('layouts.admin')

@section('content')
    <x-admin.page-header :title="$store->name" :breadcrumbs="['Stores and tills' => route('admin.stores.index'), $store->code]">
        <a href="{{ route('admin.stores.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>
            {{ __('Back') }}</a>
    </x-admin.page-header>

    @if ($activation = session('activation'))
        <div class="alert alert-success d-flex align-items-center gap-3" role="status">
            <i class="bi bi-key fs-3"></i>
            <div>
                <div>{{ __('Activation code for till :till (valid until :time):', ['till' => $activation['register'], 'time' => $activation['expires']]) }}</div>
                <div class="fs-3 fw-bold font-monospace">{{ $activation['code'] }}</div>
                <div class="small">{{ __('Open :url on the shop device and type this code.', ['url' => url('pos')]) }}</div>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.stores.update', $store) }}">
        @csrf @method('PUT')
        @include('stores::admin._form')
    </form>

    <div class="row g-4 mt-1">
        <div class="col-lg-7">
            <x-admin.card title="Tills">
                <div class="table-responsive">
                    <table class="table align-middle mb-3">
                        <thead>
                            <tr>
                                <th>{{ __('Till') }}</th>
                                <th>{{ __('Device') }}</th>
                                <th>{{ __('Last sync') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th class="text-end">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($store->registers as $register)
                                <tr>
                                    <td><span class="fw-semibold">{{ $register->code }}</span> · {{ $register->name }}</td>
                                    <td class="small text-secondary">{{ $register->activated_at ? \Illuminate\Support\Str::limit((string) $register->device_label, 40) : __('Not linked yet') }}</td>
                                    <td class="small text-nowrap">
                                        @if ($register->last_synced_at)
                                            <span @class(['text-danger' => $register->last_synced_at->lt(now()->subHours($store->max_offline_hours))])>{{ $register->last_synced_at->diffForHumans() }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td><x-admin.status-badge :status="$register->isActive()" /></td>
                                    <td class="text-end text-nowrap">
                                        @if ($register->isActive())
                                            <form method="POST" action="{{ route('admin.stores.registers.code', $register) }}" class="d-inline">@csrf
                                                <button class="btn btn-sm btn-outline-primary"
                                                    data-confirm="{{ __('Any device using this till now will be signed out. Continue?') }}">{{ __('Activation code') }}</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('admin.stores.registers.toggle', $register) }}" class="d-inline">@csrf @method('PATCH')
                                            <button class="btn btn-sm btn-outline-secondary">{{ $register->isActive() ? __('Disable') : __('Enable') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <form method="POST" action="{{ route('admin.stores.registers.store', $store) }}" class="row g-2 align-items-end">
                    @csrf
                    <x-admin.form.input class="col-sm-3" name="code" label="New till code" :value="'T' . ($store->registers->count() + 1)" required />
                    <x-admin.form.input class="col-sm-6" name="name" label="Name" :value="__('Counter') . ' ' . ($store->registers->count() + 1)" required />
                    <div class="col-sm-3 d-grid"><button class="btn btn-outline-primary">{{ __('Add till') }}</button></div>
                </form>
            </x-admin.card>
        </div>
        <div class="col-lg-5">
            <x-admin.card title="Staff who sell here">
                <form method="POST" action="{{ route('admin.stores.staff', $store) }}">
                    @csrf
                    <div class="d-flex flex-column gap-1 mb-3" style="max-height: 16rem; overflow:auto">
                        @foreach ($staffOptions as $person)
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="users[]" value="{{ $person->id }}"
                                    @checked($store->users->contains($person))>
                                <span class="form-check-label">{{ $person->name }} <span class="small text-secondary">{{ $person->email }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    <button class="btn btn-outline-primary">{{ __('Save staff') }}</button>
                </form>
                <hr>
                <p class="small text-secondary">{{ __('Staff sign in at the till with a 4–6 digit PIN. They also need the "Point of sale: sell" permission in their role.') }}</p>
                @foreach ($store->users as $person)
                    <form method="POST" action="{{ route('admin.stores.staff.pin', [$store, $person]) }}" class="row g-2 align-items-end mb-2">
                        @csrf
                        <div class="col-12 small fw-semibold">{{ $person->name }}
                            @if ($person->pos_pin_hash)
                                <span class="badge text-bg-success ms-1">{{ __('PIN set') }}</span>
                            @else
                                <span class="badge text-bg-warning ms-1">{{ __('No PIN') }}</span>
                            @endif
                        </div>
                        <div class="col-5"><input class="form-control form-control-sm" type="password" inputmode="numeric" name="pin"
                                autocomplete="new-password" placeholder="{{ __('New PIN') }}" aria-label="{{ __('New PIN') }}"></div>
                        <div class="col-4"><input class="form-control form-control-sm" type="password" inputmode="numeric" name="pin_confirmation"
                                autocomplete="new-password" placeholder="{{ __('Again') }}" aria-label="{{ __('Repeat PIN') }}"></div>
                        <div class="col-3 d-grid"><button class="btn btn-sm btn-outline-secondary">{{ __('Set PIN') }}</button></div>
                    </form>
                @endforeach
            </x-admin.card>
        </div>
    </div>
@endsection
