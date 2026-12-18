<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStaffRequest;
use App\Http\Resources\UserResource;
use App\Services\Account\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Proces 1.0 – konta personelu (tylko Administrator; FR-ADM-06, NFR-BEZ-07). */
class AdminStaffController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    /** GET /api/admin/staff?role=entry_staff|admin&active=true|false */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'role' => ['nullable', Rule::in([UserRole::EntryStaff->value, UserRole::Admin->value])],
            'active' => ['nullable', 'in:true,false,1,0'],   // query string: tekst, nie wartość logiczna JSON
        ]);

        return UserResource::collection($this->accounts->listStaff(
            isset($data['role']) ? UserRole::from($data['role']) : null,
            isset($data['active']) ? filter_var($data['active'], FILTER_VALIDATE_BOOLEAN) : null,
        ));
    }

    /** POST /api/admin/staff – 201 konto Obsługi wejścia lub Administratora z hasłem początkowym. */
    public function store(StoreStaffRequest $request): JsonResponse
    {
        return UserResource::make($this->accounts->createStaff($request->validated()))->response()->setStatusCode(201);
    }

    /** POST /api/admin/staff/{id}/deactivate – dezaktywacja i unieważnienie tokenów; 409 własne konto, ostatni administrator, konto klienta. */
    public function deactivate(Request $request, int $user): UserResource
    {
        return UserResource::make($this->accounts->deactivateStaff($request->user(), $user));
    }
}
