<?php

declare(strict_types=1);

namespace App\Modules\Stores\Controllers\Admin;

use App\Core\DataTable\DataTable;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Pos\Support\PosPin;
use App\Modules\Stores\Models\Register;
use App\Modules\Stores\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stores, the staff who may sell there (with their till PIN) and the store's tills.
 * A till is linked to a device with a one-time code typed on that device (valid 15 minutes).
 */
class StoreController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:stores.view', only: ['index']),
            new Middleware('permission:stores.create', only: ['create', 'store']),
            new Middleware('permission:stores.edit', only: ['edit', 'update', 'addRegister', 'activationCode', 'toggleRegister', 'saveStaff', 'setPin']),
            new Middleware('permission:stores.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        return DataTable::of(Store::query()->withCount(['registers', 'users']), $request)
            ->search(['code', 'name', 'address', 'gstin'])
            ->sortable(['code', 'name', 'is_active', 'created_at'], default: 'code', direction: 'asc')
            ->status('is_active')
            ->render('stores::admin.index', 'stores::admin._table');
    }

    public function create(): View
    {
        return view('stores::admin.create', ['store' => new Store]);
    }

    public function store(Request $request): RedirectResponse
    {
        $store = Store::create($this->validated($request));
        $store->registers()->create(['code' => 'T1', 'name' => __('Front counter')]);

        return redirect()->route('admin.stores.edit', $store)->with('success', __('Store created with one till (T1). Add the staff who sell here.'));
    }

    public function edit(Store $store): View
    {
        return view('stores::admin.edit', [
            'store' => $store->load(['registers' => fn ($q) => $q->orderBy('code'), 'users']),
            'staffOptions' => User::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function update(Request $request, Store $store): RedirectResponse
    {
        $store->update($this->validated($request, $store));

        return back()->with('success', __('Store saved.'));
    }

    public function destroy(Store $store): RedirectResponse
    {
        if ($store->registers()->where('status', 'active')->exists()) {
            return back()->with('error', __('Disable this store\'s tills first.'));
        }
        $store->update(['is_active' => false]);
        $store->delete();

        return redirect()->route('admin.stores.index')->with('success', __('Store moved to the trash.'));
    }

    public function addRegister(Request $request, Store $store): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_num', 'max:10', Rule::unique('pos_registers', 'code')->where('store_id', $store->id)],
            'name' => ['required', 'string', 'max:60'],
        ]);
        $store->registers()->create(['code' => strtoupper($data['code']), 'name' => $data['name']]);

        return back()->with('success', __('Till added. Create an activation code to link it to a device.'));
    }

    public function activationCode(Register $register): RedirectResponse
    {
        abort_unless($register->isActive(), 422);
        $code = $register->newActivationCode();

        return back()->with('activation', ['register' => $register->code, 'code' => $code, 'expires' => $register->activation_expires_at?->format('H:i')]);
    }

    public function toggleRegister(Register $register): RedirectResponse
    {
        $disable = $register->isActive();
        $register->update(['status' => $disable ? 'disabled' : 'active']);
        if ($disable) {
            $register->tokens()->delete(); // the device is signed out and wipes its data on its next sync
        }

        return back()->with('success', $disable ? __('Till disabled. The device is signed out.') : __('Till enabled. Create an activation code to link a device.'));
    }

    public function saveStaff(Request $request, Store $store): RedirectResponse
    {
        $ids = $request->validate(['users' => ['array'], 'users.*' => ['integer', 'exists:users,id']])['users'] ?? [];
        $store->users()->sync($ids);
        $store->touch(); // tills pick up the new staff list on their next sync

        return back()->with('success', __('Staff saved.'));
    }

    public function setPin(Request $request, Store $store, User $user): RedirectResponse
    {
        $data = $request->validate(['pin' => ['required', 'digits_between:4,6', 'confirmed']]);
        PosPin::set($user, $data['pin']);

        return back()->with('success', __('Till PIN saved for :name.', ['name' => $user->name]));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Store $store = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_num', 'max:10', Rule::unique('stores', 'code')->ignore($store?->id)],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'gstin' => ['nullable', 'string', 'size:15'],
            'state_code' => ['nullable', 'digits:2'],
            'timezone' => ['required', 'timezone'],
            'receipt_header' => ['nullable', 'string', 'max:1000'],
            'receipt_footer' => ['nullable', 'string', 'max:1000'],
            'max_offline_hours' => ['required', 'integer', 'between:1,720'],
        ]);
        $data['code'] = strtoupper($data['code']);
        $data['gstin'] = $data['gstin'] ? strtoupper($data['gstin']) : null;
        $data['allow_negative_stock'] = $request->boolean('allow_negative_stock');
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
