<?php

namespace App\Models;

use App\Enums\UserRole;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * D1 User (docs/spec/03-data-model.md). Hasło przechowywane wyłącznie jako skrót bcrypt w password_hash.
 *
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string $password_hash
 * @property UserRole $role
 * @property bool $is_active
 * @property CarbonImmutable|null $gdpr_consent_at
 * @property CarbonImmutable|null $email_verified_at
 * @property CarbonImmutable|null $anonymized_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public $timestamps = false;

    /** Nazwa kolumny hasła (zamiast domyślnego „password”). */
    protected $authPasswordName = 'password_hash';

    /** Brak kolumny remember_token: uwierzytelnianie wyłącznie tokenem (NFR-SKA-01). */
    protected $rememberTokenName = '';

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password_hash',
        'role',
        'is_active',
        'gdpr_consent_at',
        'email_verified_at',
        'anonymized_at',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'gdpr_consent_at' => 'immutable_datetime',
            'email_verified_at' => 'immutable_datetime',
            'anonymized_at' => 'immutable_datetime',
        ];
    }

    public function hasRole(UserRole ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** R1 */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** R14 */
    public function boxOfficeReports(): HasMany
    {
        return $this->hasMany(BoxOfficeReport::class, 'entered_by_id');
    }
}
