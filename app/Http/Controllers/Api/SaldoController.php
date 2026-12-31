<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaldoController extends Controller
{
    public function index(Request $request)
    {
        $isAdmin = $this->authorizeAdminOrWali($request);
        [$perPage, $page] = $this->apiPaginationOptions($request);

        $balances = DB::table('santri as s')
            ->leftJoin('saldo as sl', 'sl.santri_id', '=', 's.id')
            ->leftJoin('wali_santri as w', 'w.id', '=', 's.wali_santri_id')
            ->select([
                'sl.id',
                's.id as santri_id',
                DB::raw('COALESCE(sl.saldo_aktif, 0) as saldo_aktif'),
                'sl.terakhir_update',
                'sl.created_at',
                'sl.updated_at',
                's.nis',
                's.nama_santri',
                's.kelas',
                's.kamar',
                's.limit_jajan',
                'w.id as wali_santri_id',
                'w.nama_wali',
            ])
            ->when(! $isAdmin, fn ($query) => $query->where('w.user_id', $request->user()->id))
            ->orderBy('s.id')
            ->paginate($perPage, ['*'], 'page', $page);

        return $this->paginatedResponse($balances, 'Data saldo berhasil diambil.');
    }

    public function details(Request $request, string $saldoId)
    {
        $isAdmin = $this->authorizeAdminOrWali($request);
        [$perPage, $page] = $this->apiPaginationOptions($request);

        $balance = DB::table('saldo as sl')
            ->join('santri as s', 's.id', '=', 'sl.santri_id')
            ->leftJoin('wali_santri as w', 'w.id', '=', 's.wali_santri_id')
            ->where('sl.id', $saldoId)
            ->when(! $isAdmin, fn ($query) => $query->where('w.user_id', $request->user()->id))
            ->exists();
        abort_unless($balance, 404);

        $details = DB::table('detail_saldo')
            ->where('saldo_id', $saldoId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        return $this->paginatedResponse($details, 'Riwayat saldo berhasil diambil.');
    }
}
