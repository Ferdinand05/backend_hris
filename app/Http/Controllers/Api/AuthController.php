<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\LogoutRequest;
use App\Http\Resources\Auth\AuthTokenResource;
use App\Http\Resources\Auth\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Login user dan terbitkan satu token API baru setelah mencabut token lama.
     *
     * Mengembalikan 200 dengan token, 401 bila kredensial salah, 403 bila akun nonaktif, 422 bila validasi gagal, dan 429 bila terlalu banyak percobaan.
     */
    public function login(LoginRequest $request): AuthTokenResource
    {
        $credentials = $request->validated();

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            abort(401, 'Email atau password yang Anda masukkan salah.');
        }

        if (! $user->is_active) {
            abort(403, 'Akun Anda tidak aktif. Silakan hubungi HR untuk bantuan.');
        }

        $user->tokens()->delete();

        $token = $user->createToken('api-token', ['*'])->plainTextToken;

        $user->update(['last_login_at' => now()]);

        return new AuthTokenResource([
            'token' => $token,
            'user' => $user,
        ]);
    }

    /**
     * Ambil data user yang sedang terautentikasi.
     *
     * Mengembalikan 200 dengan data user, atau 401 bila sesi tidak valid.
     */
    public function me(Request $request): UserResource
    {
        $user = $request->user();
        $user->loadMissing(['employee.branch', 'employee.department', 'employee.position']);

        return new UserResource($user);
    }

    /**
     * Cabut token akses yang sedang digunakan.
     *
     * Mengembalikan 204 No Content, atau 401 bila sesi tidak valid.
     */
    public function logout(LogoutRequest $request): Response
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->noContent();
    }
}
