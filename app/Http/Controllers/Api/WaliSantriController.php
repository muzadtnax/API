<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WaliSantriController extends Controller
{
    public function index(Request $request)
    {
        $isAdmin = $this->authorizeAdminOrWali($request);
        [$perPage, $page] = $this->apiPaginationOptions($request);

        $guardians = DB::table('wali_santri as w')
            ->leftJoin('users as u', 'u.id', '=', 'w.user_id')
            ->select([
                'w.*',
                'u.name as nama_pengguna',
                'u.email',
            ])
            ->when(! $isAdmin, fn ($query) => $query->where('w.user_id', $request->user()->id))
            ->orderBy('w.id')
            ->paginate($perPage, ['*'], 'page', $page);

        return $this->paginatedResponse($guardians, 'Data wali santri berhasil diambil.');
    }

    public function show(Request $request, string $id)
    {
        $isAdmin = $this->authorizeAdminOrWali($request);

        $guardian = DB::table('wali_santri as w')
            ->leftJoin('users as u', 'u.id', '=', 'w.user_id')
            ->select([
                'w.*',
                'u.name as nama_pengguna',
                'u.email',
            ])
            ->where('w.id', $id)
            ->when(! $isAdmin, fn ($query) => $query->where('w.user_id', $request->user()->id))
            ->first();

        abort_if($guardian === null, 404);

        return response()->json([
            'success' => true,
            'message' => 'Data wali santri berhasil diambil.',
            'data' => $guardian,
        ]);
    }

}
