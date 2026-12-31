<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AdminBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RequestPenarikanController extends Controller
{
    private const MIN_WITHDRAWAL = 10000;

    public function index(Request $request)
    {
        $isAdmin = $this->authorizeAdminOrWali($request);
        [$perPage, $page] = $this->apiPaginationOptions($request);

        $requests = DB::table('request_penarikan as rp')
            ->leftJoin('santri as s', 's.id', '=', 'rp.santri_id')
            ->leftJoin('wali_santri as w', 'w.id', '=', 'rp.wali_santri_id')
            ->leftJoin('jenis_penarikan as jp', 'jp.id', '=', 'rp.jenis_penarikan_id')
            ->select([
                'rp.*',
                's.nis',
                's.nama_santri',
                'w.nama_wali',
                'jp.nama_jenis',
            ])
            ->when(! $isAdmin, fn ($query) => $query->where('w.user_id', $request->user()->id))
            ->orderByDesc('rp.created_at')
            ->orderByDesc('rp.id')
            ->paginate($perPage, ['*'], 'page', $page);

        return $this->paginatedResponse($requests, 'Data request penarikan berhasil diambil.');
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $isAdmin = $user?->role === 'admin';

        abort_unless($isAdmin || $user?->role === 'wali', 403);

        $validated = $request->validate([
            'santri_id' => ['required', 'integer'],
            'nominal' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'deskripsi' => ['required', 'string', 'max:500'],
            'jenis_penarikan' => [Rule::requiredIf(! $isAdmin), 'nullable', 'in:pribadi,keperluan_wali'],
            'jenis_penarikan_id' => [Rule::requiredIf($isAdmin), 'nullable', 'integer', 'exists:jenis_penarikan,id'],
            'metode' => ['required', 'in:manual,bank,ewallet'],
            'tujuan' => ['nullable', 'string', 'max:150', 'required_if:metode,bank,ewallet'],
        ], [
            'tujuan.required_if' => 'Detail tujuan wajib diisi untuk transfer bank atau e-wallet.',
        ]);

        $amountCents = AdminBalanceService::toCents((string) $validated['nominal']);

        if ($amountCents < self::MIN_WITHDRAWAL * 100) {
            throw ValidationException::withMessages([
                'nominal' => 'Minimal penarikan adalah Rp 10.000.',
            ]);
        }

        $santriQuery = DB::table('santri')
            ->join('wali_santri as w', 'w.id', '=', 'santri.wali_santri_id')
            ->where('santri.id', (int) $validated['santri_id']);

        if (! $isAdmin) {
            $santriQuery->where('w.user_id', $user->id);
        }

        $santri = $santriQuery
            ->select(['santri.id', 'santri.wali_santri_id', 'santri.status'])
            ->first();

        if ($santri === null || $santri->status !== 'aktif') {
            throw ValidationException::withMessages([
                'santri_id' => $isAdmin
                    ? 'Santri tidak ditemukan atau tidak aktif.'
                    : 'Santri tidak ditemukan atau bukan milik akun ini.',
            ]);
        }

        $saldoCents = AdminBalanceService::toCents(
            (string) (DB::table('saldo')->where('santri_id', $santri->id)->value('saldo_aktif') ?? '0')
        );
        $pendingCents = (int) round(
            (float) DB::table('request_penarikan')
                ->where('santri_id', $santri->id)
                ->where('status', 'pending')
                ->sum('nominal') * 100
        );

        if ($amountCents + $pendingCents > $saldoCents) {
            throw ValidationException::withMessages([
                'nominal' => 'Saldo tidak mencukupi untuk penarikan ini.',
            ]);
        }

        if ($isAdmin) {
            $jenisPenarikanId = DB::table('jenis_penarikan')
                ->where('id', (int) $validated['jenis_penarikan_id'])
                ->value('id');

            if ($jenisPenarikanId === null) {
                throw ValidationException::withMessages([
                    'jenis_penarikan_id' => 'Jenis penarikan tidak ditemukan.',
                ]);
            }
        } else {
            $jenisLabel = $validated['jenis_penarikan'] === 'pribadi' ? 'Pribadi' : 'Keperluan Wali';
            $jenisPenarikanId = DB::table('jenis_penarikan')
                ->where('nama_jenis', $jenisLabel)
                ->value('id');

            if ($jenisPenarikanId === null) {
                $jenisPenarikanId = DB::table('jenis_penarikan')->insertGetId([
                    'nama_jenis' => $jenisLabel,
                    'deskripsi' => 'Penarikan untuk '.strtolower($jenisLabel),
                    'status' => 'aktif',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $now = now();
        $id = DB::table('request_penarikan')->insertGetId([
            'santri_id' => $santri->id,
            'wali_santri_id' => $santri->wali_santri_id,
            'jenis_penarikan_id' => (int) $jenisPenarikanId,
            'nominal' => AdminBalanceService::fromCents($amountCents),
            'deskripsi' => $validated['deskripsi'],
            'metode' => $validated['metode'],
            'tujuan' => $validated['metode'] === 'manual' ? null : $validated['tujuan'],
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $withdrawal = DB::table('request_penarikan as rp')
            ->leftJoin('santri as s', 's.id', '=', 'rp.santri_id')
            ->leftJoin('jenis_penarikan as jp', 'jp.id', '=', 'rp.jenis_penarikan_id')
            ->select([
                'rp.*',
                's.nis',
                's.nama_santri',
                'jp.nama_jenis',
            ])
            ->where('rp.id', $id)
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan penarikan berhasil dikirim dan menunggu persetujuan admin.',
            'data' => $withdrawal,
        ], 201);
    }
}
