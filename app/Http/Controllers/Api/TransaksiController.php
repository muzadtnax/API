<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransaksiController extends Controller
{
    public function index(Request $request)
    {
        $isAdmin = $this->authorizeAdminOrWali($request);
        [$perPage, $page] = $this->apiPaginationOptions($request);

        $transactions = DB::table('transaksi as t')
            ->leftJoin('santri as s', 's.id', '=', 't.santri_id')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('payment_gateway as pg', 'pg.id', '=', 't.payment_gateway_id')
            ->leftJoin('wali_santri as w', 'w.id', '=', 's.wali_santri_id')
            ->select([
                't.*',
                's.nis',
                's.nama_santri',
                'u.name as nama_pengguna',
                'pg.nama_gateway',
                'pg.payment_method',
            ])
            ->when(! $isAdmin, fn ($query) => $query->where('w.user_id', $request->user()->id))
            ->orderByDesc('t.created_at')
            ->orderByDesc('t.id')
            ->paginate($perPage, ['*'], 'page', $page);

        return $this->paginatedResponse($transactions, 'Data transaksi berhasil diambil.');
    }
}
