<?php

namespace App\Services\Catalog;

use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Enums\ScreeningStatus;
use App\Exceptions\ApiException;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Order;
use App\Models\Screening;
use App\Services\Payment\RefundService;
use App\Support\CinemaClock;
use App\Support\Database;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Proces 2.0 – seanse w panelu Administratora (PSPEC 2.0: zapis seansu, odwołanie seansu; FR-ADM-04, Z13).
 * Seans i jego rezerwacje są blokowane do zapisu; składanie zamówień blokuje seans do odczytu,
 * więc edycja i odwołanie nie rozmijają się z równoległym zakupem.
 */
class ScreeningAdminService
{
    public const NOT_FOUND = 'Seans nie został znaleziony';

    public const OVERLAP = 'W tej sali w wybranym czasie jest już inny seans (między seansami wymagana jest przerwa techniczna co najmniej 15 minut).';

    public const LOCKED_BY_RESERVATIONS = 'Zmiana sali, filmu lub godziny seansu, na który są rezerwacje, jest zablokowana.';

    public const CANCELLED = 'Seans jest odwołany.';

    /** Przerwa techniczna między seansami w tej samej sali (minuty). */
    public const TECHNICAL_BREAK_MINUTES = 15;

    public function __construct(private readonly RefundService $refunds) {}

