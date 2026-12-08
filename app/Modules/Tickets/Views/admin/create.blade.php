@extends('layouts.admin')

@section('content')
    <x-admin.page-header title="New ticket" :breadcrumbs="['Main', 'Tickets', 'New']" />

    <form method="POST" action="{{ route('admin.tickets.store') }}" class="card">
        @csrf
        <div class="card-body row g-3">
            <div class="col-md-4"><x-admin.form.input name="requester_name" label="Customer name" /></div>
            <div class="col-md-4"><x-admin.form.input name="requester_email" type="email" label="Customer email" required />
            </div>
            <div class="col-md-4"><x-admin.form.input name="requester_phone" label="Phone" /></div>
            <div class="col-md-8"><x-admin.form.input name="subject" label="Subject" required maxlength="250" /></div>
            <div class="col-md-4"><x-admin.form.select name="priority" label="Priority" :options="\App\Modules\Tickets\Models\Ticket::PRIORITIES" value="normal" />
            </div>
            <div class="col-12"><x-admin.form.editor name="body" label="Message" required
                    hint="Logged as an internal note, or emailed to the customer if you tick the box below." /></div>
            <div class="col-md-6">
                <x-admin.form.select name="integration_id" label="Send from mailbox" :options="$mailboxes->mapWithKeys(fn($m) => [$m->id => $m->name . ' (' . $m->account . ')'])->all()"
                    placeholder="Site's normal email" :value="$mailboxes->first()?->id" />
            </div>
            <div class="col-md-6 d-flex align-items-end"><x-admin.form.checkbox name="send_email"
                    label="Email this message to the customer" :checked="true" /></div>
        </div>
        <div class="card-footer text-end"><button class="btn btn-primary">{{ __('Create ticket') }}</button></div>
    </form>
@endsection
