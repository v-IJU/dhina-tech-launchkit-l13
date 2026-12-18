<?php

declare(strict_types=1);

namespace App\Modules\Pos\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Pos\Support\SyncPuller;
use App\Modules\Pos\Support\SyncPusher;
use App\Modules\Stores\Models\Register;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The till's sync API: /api/pos/v1/... (POS design doc, "Sync design").
 *
 *   POST activate   one-time code from the back office → device token
 *   GET  bootstrap  store, till, invoice series + a full first pull
 *   GET  pull       rows changed since the till's cursors
 *   POST push       up to 50 records made on the till; a status per record
 */
class TillSyncController extends Controller
{
    public function activate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:8'],
            'device_label' => ['nullable', 'string', 'max:120'],
        ]);

        $register = Register::query()
            ->where('activation_code_hash', hash('sha256', strtoupper($data['code'])))
            ->where('activation_expires_at', '>', now())
            ->where('status', 'active')
            ->first();
        if (! $register) {
            return response()->json(['message' => __('This code is wrong or has expired. Create a new one in the back office.')], 422);
        }

        $register->tokens()->delete();
        $token = $register->createToken('till', ['till'])->plainTextToken;
        $register->update([
            'activation_code_hash' => null, 'activation_expires_at' => null, 'activated_at' => now(),
            'device_label' => $data['device_label'] ?? mb_substr((string) $request->userAgent(), 0, 120),
        ]);

        return response()->json(['token' => $token] + app(SyncPuller::class)->settings($register));
    }

    public function bootstrap(Request $request, SyncPuller $puller): JsonResponse
    {
        /** @var Register $register */
        $register = $request->user();

        return response()->json($puller->settings($register) + $puller->pull($register, []));
    }

    public function pull(Request $request, SyncPuller $puller): JsonResponse
    {
        $cursors = $request->validate(['cursors' => ['nullable', 'array'], 'cursors.*' => ['nullable', 'date']])['cursors'] ?? [];

        return response()->json($puller->pull($request->user(), $cursors));
    }

    public function push(Request $request, SyncPusher $pusher): JsonResponse
    {
        $data = $request->validate([
            'batch_id' => ['required', 'uuid'],
            'records' => ['required', 'array', 'max:50'],
            'records.*.type' => ['required', 'string'],
            'records.*.data' => ['required', 'array'],
        ]);
        /** @var Register $register */
        $register = $request->user();
        $started = microtime(true);

        $results = $pusher->push($register, $data['batch_id'], $data['records']);

        $counts = collect($results)->countBy('status')->all();
        DB::table('pos_sync_batches')->insertOrIgnore([
            'id' => $data['batch_id'], 'register_id' => $register->id, 'counts' => json_encode($counts),
            'duration_ms' => (int) ((microtime(true) - $started) * 1000), 'received_at' => now()->format('Y-m-d H:i:s.v'),
        ]);
        if (($counts['ok'] ?? 0) + ($counts['duplicate'] ?? 0) > 0) {
            $register->forceFill(['last_synced_at' => now()])->saveQuietly();
        }

        return response()->json(['results' => $results]);
    }
}
