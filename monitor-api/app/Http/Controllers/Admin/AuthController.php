<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function csrf(Request $request): JsonResponse
    {
        return response()->json(['csrf_token' => $request->session()->token()]);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => ['อีเมลหรือรหัสผ่านไม่ถูกต้อง']]);
        }

        if (! $request->user()?->is_admin) {
            Auth::logout();
            throw ValidationException::withMessages(['email' => ['บัญชีนี้ไม่มีสิทธิ์ผู้ดูแลระบบ']]);
        }

        $request->session()->regenerate();
        return response()->json(['data' => $this->userData($request)]);
    }

    public function user(Request $request): JsonResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        return response()->json(['data' => $this->userData($request)]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->json(['message' => 'ออกจากระบบแล้ว']);
    }

    private function userData(Request $request): array
    {
        return $request->user()->only(['id', 'name', 'email']);
    }
}
