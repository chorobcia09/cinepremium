<?php

namespace App\Http\Controllers\Api;

use App\Enums\ExportFormat;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\DeleteAccountRequest;
use App\Http\Requests\Account\ExportDataRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\Account\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Proces 1.0 – konto zalogowanego użytkownika i prawa RODO (PSPEC 1.0). */
class AccountController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    /** GET /api/me – dane konta (wszystkie role). */
    public function show(Request $request): UserResource
    {
        return UserResource::make($request->user());
    }

    /** PATCH /api/me – edycja imienia i nazwiska, tylko Klient (FR-AUTH-11). */
    public function update(UpdateProfileRequest $request): UserResource
    {
        return UserResource::make($this->accounts->updateProfile(
            $request->user(),
            $request->validated('firstName'),
            $request->validated('lastName'),
        ));
    }

    /** GET /api/me/export?format=json|pdf – plik z kopią danych (FR-AUTH-13). */
    public function export(ExportDataRequest $request): Response
    {
        $file = $this->accounts->export($request->user(), ExportFormat::from($request->validated('format')));

        return response($file['content'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
        ]);
    }

    /** DELETE /api/me – usunięcie konta po potwierdzeniu hasłem (FR-AUTH-14). */
    public function destroy(DeleteAccountRequest $request): JsonResponse
    {
        $this->accounts->deleteAccount($request->user(), $request->validated('password'));

        return response()->json(['message' => 'Konto zostało usunięte. Dane osobowe zostaną zanonimizowane w ciągu 24 godzin.']);
    }
}
