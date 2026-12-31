<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransactionAdminController extends Controller
{
    public function __construct(private readonly AdminBalanceService $balanceService) {}

    public function storeManual(Request $request)
    {
        $this->authorizeAdminOnly($request);

        $validated = $request->validate([
            'santri_id' => ['required', 'integer', 'exists:santri,id,status,aktif'],
            'arah' => ['required', 'in:masuk,keluar'],
            'nominal' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'metode' => ['required', 'in:tunai,transfer'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
        ]);

        $amountCents = AdminBalanceService::toCents((string) $validated['nominal']);
        $createdAt = Carbon::parse($validated['tanggal'], config('app.timezone'))->startOfDay();

        $transaction = DB::transaction(function () use ($request, $validated, $amountCents, $createdAt) {
            $direction = $validated['arah'];
            $method = $validated['metode'];
            $description = 'Transaksi manual ('.strtoupper($direction).') via '.$method;
            $this->balanceService->apply(
                (int) $validated['santri_id'],
                $direction,
                $amountCents,
                $description
            );

            $now = now();
            $id = DB::table('transaksi')->insertGetId([
                'santri_id' => $validated['santri_id'],
                'user_id' => $request->user()->id,
                'payment_gateway_id' => null,
                'kode_transaksi' => 'MAN-'.Str::uuid(),
                'jenis' => $direction === 'keluar'
                    ? 'penarikan'
                    : ($method === 'transfer' ? 'transfer_manual' : 'top_up'),
                'sumber' => 'admin',
                'nominal' => AdminBalanceService::fromCents($amountCents),
                'metode' => $method,
                'status' => 'berhasil',
                'keterangan' => $description,
                'created_at' => $createdAt,
                'updated_at' => $now,
            ]);

            return [
                'id' => $id,
                'santri_id' => (int) $validated['santri_id'],
                'jenis' => $direction === 'keluar'
                    ? 'penarikan'
                    : ($method === 'transfer' ? 'transfer_manual' : 'top_up'),
                'arah' => $direction,
                'nominal' => AdminBalanceService::fromCents($amountCents),
                'metode' => $method,
                'status' => 'berhasil',
                'tanggal' => $validated['tanggal'],
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Transaksi manual berhasil dicatat.',
            'data' => $transaction,
        ], 201);
    }

    public function approve(Request $request, string $id)
    {
        $this->authorizeAdminOnly($request);

        $transaction = DB::transaction(function () use ($id) {
            $transaction = DB::table('transaksi')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if($transaction === null, 404, 'Transaksi tidak ditemukan.');

            if ($transaction->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Transaksi ini tidak lagi berstatus pending.',
                ]);
            }

            if (! in_array($transaction->jenis, ['top_up', 'transfer_manual'], true)) {
                throw ValidationException::withMessages([
                    'jenis' => 'Hanya transaksi masuk yang dapat disetujui melalui tindakan ini.',
                ]);
            }

            $amountCents = AdminBalanceService::toCents((string) $transaction->nominal);
            $this->balanceService->apply(
                (int) $transaction->santri_id,
                'masuk',
                $amountCents,
                'Persetujuan transaksi '.$transaction->kode_transaksi
            );

            $now = now();
            DB::table('transaksi')
                ->where('id', $id)
                ->update(['status' => 'berhasil', 'updated_at' => $now]);

            if ($transaction->payment_gateway_id !== null) {
                DB::table('payment_gateway')
                    ->where('id', $transaction->payment_gateway_id)
                    ->update(['status' => 'berhasil', 'paid_at' => $now, 'updated_at' => $now]);
            }

            return ['id' => (int) $id, 'status' => 'berhasil'];
        });

        return response()->json([
            'success' => true,
            'message' => 'Transaksi berhasil disetujui.',
            'data' => $transaction,
        ]);
    }

    public function updateManual(Request $request, string $id)
    {
        $this->authorizeAdminOnly($request);
        $validated = $this->validateManualTransaction($request);

        $transaction = DB::transaction(function () use ($id, $validated) {
            $transaction = DB::table('transaksi')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if($transaction === null, 404, 'Transaksi tidak ditemukan.');
            $this->ensureManualTransaction($transaction);

            if ($transaction->status !== 'berhasil') {
                throw ValidationException::withMessages([
                    'status' => 'Transaksi yang dibatalkan tidak dapat diubah.',
                ]);
            }

            $oldDirection = $transaction->jenis === 'penarikan' ? 'keluar' : 'masuk';
            $oldAmountCents = AdminBalanceService::toCents((string) $transaction->nominal);
            $newDirection = $validated['arah'];
            $newAmountCents = AdminBalanceService::toCents((string) $validated['nominal']);
            $description = 'Transaksi manual ('.strtoupper($newDirection).') via '.$validated['metode'];

            $this->balanceService->apply(
                (int) $transaction->santri_id,
                $oldDirection === 'masuk' ? 'keluar' : 'masuk',
                $oldAmountCents,
                'Koreksi transaksi manual #'.$id.' (pembatalan nilai lama)',
                true
            );
            $this->balanceService->apply(
                (int) $transaction->santri_id,
                $newDirection,
                $newAmountCents,
                'Koreksi transaksi manual #'.$id.' (nilai baru)',
                true
            );

            $createdAt = Carbon::parse($validated['tanggal'], config('app.timezone'))->startOfDay();
            $jenis = $newDirection === 'keluar'
                ? 'penarikan'
                : ($validated['metode'] === 'transfer' ? 'transfer_manual' : 'top_up');

            DB::table('transaksi')->where('id', $id)->update([
                'jenis' => $jenis,
                'nominal' => AdminBalanceService::fromCents($newAmountCents),
                'metode' => $validated['metode'],
                'keterangan' => $description,
                'created_at' => $createdAt,
                'updated_at' => now(),
            ]);

            return [
                'id' => (int) $id,
                'santri_id' => (int) $transaction->santri_id,
                'jenis' => $jenis,
                'arah' => $newDirection,
                'nominal' => AdminBalanceService::fromCents($newAmountCents),
                'metode' => $validated['metode'],
                'status' => 'berhasil',
                'tanggal' => $validated['tanggal'],
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Transaksi manual berhasil diperbarui.',
            'data' => $transaction,
        ]);
    }

    public function destroyManual(Request $request, string $id)
    {
        $this->authorizeAdminOnly($request);

        DB::transaction(function () use ($id) {
            $transaction = DB::table('transaksi')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if($transaction === null, 404, 'Transaksi tidak ditemukan.');
            $this->ensureManualTransaction($transaction);

            if ($transaction->status !== 'berhasil') {
                throw ValidationException::withMessages([
                    'status' => 'Transaksi ini sudah dibatalkan.',
                ]);
            }

            $direction = $transaction->jenis === 'penarikan' ? 'keluar' : 'masuk';
            $this->balanceService->apply(
                (int) $transaction->santri_id,
                $direction === 'masuk' ? 'keluar' : 'masuk',
                AdminBalanceService::toCents((string) $transaction->nominal),
                'Pembatalan transaksi manual #'.$id,
                true
            );

            DB::table('transaksi')->where('id', $id)->update([
                'status' => 'dibatalkan',
                'updated_at' => now(),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Transaksi manual berhasil dibatalkan dan saldo dikoreksi.',
            'data' => ['id' => (int) $id, 'status' => 'dibatalkan'],
        ]);
    }

    private function validateManualTransaction(Request $request): array
    {
        return $request->validate([
            'arah' => ['required', 'in:masuk,keluar'],
            'nominal' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'metode' => ['required', 'in:tunai,transfer'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
        ]);
    }

    private function ensureManualTransaction(object $transaction): void
    {
        abort_unless(
            $transaction->sumber === 'admin'
                && $transaction->payment_gateway_id === null
                && str_starts_with($transaction->keterangan ?? '', 'Transaksi manual ('),
            404,
            'Transaksi manual tidak ditemukan.'
        );
    }
}
