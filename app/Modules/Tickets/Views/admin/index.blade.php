@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="Tickets" :breadcrumbs="['Main', 'Tickets']">
        @can('integrations.view')
            <a href="{{ route('admin.integrations.index') }}" class="btn btn-outline-secondary"><i class="bi bi-plug me-1"></i>
                {{ __('Mailboxes') }}</a>
        @endcan
        @can('tickets.manage')
            <a href="{{ route('admin.tickets.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>
                {{ __('New ticket') }}</a>
        @endcan
    </x-admin.page-header>

    <div class="card overflow-hidden">
        <div class="row g-0" style="min-height: 640px">
            {{-- List --}}
            <div class="col-lg-5 col-xl-4 border-end d-flex flex-column">
                <div class="p-3 border-bottom d-flex flex-column gap-2">
                    <div data-live-tabs>@include('tickets::admin._tabs')</div>
                    <form method="GET">
                        <input type="hidden" name="tab" value="{{ $tab }}">
                        <x-admin.search placeholder="Search subject, email or number…" />
                    </form>
                </div>
                <div class="flex-fill d-flex flex-column"
                    data-live-list="{{ route('admin.tickets.list', request()->only('tab', 'q', 'page') + ['selected' => $selected?->id]) }}">
                    @include('tickets::admin._list')</div>
            </div>

            {{-- Conversation --}}
            <div class="col-lg-7 col-xl-8 d-flex flex-column">
                @if ($selected)
                    @include('tickets::admin._ticket', ['ticket' => $selected])
                @else
                    <div class="m-auto text-center text-secondary p-5">
                        <i class="bi bi-ticket-detailed fs-1 d-block mb-2 opacity-50"></i>
                        {{ __('Select a ticket to read and reply.') }}
                        @if (\App\Modules\Integrations\Models\Integration::query()->count() === 0)
                            <div class="mt-3 small">{{ __('No mailbox connected yet.') }} @can('integrations.manage')
                                    <a
                                        href="{{ route('admin.integrations.index') }}">{{ __('Connect Gmail, Outlook or IMAP') }}</a>
                                @endcan
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
