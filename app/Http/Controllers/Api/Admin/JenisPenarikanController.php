<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class JenisPenarikanController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAdminOnly($request);
        [$perPage, $page] = $this->apiPaginationOptions($request);

        $types = DB::table('jenis_penarikan')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);

        return $this->paginatedResponse($types, 'Jenis penarikan berhasil diambil.');
    }

    public function store(Request $request)
    {
        $this->authorizeAdminOnly($request);

        $validated = $request->validate([
            'nama_jenis' => ['required', 'string', 'max:100', 'unique:jenis_penarikan,nama_jenis'],
            'deskripsi' => ['nullable', 'string'],
        ]);

        $now = now();
        $id = DB::table('jenis_penarikan')->insertGetId([
            'nama_jenis' => $validated['nama_jenis'],
            'deskripsi' => $validated['deskripsi'] ?? null,
            'status' => 'aktif',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Jenis penarikan berhasil ditambahkan.',
            'data' => DB::table('jenis_penarikan')->where('id', $id)->first(),
        ], 201);
    }

    public function update(Request $request, string $id)
    {
        $this->authorizeAdminOnly($request);

        $validated = $request->validate([
            'nama_jenis' => [
                'required',
                'string',
                'max:100',
                Rule::unique('jenis_penarikan', 'nama_jenis')->ignore($id),
            ],
            'deskripsi' => ['nullable', 'string'],
        ]);

        $updated = DB::table('jenis_penarikan')->where('id', $id)->update([
            'nama_jenis' => $validated['nama_jenis'],
            'deskripsi' => $validated['deskripsi'] ?? null,
            'updated_at' => now(),
        ]);
        abort_unless($updated || DB::table('jenis_penarikan')->where('id', $id)->exists(), 404, 'Jenis penarikan tidak ditemukan.');

        return response()->json([
            'success' => true,
            'message' => 'Jenis penarikan berhasil diperbarui.',
            'data' => DB::table('jenis_penarikan')->where('id', $id)->first(),
        ]);
    }

    public function toggleStatus(Request $request, string $id)
    {
        $this->authorizeAdminOnly($request);
        $validated = $request->validate([
            'status' => ['sometimes', 'in:aktif,nonaktif'],
        ]);

        $type = DB::table('jenis_penarikan')->where('id', $id)->first();
        abort_if($type === null, 404, 'Jenis penarikan tidak ditemukan.');

        $status = $validated['status'] ?? ($type->status === 'aktif' ? 'nonaktif' : 'aktif');
        DB::table('jenis_penarikan')
            ->where('id', $id)
            ->update(['status' => $status, 'updated_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'Status jenis penarikan berhasil diubah.',
            'data' => ['id' => (int) $id, 'status' => $status],
        ]);
    }
}
