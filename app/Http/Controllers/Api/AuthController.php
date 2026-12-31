<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()
            ->where('email', $credentials['email'])
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau password salah.'],
            ]);
        }

        if (! in_array($user->role, ['admin', 'wali'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak memiliki akses API.',
            ], 403);
        }

        $expiresAt = now()->addDays(30);
        $token = $user->createToken(
            'frontend-api',
            ['*'],
            $expiresAt
        )->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'user' => $this->userPayload($user),
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->toISOString(),
            ],
        ]);
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'nama_wali' => ['required', 'string', 'max:100'],
            'no_hp' => ['required', 'string', 'max:20'],
            'alamat' => ['required', 'string', 'max:500'],
            'nama_bank' => ['required', 'string', 'max:100'],
            'no_rekening' => ['required', 'string', 'max:50'],
            'atas_nama_rekening' => ['required', 'string', 'max:100'],
        ], [
            'email.unique' => 'Email sudah terdaftar.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => 'wali',
            ]);

            DB::table('wali_santri')->insert([
                'user_id' => $user->id,
                'nama_wali' => $data['nama_wali'],
                'no_hp' => $data['no_hp'],
                'alamat' => $data['alamat'],
                'nama_bank' => $data['nama_bank'],
                'no_rekening' => $data['no_rekening'],
                'atas_nama_rekening' => $data['atas_nama_rekening'],
                'status' => 'aktif',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $user;
        });

        $expiresAt = now()->addDays(30);
        $token = $user->createToken('frontend-api', ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Registrasi berhasil.',
            'data' => [
                'user' => $this->userPayload($user),
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->toISOString(),
            ],
        ], 201);
    }

    public function me(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => $this->userPayload($request->user()),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->role === 'admin', 403);

        [$perPage, $page] = $this->apiPaginationOptions($request);

        $users = DB::table('users')
            ->select(['id', 'name', 'email', 'role', 'created_at', 'updated_at'])
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);

        return $this->paginatedResponse($users, 'Data pengguna berhasil diambil.');
    }

    private function userPayload(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'role']);
    }
}
