<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Http\Requests\RegisterRequest;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /**
     * Rejestracja nowego użytkownika
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        // Tworzenie użytkownika w bazie danych (dane są już bezpieczne, bo przeszły walidację z RegisterRequest)
        $user = User::create([
            'firstName' => $request->firstName,
            'lastName' => $request->lastName,
            'email' => $request->email,
            'password' => Hash::make($request->password), // Szyfrowanie hasła
        ]);

        // Generowanie tokenu Sanctum dla nowo zarejestrowanego użytkownika
        $token = $user->createToken('auth_token')->plainTextToken;

        // Zwracamy token i dane użytkownika do Angulara
        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $user
        ], 201);
    }

    /**
     * Logowanie użytkownika
     */
    public function login(Request $request): JsonResponse
    {
        // Prosta walidacja pól logowania bezpośrednio w metodzie
        $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        // Próba zalogowania użytkownika (Auth::attempt automatycznie sprawdza hasło i je porównuje z hashem w bazie)
        if (!Auth::attempt($request->only('email', 'password'))) {
            return response()->json([
                'message' => 'Niepoprawne dane logowania.'
            ], 401); // Błąd 401 Unauthorized
        }

        // Jeśli dane są poprawne, wyciągamy użytkownika z bazy
        $user = User::where('email', $request->email)->firstOrFail();

        // Generujemy dla niego nowy token Sanctum
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $user
        ], 200);
    }

    /**
     * Wylogowanie (unieważnienie tokenu)
     */
    public function logout(Request $request): JsonResponse
    {
        // Usuwamy token, z którego użytkownik aktualnie skorzystał, aby autoryzować to żądanie
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Pomyślnie wylogowano.'
        ], 200);
    }
}
