<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Laravel\Sanctum\NewAccessToken;

/**
 * token_sesji (6.2): token Bearer ważny 24 h (NFR-BEZ-03) wraz z danymi konta.
 *
 * @property array{user: User, token: NewAccessToken} $resource
 */
class AuthTokenResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'accessToken' => $this->resource['token']->plainTextToken,
            'tokenType' => 'Bearer',
            'expiresAt' => Formats::dateTime($this->resource['token']->accessToken->expires_at),
            'user' => UserResource::make($this->resource['user']),
        ];
    }
}