    /**
     * @param  array{from?: string, to?: string, hallId?: int, movieId?: int, status?: string}  $filters
     */
    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->query()
            ->when(isset($filters['from']), fn (Builder $q) => $q->where('screenings.starts_at', '>=', CinemaClock::parseUtc($filters['from'])))
            ->when(isset($filters['to']), fn (Builder $q) => $q->where('screenings.starts_at', '<', CinemaClock::parseUtc($filters['to'])))
            ->when(isset($filters['hallId']), fn (Builder $q) => $q->where('screenings.hall_id', $filters['hallId']))
            ->when(isset($filters['movieId']), fn (Builder $q) => $q->where('screenings.movie_id', $filters['movieId']))
            ->when(isset($filters['status']), fn (Builder $q) => $q->where('screenings.status', $filters['status']))
            ->orderBy('screenings.starts_at')
            ->orderBy('screenings.id')
            ->paginate($perPage);
    }

    public function find(int $screeningId): Screening
    {
        return $this->query()->find($screeningId) ?? throw ApiException::notFound(self::NOT_FOUND);
    }

    /**
     * Nowy seans. Koniec domyślnie = początek + czas trwania filmu.
     *
     * @param  array{movieId: int, hallId: int, startsAt: string, endsAt?: ?string}  $data
     */
    public function create(array $data): Screening
    {
        $startsAt = CinemaClock::parseUtc($data['startsAt']);

        $id = $this->guarded(fn () => DB::transaction(function () use ($data, $startsAt) {
            $movie = $this->lockedActiveMovie($data['movieId']);
            $this->lockHalls([$data['hallId']]);
            $endsAt = isset($data['endsAt']) ? CinemaClock::parseUtc($data['endsAt']) : $startsAt->addMinutes($movie->duration_min);

            if ($startsAt->lessThanOrEqualTo(CarbonImmutable::now())) {
                throw ApiException::unprocessable('Seans musi zaczynać się w przyszłości.', ['startsAt' => ['Seans musi zaczynać się w przyszłości.']]);
            }
            $this->assertTimesAndNoOverlap($data['hallId'], $startsAt, $endsAt, null);

            return Screening::create([
                'movie_id' => $movie->id,
                'hall_id' => $data['hallId'],
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => ScreeningStatus::Scheduled,
            ])->id;
        }, 3));

        return $this->find($id);
    }

    /**
     * Edycja seansu. Zmiana sali, filmu lub godziny jest zablokowana, gdy seans ma rezerwacje Zarezerwowane (PSPEC 2.0, FR-ADM-04).
     * Przesunięcie początku bez podania końca zachowuje czas trwania seansu.
     *
     * @param  array{movieId?: int, hallId?: int, startsAt?: string, endsAt?: ?string}  $data
     */
    public function update(int $screeningId, array $data): Screening
    {
        $this->find($screeningId);

        $this->guarded(fn () => DB::transaction(function () use ($screeningId, $data) {
            $screening = Screening::whereKey($screeningId)->lockForUpdate()->firstOrFail();
            if ($screening->status === ScreeningStatus::Cancelled) {
                throw ApiException::conflict(self::CANCELLED.' Nie można go edytować.');
            }

            $movieId = $data['movieId'] ?? $screening->movie_id;
            $hallId = $data['hallId'] ?? $screening->hall_id;
            $startsAt = isset($data['startsAt']) ? CinemaClock::parseUtc($data['startsAt']) : $screening->starts_at;
            $endsAt = match (true) {
                isset($data['endsAt']) => CinemaClock::parseUtc($data['endsAt']),
                isset($data['startsAt']) => $startsAt->addSeconds($screening->starts_at->diffInSeconds($screening->ends_at)),
                default => $screening->ends_at,
            };

            $changed = $movieId !== $screening->movie_id || $hallId !== $screening->hall_id
                || ! $startsAt->equalTo($screening->starts_at) || ! $endsAt->equalTo($screening->ends_at);
            if (! $changed) {
                return;
            }

            if ($screening->reservations()->where('status', ReservationStatus::Reserved->value)->exists()) {
                throw ApiException::conflict(self::LOCKED_BY_RESERVATIONS);
            }
            if ($movieId !== $screening->movie_id) {
                $this->lockedActiveMovie($movieId);
            }
            $this->lockHalls([$screening->hall_id, $hallId]);
            if (! $startsAt->equalTo($screening->starts_at) && $startsAt->lessThanOrEqualTo(CarbonImmutable::now())) {
                throw ApiException::unprocessable('Seans musi zaczynać się w przyszłości.', ['startsAt' => ['Seans musi zaczynać się w przyszłości.']]);
            }
            $this->assertTimesAndNoOverlap($hallId, $startsAt, $endsAt, $screening->id);

            $screening->update(['movie_id' => $movieId, 'hall_id' => $hallId, 'starts_at' => $startsAt, 'ends_at' => $endsAt]);
        }, 3));

        return $this->find($screeningId);
    }

    /**
     * Odwołanie seansu (FR-ADM-04). Z aktywnymi zamówieniami (Oczekujące lub Opłacone) wymaga potwierdzenia.
     * Po ustawieniu statusu Odwołany proces 5.4 anuluje zamówienia, zleca zwroty i wysyła e-maile klientom.
     *
     * @return array{screening: Screening, ordersCancelled: int, refundsOrdered: int}
     */
    public function cancel(int $screeningId, bool $confirmed): array
    {
        $this->find($screeningId);

        $active = $this->activeOrderCount($screeningId);
        if ($active > 0 && ! $confirmed) {
            $message = "Odwołanie seansu z aktywnymi zamówieniami ({$active}) wymaga potwierdzenia.";
            throw ApiException::unprocessable($message, ['confirm' => [$message]]);
        }

        $screening = DB::transaction(function () use ($screeningId) {
            $screening = Screening::whereKey($screeningId)->lockForUpdate()->firstOrFail();
            if ($screening->status === ScreeningStatus::Cancelled) {
                throw ApiException::conflict('Seans jest już odwołany.');
            }
            $screening->update(['status' => ScreeningStatus::Cancelled]);

            return $screening;
        });

        $result = $this->refunds->handleScreeningCancelled($screening);   // F12 → 5.4

        return [
            'screening' => $this->find($screeningId),
            'ordersCancelled' => $result['cancelled'],
            'refundsOrdered' => $result['refunded'],
        ];
    }

    /** Zamówienia Oczekujące lub Opłacone na seans. */
    public function activeOrderCount(int $screeningId): int
    {
        return Order::where('screening_id', $screeningId)
            ->whereIn('status', [OrderStatus::PendingPayment->value, OrderStatus::Paid->value])
            ->count();
    }

    /** @return Builder<Screening> */
    private function query(): Builder
    {
        return Screening::query()
            ->with(['movie', 'hall'])
            ->withCount([
                'reservations as reserved_seat_count' => fn ($q) => $q->where('status', ReservationStatus::Reserved->value),
                'orders as active_order_count' => fn ($q) => $q->whereIn('status', [OrderStatus::PendingPayment->value, OrderStatus::Paid->value]),
            ]);
    }

    /**
     * Szereguje zapisy seansów w tej samej sali. Bez tego dwa równoległe wstawienia kolidujących seansów potrafią
     * się wzajemnie zakleszczyć przy sprawdzaniu ograniczenia EXCLUDE (SQLSTATE 40P01, błąd 500). Sale blokujemy
     * w stałej kolejności (rosnąco wg id), a po uzyskaniu blokady kontrola kolizji widzi już zatwierdzone seanse.
     *
     * @param  list<int>  $hallIds
     */
    private function lockHalls(array $hallIds): void
    {
        $ids = array_values(array_unique($hallIds));
        sort($ids);

        $locked = Hall::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
        if ($locked->count() !== count($ids)) {
            throw (new ModelNotFoundException)->setModel(Hall::class, $ids);
        }
    }

    /** Film aktywny, zablokowany współdzielnie (usunięcie filmu blokuje go do zapisu). */
    private function lockedActiveMovie(int $movieId): Movie
    {
        $movie = Movie::whereKey($movieId)->sharedLock()->firstOrFail();
        if (! $movie->is_active) {
            throw ApiException::unprocessable('Film jest zarchiwizowany.', ['movieId' => ['Film jest zarchiwizowany.']]);
        }

        return $movie;
    }

    /** starts_at < ends_at i brak nakładania z innym Zaplanowanym seansem sali wraz z przerwą 15 min (PSPEC 2.0, Z13). */
    private function assertTimesAndNoOverlap(int $hallId, CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?int $ignoreId): void
    {
        if ($startsAt->greaterThanOrEqualTo($endsAt)) {
            throw ApiException::unprocessable('Koniec seansu musi być późniejszy niż początek.', ['endsAt' => ['Koniec seansu musi być późniejszy niż początek.']]);
        }

        $overlaps = Screening::where('hall_id', $hallId)
            ->where('status', ScreeningStatus::Scheduled->value)
            ->when($ignoreId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
            ->where('starts_at', '<', $endsAt->addMinutes(self::TECHNICAL_BREAK_MINUTES))
            ->whereRaw("ends_at + interval '".self::TECHNICAL_BREAK_MINUTES." minutes' > ?", [$startsAt])
            ->exists();

        if ($overlaps) {
            throw ApiException::unprocessable(self::OVERLAP, ['startsAt' => [self::OVERLAP]]);
        }
    }

    /** Wyścig z innym zapisem seansu wyłapuje ograniczenie EXCLUDE w bazie (screenings_no_overlap). */
    private function guarded(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (Throwable $e) {
            if (Database::isExclusionViolation($e, 'screenings_no_overlap')) {
                throw ApiException::unprocessable(self::OVERLAP, ['startsAt' => [self::OVERLAP]]);
            }
            throw $e;
        }
    }
}
