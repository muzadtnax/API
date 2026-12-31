<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RequestPenarikanAdminController extends Controller
{
    public function __construct(private readonly AdminBalanceService $balanceService) {}

    public function decide(Request $request, string $id)
    {
        $this->authorizeAdminOnly($request);

        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'catatan_admin' => ['nullable', 'string'],
        ]);

        $result = DB::transaction(function () use ($request, $id, $validated) {
            $withdrawal = DB::table('request_penarikan')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if($withdrawal === null, 404, 'Request penarikan tidak ditemukan.');

            if ($withdrawal->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Request ini tidak lagi berstatus pending.',
                ]);
            }

            $now = now();
            if ($validated['decision'] === 'reject') {
                DB::table('request_penarikan')
                    ->where('id', $id)
                    ->update([
                        'status' => 'ditolak',
                        'catatan_admin' => $validated['catatan_admin'] ?? null,
                        'diproses_at' => $now,
                        'updated_at' => $now,
                    ]);

                return ['id' => (int) $id, 'status' => 'ditolak'];
            }

            $amountCents = AdminBalanceService::toCents((string) $withdrawal->nominal);
            $this->balanceService->apply(
                (int) $withdrawal->santri_id,
                'keluar',
                $amountCents,
                'Persetujuan request penarikan #'.$id
            );

            $method = $withdrawal->metode ?: 'manual';
            $destination = $withdrawal->tujuan ? ' ke '.$withdrawal->tujuan : '';

            DB::table('transaksi')->insert([
                'santri_id' => $withdrawal->santri_id,
                'user_id' => $request->user()->id,
                'payment_gateway_id' => null,
                'kode_transaksi' => 'OUT-'.Str::uuid(),
                'jenis' => 'penarikan',
                'sumber' => 'admin',
                'nominal' => AdminBalanceService::fromCents($amountCents),
                'metode' => $method,
                'status' => 'berhasil',
                'keterangan' => 'Persetujuan request penarikan #'.$id.$destination,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('request_penarikan')
                ->where('id', $id)
                ->update([
                    'status' => 'berhasil',
                    'catatan_admin' => $validated['catatan_admin'] ?? null,
                    'diproses_at' => $now,
                    'updated_at' => $now,
                ]);

            return ['id' => (int) $id, 'status' => 'berhasil'];
        });

        return response()->json([
            'success' => true,
            'message' => $validated['decision'] === 'approve'
                ? 'Request penarikan berhasil disetujui.'
                : 'Request penarikan berhasil ditolak.',
            'data' => $result,
        ]);
    }
}
