<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ForgotPasswordRequest;
use App\Http\Requests\Account\LoginRequest;
use App\Http\Requests\Account\RegisterRequest;
use App\Http\Requests\Account\ResetPasswordRequest;
use App\Http\Requests\Account\VerifyEmailRequest;
use App\Http\Resources\AuthTokenResource;
use App\Http\Resources\UserResource;
use App\Services\Account\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Proces 1.0 – rejestracja, logowanie, hasło, potwierdzenie e-mail (PSPEC 1.0). */
class AuthController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    /** POST /api/auth/register – 201 z tokenem (FR-AUTH-01…06). */
    public function register(RegisterRequest $request): JsonResponse
    {
        return AuthTokenResource::make($this->accounts->register($request->validated()))
            ->response()
            ->setStatusCode(201);
    }

    /** POST /api/auth/login – 200 z tokenem; 401 „Niepoprawne dane logowania.”; 429 po 5 próbach/min. */
    public function login(LoginRequest $request): AuthTokenResource
    {
        return AuthTokenResource::make($this->accounts->login($request->validated('email'), $request->validated('password')));
    }

    /** POST /api/auth/logout – „Pomyślnie wylogowano” (FR-AUTH-09). */
    public function logout(Request $request): JsonResponse
    {
        $this->accounts->logout($request->user());

        return response()->json(['message' => AccountService::LOGGED_OUT]);
    }

    /** POST /api/auth/forgot-password – zawsze ta sama odpowiedź (FR-AUTH-12). */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $this->accounts->requestPasswordReset($request->validated('email'));

        return response()->json(['message' => 'Jeśli konto z tym adresem e-mail istnieje, wysłaliśmy wiadomość z linkiem do zmiany hasła.']);
    }

    /** POST /api/auth/reset-password – 200; 422 przy nieznanym lub użytym tokenie. */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $this->accounts->resetPassword($request->validated('token'), $request->validated('password'));

        return response()->json(['message' => 'Hasło zostało zmienione. Zaloguj się nowym hasłem.']);
    }

    /** POST /api/auth/verify-email – 200; 422 przy nieznanym lub użytym tokenie (FR-AUTH-15). */
    public function verifyEmail(VerifyEmailRequest $request): JsonResponse
    {
        $user = $this->accounts->verifyEmail($request->validated('token'));

        return response()->json([
            'message' => 'Adres e-mail został potwierdzony.',
            'data' => UserResource::make($user),
        ]);
    }
}
