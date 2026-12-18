<div class="row g-4">
    <div class="col-lg-8">
        <x-admin.card title="Store details">
            <div class="row g-3">
                <x-admin.form.input class="col-sm-4" name="code" label="Code" :value="$store->code" required
                    hint="Short, printed in invoice numbers (e.g. DEL1)." />
                <x-admin.form.input class="col-sm-8" name="name" label="Name" :value="$store->name" required />
                <x-admin.form.input class="col-12" name="address" label="Address" :value="$store->address" />
                <x-admin.form.input class="col-sm-4" name="phone" label="Phone" :value="$store->phone" />
                <x-admin.form.input class="col-sm-5" name="gstin" label="GSTIN" :value="$store->gstin" />
                <x-admin.form.input class="col-sm-3" name="state_code" label="GST state code" :value="$store->state_code"
                    hint="2 digits, e.g. 07 for Delhi." />
                <x-admin.form.textarea class="col-sm-6" name="receipt_header" label="Receipt header" :value="$store->receipt_header" />
                <x-admin.form.textarea class="col-sm-6" name="receipt_footer" label="Receipt footer" :value="$store->receipt_footer"
                    hint="Return policy, thank-you line." />
            </div>
        </x-admin.card>
    </div>
    <div class="col-lg-4">
        <x-admin.card title="Till rules">
            <div class="d-flex flex-column gap-3">
                <x-admin.form.input name="timezone" label="Time zone" :value="$store->timezone" required />
                <x-admin.form.input type="number" name="max_offline_hours" label="Lock a till after this many hours offline"
                    :value="$store->max_offline_hours" required />
                <x-admin.form.checkbox name="allow_negative_stock" label="Sell when stock is zero (flag it for the manager)"
                    :checked="$store->allow_negative_stock" />
                <x-admin.form.checkbox name="is_active" label="Active" :checked="$store->is_active" />
                <button class="btn btn-primary">{{ $store->exists ? __('Save changes') : __('Create store') }}</button>
                <a href="{{ route('admin.stores.index') }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
            </div>
        </x-admin.card>
    </div>
</div>
