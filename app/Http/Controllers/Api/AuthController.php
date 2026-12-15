<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService
    ) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'client_type' => ['nullable', 'in:admin_dashboard,mobile'],
        ]);

        $result = $this->authService->login(
            $validated['email'],
            $validated['password'],
            $validated['client_type'] ?? null
        );

        return response()->json([
            'message' => 'Login berhasil.',
            'data' => $result,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json([
            'message' => 'Logout berhasil.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $this->authService->loadUserProfile($request->user());

        return response()->json([
            'data' => $user,
        ]);
    }
}
