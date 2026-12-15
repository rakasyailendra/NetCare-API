<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AuthService
{
    /**
     * Authenticate user and issue Sanctum bearer token.
     * Rejects non-admin roles if client_type is admin_dashboard.
     */
    public function login(string $email, string $password, ?string $clientType = null): array
    {
        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw new HttpException(401, 'Email atau password tidak valid.');
        }

        if ($clientType === 'admin_dashboard' && ! $user->isAdmin()) {
            throw new HttpException(403, 'Akses ditolak. Hanya Superadmin dan Admin Operasional yang dapat login ke Admin Dashboard.');
        }

        if ($clientType === 'mobile' && ! in_array($user->role, ['teknisi', 'pelanggan'], true)) {
            throw new HttpException(403, 'Akses ditolak. Akun ini hanya dapat digunakan di Admin Dashboard.');
        }

        $token = $user->createToken('wayconet-auth-token')->plainTextToken;

        return [
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->loadUserProfile($user),
        ];
    }

    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();
        if ($token) {
            $token->delete();
        }
    }

    public function loadUserProfile(User $user): User
    {
        if ($user->isTeknisi()) {
            $user->load(['teknisi.wilayahDefault']);
        } elseif ($user->isPelanggan()) {
            $user->load(['pelanggan.wilayah', 'pelanggan.paket']);
        }

        return $user;
    }
}
