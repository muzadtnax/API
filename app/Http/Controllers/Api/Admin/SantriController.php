<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SantriController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAdminOnly($request);
        $validated = $request->validate([
            'status' => ['sometimes', 'in:aktif,nonaktif,semua'],
        ]);
        [$perPage, $page] = $this->apiPaginationOptions($request);

        $santri = DB::table('santri as s')
            ->join('wali_santri as w', 'w.id', '=', 's.wali_santri_id')
            ->leftJoin('saldo as sl', 'sl.santri_id', '=', 's.id')
            ->when(
                ($validated['status'] ?? 'aktif') !== 'semua',
                fn ($query) => $query->where('s.status', $validated['status'] ?? 'aktif')
            )
            ->select([
                's.id',
                's.wali_santri_id',
                's.nis',
                's.nama_santri',
                's.kelas',
                's.kamar',
                's.limit_jajan',
                's.status',
                'w.nama_wali',
                'sl.saldo_aktif',
            ])
            ->orderBy('s.nama_santri')
            ->paginate($perPage, ['*'], 'page', $page);

        return $this->paginatedResponse($santri, 'Data santri berhasil diambil.');
    }

    public function store(Request $request)
    {
        $this->authorizeAdminOnly($request);

        $validated = $request->validate([
            'wali_santri_id' => ['required', 'integer', 'exists:wali_santri,id,status,aktif'],
            'nis' => ['required', 'string', 'max:50', 'unique:santri,nis'],
            'nama_santri' => ['required', 'string', 'max:100'],
            'kelas' => ['nullable', 'string', 'max:50'],
            'kamar' => ['nullable', 'string', 'max:50'],
            'limit_jajan' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
        ]);

        $santri = DB::transaction(function () use ($validated) {
            $now = now();
            $santriId = DB::table('santri')->insertGetId([
                'wali_santri_id' => $validated['wali_santri_id'],
                'nis' => $validated['nis'],
                'nama_santri' => $validated['nama_santri'],
                'kelas' => $validated['kelas'] ?? null,
                'kamar' => $validated['kamar'] ?? null,
                'limit_jajan' => $validated['limit_jajan'],
                'status' => 'aktif',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('saldo')->insert([
                'santri_id' => $santriId,
                'saldo_aktif' => '0.00',
                'terakhir_update' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table('santri as s')
                ->join('wali_santri as w', 'w.id', '=', 's.wali_santri_id')
                ->leftJoin('saldo as sl', 'sl.santri_id', '=', 's.id')
                ->where('s.id', $santriId)
                ->select([
                    's.id',
                    's.wali_santri_id',
                    's.nis',
                    's.nama_santri',
                    's.kelas',
                    's.kamar',
                    's.limit_jajan',
                    's.status',
                    'w.nama_wali',
                    'sl.saldo_aktif',
                ])
                ->first();
        });

        return response()->json([
            'success' => true,
            'message' => 'Santri berhasil ditambahkan.',
            'data' => $santri,
        ], 201);
    }

    public function update(Request $request, string $id)
    {
        $this->authorizeAdminOnly($request);
        abort_unless(DB::table('santri')->where('id', $id)->exists(), 404, 'Santri tidak ditemukan.');

        $validated = $request->validate([
            'wali_santri_id' => ['required', 'integer', 'exists:wali_santri,id'],
            'nis' => ['required', 'string', 'max:50', Rule::unique('santri', 'nis')->ignore($id)],
            'nama_santri' => ['required', 'string', 'max:100'],
            'kelas' => ['nullable', 'string', 'max:50'],
            'kamar' => ['nullable', 'string', 'max:50'],
            'limit_jajan' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
        ]);

        $currentGuardianId = DB::table('santri')->where('id', $id)->value('wali_santri_id');
        $selectedGuardianIsActive = DB::table('wali_santri')
            ->where('id', $validated['wali_santri_id'])
            ->where('status', 'aktif')
            ->exists();
        if (! $selectedGuardianIsActive && (int) $currentGuardianId !== (int) $validated['wali_santri_id']) {
            throw ValidationException::withMessages([
                'wali_santri_id' => 'Wali santri baru harus berstatus aktif.',
            ]);
        }

        DB::table('santri')->where('id', $id)->update([
            ...$validated,
            'updated_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Data santri berhasil diperbarui.',
            'data' => DB::table('santri as s')
                ->join('wali_santri as w', 'w.id', '=', 's.wali_santri_id')
                ->leftJoin('saldo as sl', 'sl.santri_id', '=', 's.id')
                ->where('s.id', $id)
                ->select([
                    's.id',
                    's.wali_santri_id',
                    's.nis',
                    's.nama_santri',
                    's.kelas',
                    's.kamar',
                    's.limit_jajan',
                    's.status',
                    'w.nama_wali',
                    'sl.saldo_aktif',
                ])
                ->first(),
        ]);
    }

    public function updateStatus(Request $request, string $id)
    {
        $this->authorizeAdminOnly($request);
        $validated = $request->validate([
            'status' => ['required', 'in:aktif,nonaktif'],
        ]);

        $updated = DB::table('santri')->where('id', $id)->update([
            'status' => $validated['status'],
            'updated_at' => now(),
        ]);
        abort_unless($updated || DB::table('santri')->where('id', $id)->exists(), 404, 'Santri tidak ditemukan.');

        return response()->json([
            'success' => true,
            'message' => 'Status santri berhasil diperbarui.',
            'data' => ['id' => (int) $id, 'status' => $validated['status']],
        ]);
    }

    public function destroy(Request $request, string $id)
    {
        $this->authorizeAdminOnly($request);

        $santri = DB::table('santri')->where('id', $id)->first();
        abort_if($santri === null, 404, 'Santri tidak ditemukan.');

        if ($santri->status === 'aktif') {
            DB::table('santri')
                ->where('id', $id)
                ->update(['status' => 'nonaktif', 'updated_at' => now()]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Santri berhasil dinonaktifkan.',
            'data' => ['id' => (int) $id, 'status' => 'nonaktif'],
        ]);
    }
}
