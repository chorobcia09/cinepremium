<?php

namespace App\Services\Account;

use App\Contracts\PdfRenderer;
use App\Enums\ExportFormat;
use App\Enums\UserRole;
use App\Events\ClientRegistered;
use App\Exceptions\ApiException;
use App\Mail\ResetPasswordMail;
use App\Mail\VerifyEmailMail;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;

/**
 * Proces 1.0 – konta i prawa RODO (PSPEC 1.0; FR-AUTH-01…15).
 */
class AccountService
{
    public const INVALID_CREDENTIALS = 'Niepoprawne dane logowania.';   // FR-AUTH-08

    public const LOGGED_OUT = 'Pomyślnie wylogowano';                   // FR-AUTH-09

    public const TOKEN_TTL_HOURS = 24;                                    // NFR-BEZ-03

    public const RESET_TOKEN_TTL_MINUTES = 60;

    public const INVALID_TOKEN = 'Link jest nieprawidłowy lub został już wykorzystany.';

    public function __construct(private readonly PdfRenderer $pdf) {}

    /**
     * REJESTRACJA: konto Klienta ze zgodą RODO, link potwierdzenia e-mail, automatyczne zalogowanie (FR-AUTH-06).
     *
     * @param  array{firstName: string, lastName: string, email: string, password: string}  $data
     * @return array{user: User, token: NewAccessToken}
     */
    public function register(array $data): array
    {
        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'first_name' => $data['firstName'],
                'last_name' => $data['lastName'],
                'email' => self::normalizeEmail($data['email']),
                'password_hash' => $data['password'],   // cast „hashed” → bcrypt (NFR-BEZ-02)
                'role' => UserRole::Client,
                'is_active' => true,
                'gdpr_consent_at' => CarbonImmutable::now(), // akceptacja Regulaminu i Polityki (FR-AUTH-01)
            ]);
            $this->sendVerificationEmail($user);

            return $user;
        });

        ClientRegistered::dispatch($user);

        return ['user' => $user, 'token' => $this->issueToken($user)];
    }

    /**
     * LOGOWANIE: wszystkie role e-mailem i hasłem (FR-AUTH-07); ogólny komunikat przy błędzie (FR-AUTH-08).
     * Limit 5 prób na minutę z adresu IP realizuje limiter „login” (NFR-BEZ-09).
     *
     * @return array{user: User, token: NewAccessToken}
     */
    public function login(string $email, string $password): array
    {
        $user = User::where('email', self::normalizeEmail($email))->first();

        if ($user === null || ! $user->is_active || ! Hash::check($password, $user->password_hash)) {
            throw new ApiException(401, self::INVALID_CREDENTIALS);
        }

        return ['user' => $user, 'token' => $this->issueToken($user)];
    }

    /** WYLOGOWANIE: unieważnienie bieżącego tokenu (FR-AUTH-09, NFR-BEZ-03). */
    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }

    /** RESET HASŁA: ta sama odpowiedź niezależnie od wyniku (FR-AUTH-12). */
    public function requestPasswordReset(string $email): void
    {
        $user = User::where('email', self::normalizeEmail($email))->where('is_active', true)->first();
        if ($user === null) {
            return;
        }

        $token = Str::random(64);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => self::hashToken($token), 'created_at' => CarbonImmutable::now()],
        );

        Mail::to($user->email)->send(new ResetPasswordMail(
            $user->first_name,
            self::frontendUrl('/reset-password', $token),
            self::RESET_TOKEN_TTL_MINUTES,
        ));
    }

    /** NOWE HASŁO: jednorazowy token; po zmianie unieważnia token i wszystkie sesje (NFR-BEZ-03). */
    public function resetPassword(string $token, string $password): void
    {
        DB::transaction(function () use ($token, $password) {
            $row = DB::table('password_reset_tokens')->where('token', self::hashToken($token))->lockForUpdate()->first();
            $expired = $row !== null && CarbonImmutable::parse($row->created_at)->addMinutes(self::RESET_TOKEN_TTL_MINUTES)->isPast();
            $user = $row === null ? null : User::where('email', $row->email)->where('is_active', true)->first();

            if ($row === null || $expired || $user === null) {
                throw ApiException::unprocessable(self::INVALID_TOKEN, ['token' => [self::INVALID_TOKEN]]);
            }

            $user->password_hash = $password;
            $user->save();
            DB::table('password_reset_tokens')->where('email', $row->email)->delete();
            $user->tokens()->delete();
        });
    }

    /** POTWIERDZENIE E-MAILA: token nieznany lub użyty → 422 (FR-AUTH-15). */
    public function verifyEmail(string $token): User
    {
        return DB::transaction(function () use ($token) {
            $row = DB::table('email_verification_tokens')->where('token_hash', self::hashToken($token))->lockForUpdate()->first();
            if ($row === null) {
                throw ApiException::unprocessable(self::INVALID_TOKEN, ['token' => [self::INVALID_TOKEN]]);
            }

            $user = User::findOrFail($row->user_id);
            $user->email_verified_at = CarbonImmutable::now();
            $user->save();
            DB::table('email_verification_tokens')->where('user_id', $user->id)->delete();

            return $user;
        });
    }

    /** EDYCJA KONTA: imię i nazwisko własnego konta Klienta (FR-AUTH-11). */
    public function updateProfile(User $user, string $firstName, string $lastName): User
    {
        $user->fill(['first_name' => $firstName, 'last_name' => $lastName])->save();

        return $user;
    }

    /**
     * EKSPORT: kopia_danych = User + 0{pozycja_zamówienia} w formacie JSON lub PDF (FR-AUTH-13).
     *
     * @return array{content: string, mime: string, filename: string}
     */
    public function export(User $user, ExportFormat $format): array
    {
        $data = $this->personalData($user);
        $filename = 'cinepremium-dane-'.$user->id.'-'.CarbonImmutable::now()->format('Ymd');

        return match ($format) {
            ExportFormat::Json => [
                'content' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'mime' => 'application/json',
                'filename' => $filename.'.json',
            ],
            ExportFormat::Pdf => [
                'content' => $this->pdf->renderView('pdf.personal-data', ['data' => $data]),
                'mime' => 'application/pdf',
                'filename' => $filename.'.pdf',
            ],
        };
    }

    /**
     * USUNIĘCIE KONTA: hasło → natychmiastowa dezaktywacja i unieważnienie tokenów;
     * anonimizację w ≤ 24 h wykonuje harmonogram (anonymizeDeletedAccounts, FR-AUTH-14).
     */
    public function deleteAccount(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password_hash)) {
            throw new ApiException(401, 'Niepoprawne hasło.');
        }

        DB::transaction(function () use ($user) {
            $user->is_active = false;
            $user->save();
            $user->tokens()->delete();
        });
    }

    /**
     * Harmonogram: anonimizacja kont Klientów usuniętych na życzenie (Z11, NFR-DAN-03).
     * Klient staje się nieaktywny wyłącznie przez usunięcie konta; dezaktywacja personelu (FR-ADM-06) nie anonimizuje.
     */
    public function anonymizeDeletedAccounts(): int
    {
        $count = 0;
        User::query()
            ->where('role', UserRole::Client)
            ->where('is_active', false)
            ->whereNull('anonymized_at')
            ->each(function (User $user) use (&$count) {
                $this->anonymize($user);
                $count++;
            });

        return $count;
    }

    /**
     * Harmonogram: anonimizacja danych rozliczeniowych po okresie przechowywania (NFR-DAN-05, 5 lat, wymóg podatkowy).
     * Dotyczy Klientów, których ostatnie zamówienie jest starsze niż okres przechowywania. Konto zostaje wtedy
     * dezaktywowane, a historia zamówień i płatności pozostaje bez danych osobowych (Z11).
     */
    public function anonymizeExpiredBillingData(): int
    {
        $threshold = CarbonImmutable::now()->subYears((int) config('app.billing_retention_years'));
        $count = 0;
        User::query()
            ->where('role', UserRole::Client)
            ->whereNull('anonymized_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('orders')->whereColumn('orders.user_id', 'users.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('orders')->whereColumn('orders.user_id', 'users.id')->where('orders.created_at', '>=', $threshold))
            ->each(function (User $user) use (&$count) {
                DB::transaction(function () use ($user) {
                    $user->forceFill(['is_active' => false])->save();
                    $user->tokens()->delete();
                    $this->anonymize($user);
                });
                $count++;
            });

        return $count;
    }

    /** Z11: rekord User zostaje, a dane osobowe są zastępowane (unikalny e-mail), tokeny jednorazowe usunięte. */
    private function anonymize(User $user): void
    {
        DB::transaction(function () use ($user) {
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            DB::table('email_verification_tokens')->where('user_id', $user->id)->delete();
            $user->forceFill([
                'first_name' => 'Anonim',
                'last_name' => 'Anonim',
                'email' => "anon-{$user->id}@anonim.invalid",
                'anonymized_at' => CarbonImmutable::now(),
            ])->save();
        });
    }

    /**
     * KONTO PERSONELU – lista kont Obsługi wejścia i Administratorów, także dezaktywowanych (FR-ADM-06).
     *
     * @return Collection<int, User>
     */
    public function listStaff(?UserRole $role, ?bool $active): Collection
    {
        return User::query()
            ->where('role', '!=', UserRole::Client->value)
            ->when($role !== null, fn ($q) => $q->where('role', $role->value))
            ->when($active !== null, fn ($q) => $q->where('is_active', $active))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get();
    }

    /**
     * KONTO PERSONELU „utworzenie”: walidacja jak przy rejestracji (w żądaniu), role ∈ {Obsługa_wejścia, Administrator},
     * gdpr_consent_at = NULL (PSPEC 1.0, FR-ADM-06). Hasło początkowe pozwala się zalogować; zmiana hasła: reset (FR-AUTH-12).
     *
     * @param  array{firstName: string, lastName: string, email: string, password: string, role: string}  $data
     */
    public function createStaff(array $data): User
    {
        return User::create([
            'first_name' => $data['firstName'],
            'last_name' => $data['lastName'],
            'email' => self::normalizeEmail($data['email']),
            'password_hash' => $data['password'],
            'role' => UserRole::from($data['role']),
            'is_active' => true,
            'gdpr_consent_at' => null,
        ]);
    }

    /**
     * KONTO PERSONELU „dezaktywacja”: is_active = false i unieważnienie tokenów użytkownika.
     * Zabezpieczenia spoza dokumentacji: nie wolno dezaktywować własnego konta ani ostatniego aktywnego Administratora.
     */
    public function deactivateStaff(User $actor, int $userId): User
    {
        $target = User::find($userId) ?? throw ApiException::notFound('Konto nie zostało znalezione.');
        if ($target->role === UserRole::Client) {
            throw ApiException::conflict('To nie jest konto personelu.');
        }
        if ($target->id === $actor->id) {
            throw ApiException::conflict('Nie możesz dezaktywować własnego konta.');
        }

        DB::transaction(function () use ($target) {
            // Blokada aktywnych administratorów rozstrzyga równoczesne dezaktywacje.
            $admins = User::where('role', UserRole::Admin->value)->where('is_active', true)->lockForUpdate()->pluck('id');
            if ($target->role === UserRole::Admin && $target->is_active && $admins->reject(fn ($id) => $id === $target->id)->isEmpty()) {
                throw ApiException::conflict('Nie można dezaktywować ostatniego aktywnego administratora.');
            }

            $target->is_active = false;
            $target->save();
            $target->tokens()->delete();
        });

        return $target;
    }

    /** @return array<string, mixed> */
    private function personalData(User $user): array
    {
        $orders = Order::query()
            ->with(['screening.movie', 'screening.hall', 'reservations.seat', 'payments.refund'])
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get();

        return [
            'generatedAt' => CarbonImmutable::now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'user' => [
                'firstName' => $user->first_name,
                'lastName' => $user->last_name,
                'email' => $user->email,
                'role' => $user->role->label(),
                'gdprConsentAt' => $user->gdpr_consent_at?->utc()->format('Y-m-d\TH:i:s\Z'),
                'emailVerifiedAt' => $user->email_verified_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            ],
            'orders' => $orders->map(fn (Order $order) => [
                'orderNumber' => $order->order_number,
                'status' => $order->status->label(),
                'createdAt' => $order->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
                'movieTitle' => $order->screening->movie->title,
                'hallName' => $order->screening->hall->name,
                'startsAt' => $order->screening->starts_at->utc()->format('Y-m-d\TH:i:s\Z'),
                'amountPln' => $order->totalAmount(),
                'seats' => $order->reservations->map(fn ($r) => [
                    'rowLabel' => $r->seat->row_label,
                    'seatNumber' => $r->seat->seat_number,
                    'zone' => $r->seat->zone_code->label(),
                    'unitPricePln' => $r->unit_price_pln,
                ])->values()->all(),
                'refunds' => $order->payments->pluck('refund')->filter()->map(fn ($refund) => [
                    'status' => $refund->status->label(),
                    'reason' => $refund->reason->label(),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    private function issueToken(User $user): NewAccessToken
    {
        return $user->createToken('api', ['*'], CarbonImmutable::now()->addHours(self::TOKEN_TTL_HOURS));
    }

    private function sendVerificationEmail(User $user): void
    {
        $token = Str::random(64);
        DB::table('email_verification_tokens')->updateOrInsert(
            ['user_id' => $user->id],
            ['token_hash' => self::hashToken($token), 'created_at' => CarbonImmutable::now()],
        );

        Mail::to($user->email)->send(new VerifyEmailMail($user->first_name, self::frontendUrl('/verify-email', $token)));
    }

    public static function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    private static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private static function frontendUrl(string $path, string $token): string
    {
        return rtrim((string) config('services.frontend_url'), '/').$path.'?token='.urlencode($token);
    }
}
