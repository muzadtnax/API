<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AdminBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TopUpController extends Controller
{
    public function __construct(private readonly AdminBalanceService $balanceService) {}

    public function index(Request $request)
    {
        $this->authorizeWali($request);
        [$perPage, $page] = $this->apiPaginationOptions($request);

        $validated = $request->validate([
            'kategori' => ['sometimes', 'in:digital,manual'],
        ]);

        $topups = DB::table('transaksi as t')
            ->leftJoin('santri as s', 's.id', '=', 't.santri_id')
            ->leftJoin('wali_santri as w', 'w.id', '=', 's.wali_santri_id')
            ->leftJoin('payment_gateway as pg', 'pg.id', '=', 't.payment_gateway_id')
            ->select([
                't.*',
                's.nis',
                's.nama_santri',
                'pg.nama_gateway',
                'pg.payment_method',
            ])
            ->where('w.user_id', $request->user()->id)
            ->whereIn('t.jenis', ['top_up', 'transfer_manual'])
            ->when(($validated['kategori'] ?? null) === 'digital', fn ($query) => $query->where('t.jenis', 'top_up'))
            ->when(($validated['kategori'] ?? null) === 'manual', fn ($query) => $query->where('t.jenis', 'transfer_manual'))
            ->orderByDesc('t.created_at')
            ->orderByDesc('t.id')
            ->paginate($perPage, ['*'], 'page', $page);

        return $this->paginatedResponse($topups, 'Riwayat top up berhasil diambil.');
    }

    public function storeDigital(Request $request)
    {
        $this->authorizeWali($request);

        $validated = $request->validate([
            'santri_id' => ['required', 'integer'],
            'nominal' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'metode' => ['required', 'in:qris,virtual_account,ewallet'],
        ]);

        $santri = $this->ownedSantri($request, (int) $validated['santri_id']);
        $amountCents = AdminBalanceService::toCents((string) $validated['nominal']);
        $methodLabel = [
            'qris' => 'QRIS',
            'virtual_account' => 'Virtual Account',
            'ewallet' => 'E-Wallet',
        ][$validated['metode']];

        $transaction = DB::transaction(function () use ($request, $santri, $validated, $amountCents, $methodLabel) {
            $now = now();
            $gatewayId = DB::table('payment_gateway')->insertGetId([
                'nama_gateway' => 'Pembayaran Aplikasi',
                'reference_id' => 'PG-'.Str::uuid(),
                'payment_method' => $methodLabel,
                'nominal' => AdminBalanceService::fromCents($amountCents),
                'status' => 'berhasil',
                'paid_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $description = 'Top up digital via '.$methodLabel;
            $this->balanceService->apply((int) $santri->id, 'masuk', $amountCents, $description);

            $id = DB::table('transaksi')->insertGetId([
                'santri_id' => $santri->id,
                'user_id' => $request->user()->id,
                'payment_gateway_id' => $gatewayId,
                'kode_transaksi' => 'TOP-APP-'.Str::uuid(),
                'jenis' => 'top_up',
                'sumber' => 'wali',
                'nominal' => AdminBalanceService::fromCents($amountCents),
                'metode' => $validated['metode'],
                'status' => 'berhasil',
                'keterangan' => $description,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table('transaksi')->where('id', $id)->first();
        });

        return response()->json([
            'success' => true,
            'message' => 'Top up digital berhasil.',
            'data' => $transaction,
        ], 201);
    }

    public function storeManual(Request $request)
    {
        $this->authorizeWali($request);

        $validated = $request->validate([
            'santri_id' => ['required', 'integer'],
            'nominal' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'keterangan' => ['nullable', 'string', 'max:255'],
            'bukti_transfer' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
        ]);

        $santri = $this->ownedSantri($request, (int) $validated['santri_id']);
        $amountCents = AdminBalanceService::toCents((string) $validated['nominal']);
        $file = $request->file('bukti_transfer');
        $directory = public_path('uploads/bukti-transfer');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $filename = Str::uuid()->toString().'.'.strtolower($file->getClientOriginalExtension());
        $file->move($directory, $filename);
        $path = 'uploads/bukti-transfer/'.$filename;

        $id = DB::table('transaksi')->insertGetId([
            'santri_id' => $santri->id,
            'user_id' => $request->user()->id,
            'payment_gateway_id' => null,
            'kode_transaksi' => 'TOP-MAN-'.Str::uuid(),
            'jenis' => 'transfer_manual',
            'sumber' => 'wali',
            'nominal' => AdminBalanceService::fromCents($amountCents),
            'metode' => 'transfer',
            'status' => 'pending',
            'keterangan' => $validated['keterangan'] ?? 'Top up manual menunggu verifikasi admin',
            'bukti_transfer' => $path,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Top up manual berhasil dikirim dan menunggu verifikasi admin.',
            'data' => DB::table('transaksi')->where('id', $id)->first(),
        ], 201);
    }

    private function authorizeWali(Request $request): void
    {
        abort_unless($request->user()?->role === 'wali', 403);
    }

    private function ownedSantri(Request $request, int $santriId): object
    {
        $waliSantriId = DB::table('wali_santri')
            ->where('user_id', $request->user()->id)
            ->value('id');

        $santri = DB::table('santri')
            ->where('id', $santriId)
            ->where('wali_santri_id', $waliSantriId)
            ->first();

        if ($santri === null || $santri->status !== 'aktif') {
            throw ValidationException::withMessages([
                'santri_id' => 'Santri tidak ditemukan atau bukan milik akun ini.',
            ]);
        }

        return $santri;
    }
}
