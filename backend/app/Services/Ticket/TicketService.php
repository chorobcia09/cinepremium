<?php

namespace App\Services\Ticket;

use App\Contracts\PdfRenderer;
use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Exceptions\ApiException;
use App\Jobs\SendTicketsJob;
use App\Mail\TicketsMail;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\Screening;
use App\Models\Ticket;
use App\Models\TicketDelivery;
use App\Models\User;
use App\Support\CinemaClock;
use App\Support\PosterImage;
use App\Support\QrImage;
use App\Support\TicketCodes;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Proces 6.0 – bilety PDF (PSPEC 6.0: SYGNAŁ OPŁACENIA, WYSYŁKA, SYGNAŁ ANULOWANIA, ŻĄDANIE BILETÓW,
 * STATUS WYSYŁEK, PONOWNA WYSYŁKA, ZAKOŃCZENIE SEANSU; FR-TCK-01…08, FR-ADM-05, NFR-NIE-08).
 */
class TicketService
{
    public const NO_TICKETS = 'Zamówienie nie ma jeszcze biletów.';

    public const ORDER_NOT_FOUND = 'Zamówienie nie zostało znalezione.';

    /** Relacje potrzebne do prezentacji biletu (bez N+1). */
    public const RELATIONS = ['reservation.seat', 'reservation.order', 'reservation.screening.movie', 'reservation.screening.hall'];

    public function __construct(private readonly PdfRenderer $pdf) {}

    /**
     * SYGNAŁ OPŁACENIA: bilet Aktywny dla każdej rezerwacji, TicketDelivery Oczekująca i zadanie WYSYŁKA.
     * Idempotentne (NFR-ROZ-02): zamówienie z biletami nie dostaje ich drugi raz. Blokada wiersza Order
     * (zawsze jako pierwsza) rozstrzyga równoległe sygnały. Zwraca utworzoną wysyłkę albo null.
     */
    public function issueTickets(int $orderId): ?TicketDelivery
    {
        return DB::transaction(function () use ($orderId) {
            $order = Order::whereKey($orderId)->lockForUpdate()->first();
            if ($order === null || $order->status !== OrderStatus::Paid) {
                return null;
            }

            $hasTickets = Ticket::whereHas('reservation', fn ($q) => $q->where('order_id', $order->id))->exists();
            if ($hasTickets) {
                return null;
            }

            $reservations = Reservation::where('order_id', $order->id)
                ->where('status', ReservationStatus::Reserved)
                ->orderBy('id')
                ->get();

            foreach ($reservations as $reservation) {
                $code = $this->uniqueTicketCode();
                Ticket::create([
                    'reservation_id' => $reservation->id,
                    'ticket_code' => $code,
                    'qr_code_hash' => TicketCodes::hash(TicketCodes::qrContent($code)),
                    'status' => TicketStatus::Active,
                ]);
            }

            $delivery = TicketDelivery::create(['order_id' => $order->id, 'status' => DeliveryStatus::Pending, 'attempt_count' => 0]);
            SendTicketsJob::dispatch($delivery->id)->afterCommit();

            return $delivery;
        });
    }

    /** SYGNAŁ ANULOWANIA: bilety zamówienia o statusie Aktywny → Anulowany. */
    public function cancelTickets(int $orderId): int
    {
        return Ticket::where('status', TicketStatus::Active->value)
            ->whereIn('reservation_id', Reservation::where('order_id', $orderId)->select('id'))
            ->update(['status' => TicketStatus::Cancelled->value]);
    }

    /** ZAKOŃCZENIE SEANSU: bilety Aktywny seansów z ends_at ≤ teraz → Wygasły (FR-TCK-02). */
    public function expireFinished(): int
    {
        return Ticket::where('status', TicketStatus::Active->value)
            ->whereIn('reservation_id', Reservation::whereIn(
                'screening_id',
                Screening::where('ends_at', '<=', CarbonImmutable::now())->select('id'),
            )->select('id'))
            ->update(['status' => TicketStatus::Expired->value]);
    }

    /**
     * Zabezpieczenie: opłacone zamówienia na jeszcze trwające lub przyszłe seanse bez biletów (np. po utracie sygnału).
     *
     * @return int liczba zamówień, którym wystawiono bilety
     */
    public function issueMissing(): int
    {
        $ids = Order::where('status', OrderStatus::Paid->value)
            ->whereDoesntHave('tickets')
            ->whereHas('screening', fn ($q) => $q->where('ends_at', '>', CarbonImmutable::now()))
            ->orderBy('id')
            ->pluck('id');

        $issued = 0;
        foreach ($ids as $id) {
            $issued += $this->issueTickets($id) !== null ? 1 : 0;
        }

        return $issued;
    }

    /**
     * WYSYŁKA(delivery) – zadanie kolejki: PDF + e-mail; przyjęcie wiadomości → Wysłana; inaczej ponowienie po 1, 5, 15 min
     * (łącznie najwyżej 4 próby), potem Błąd; bilety pozostają Aktywne (NFR-NIE-08).
     */
    public function deliver(int $deliveryId): void
    {
        $prepared = DB::transaction(function () use ($deliveryId) {
            $delivery = TicketDelivery::whereKey($deliveryId)->lockForUpdate()->first();
            if ($delivery === null || $delivery->status !== DeliveryStatus::Pending || $delivery->attempt_count >= TicketDelivery::MAX_ATTEMPTS) {
                return null;
            }

            $delivery->attempt_count++;
            $delivery->next_attempt_at = null;
            $delivery->save();

            return [$delivery->order_id, $delivery->attempt_count];
        });

        if ($prepared === null) {
            return;
        }
        [$orderId, $attempt] = $prepared;

        try {
            $this->sendEmail($orderId);
        } catch (UndeliverableTicketsException $e) {
            $this->finish($deliveryId, DeliveryStatus::Error, 'no_recipient');

            return;
        } catch (Throwable $e) {
            report($e);
            $this->scheduleRetryOrFail($deliveryId, $attempt, $this->errorCode($e));

            return;
        }

        $this->finish($deliveryId, DeliveryStatus::Sent, null, CarbonImmutable::now());
    }

    /**
     * ŻĄDANIE BILETÓW "pobranie": PDF ze wszystkimi biletami zamówienia. Klient tylko własne, Administrator dowolne (NFR-BEZ-07).
     *
     * @return array{content: string, filename: string}
     */
    public function pdfFor(User $actor, int $orderId): array
    {
        $order = $this->authorizedOrder($actor, $orderId);
        $this->assertHasTickets($order);

        return ['content' => $this->buildPdf($order), 'filename' => 'bilety-'.$order->order_number.'.pdf'];
    }

    /** ŻĄDANIE BILETÓW "ponowna_wysyłka" / PONOWNA WYSYŁKA: nowa TicketDelivery i zadanie WYSYŁKA (FR-TCK-08, FR-ADM-05). */
    public function requestResend(User $actor, int $orderId): TicketDelivery
    {
        $order = $this->authorizedOrder($actor, $orderId);
        $this->assertHasTickets($order);

        $delivery = TicketDelivery::create(['order_id' => $order->id, 'status' => DeliveryStatus::Pending, 'attempt_count' => 0]);
        SendTicketsJob::dispatch($delivery->id);

        return $delivery;
    }

    /**
     * FR-TCK-01…05: lista biletów klienta. active – Aktywne, opłacone zamówienie i seans niezakończony, rosnąco wg startu seansu
     * (FR-TCK-04); history – zakończone seanse i bilety wykorzystane, wygasłe lub anulowane, od najnowszych (FR-TCK-05).
     */
    public function listTickets(User $user, string $scope, int $perPage): LengthAwarePaginator
    {
        $now = CarbonImmutable::now();

        $query = Ticket::query()
            ->select('tickets.*')
            ->join('reservations', 'reservations.id', '=', 'tickets.reservation_id')
            ->join('screenings', 'screenings.id', '=', 'reservations.screening_id')
            ->join('orders', 'orders.id', '=', 'reservations.order_id')
            ->where('orders.user_id', $user->id)
            ->with(self::RELATIONS);

        if ($scope === 'history') {
            $query->where(fn ($q) => $q
                ->where('tickets.status', '!=', TicketStatus::Active->value)
                ->orWhere('screenings.ends_at', '<=', $now)
                ->orWhere('orders.status', '!=', OrderStatus::Paid->value))
                ->orderByDesc('screenings.starts_at')->orderByDesc('tickets.id');
        } else {
            $query->where('tickets.status', TicketStatus::Active->value)
                ->where('orders.status', OrderStatus::Paid->value)
                ->where('screenings.ends_at', '>', $now)
                ->orderBy('screenings.starts_at')->orderBy('tickets.id');
        }

        return $query->paginate($perPage);
    }

    /**
     * STATUS WYSYŁEK (Administrator): order_number i wszystkie TicketDelivery każdego zamówienia z biletami.
     */
    public function deliveryStatuses(?DeliveryStatus $status, int $perPage): LengthAwarePaginator
    {
        return Order::query()
            ->whereHas('tickets')
            ->when($status !== null, fn ($q) => $q->whereHas('ticketDeliveries', fn ($d) => $d->where('status', $status->value)))
            ->with(['ticketDeliveries' => fn ($q) => $q->orderBy('id')])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /** Dane bilet_PDF dla widoku PDF i e-maila (czas lokalny kina, NFR-NIE-04). */
    public function documentData(Order $order): array
    {
        $order->load(['screening.movie', 'screening.hall', 'reservations.seat', 'reservations.ticket']);
        $timezone = CinemaClock::timezone();
        $screening = $order->screening;

        // obrazy tylko dla sterownika z pełnym układem (QR jako SVG, plakat pobrany raz na zamówienie)
        $withImages = config('services.pdf.driver') === 'dompdf';
        $poster = $withImages ? PosterImage::dataUri($screening->movie->poster_url) : null;

        $tickets = $order->reservations
            ->filter(fn (Reservation $r) => $r->ticket !== null)
            ->sortBy(fn (Reservation $r) => [$r->seat->grid_row, $r->seat->grid_column])
            ->map(fn (Reservation $r) => [
                'ticketCode' => $r->ticket->ticket_code,
                'qrContent' => TicketCodes::qrContent($r->ticket->ticket_code),
                'qrImage' => $withImages ? QrImage::svgDataUri(TicketCodes::qrContent($r->ticket->ticket_code)) : null,
                'posterImage' => $poster,
                'isActive' => $r->ticket->status === TicketStatus::Active,
                'statusLabel' => $r->ticket->status->label(),
                'movieTitle' => $screening->movie->title,
                'posterUrl' => $screening->movie->poster_url,
                'durationMin' => $screening->movie->duration_min,
                'hallName' => $screening->hall->name,
                'startsAt' => $screening->starts_at->setTimezone($timezone)->format('d.m.Y H:i'),
                'endsAt' => $screening->ends_at->setTimezone($timezone)->format('d.m.Y H:i'),
                'rowLabel' => $r->seat->row_label,
                'seatNumber' => $r->seat->seat_number,
                'zone' => $r->seat->zone_code->label(),
            ])
            ->values()
            ->all();

        return ['orderNumber' => $order->order_number, 'tickets' => $tickets];
    }

    private function sendEmail(int $orderId): void
    {
        $order = Order::with('user')->findOrFail($orderId);
        $user = $order->user;
        if ($user->anonymized_at !== null || ! $user->is_active) {
            throw new UndeliverableTicketsException('Konto odbiorcy jest nieaktywne lub zanonimizowane.');
        }

        $data = $this->documentData($order);
        $pdf = $this->pdf->renderView('pdf.tickets', $data);
        if ($data['tickets'] === []) {
            throw new UndeliverableTicketsException('Zamówienie nie ma biletów do wysłania.');
        }
        $first = $data['tickets'][0];

        Mail::to($user->email)->send(new TicketsMail(
            $user->first_name,
            $order->order_number,
            $first['movieTitle'],
            $first['startsAt'],
            $first['hallName'],
            array_map(fn (array $t) => ['rowLabel' => $t['rowLabel'], 'seatNumber' => $t['seatNumber'], 'zone' => $t['zone']], $data['tickets']),
            $pdf,
        ));
    }

    private function buildPdf(Order $order): string
    {
        return $this->pdf->renderView('pdf.tickets', $this->documentData($order));
    }

    private function scheduleRetryOrFail(int $deliveryId, int $attempt, string $errorCode): void
    {
        if ($attempt >= TicketDelivery::MAX_ATTEMPTS) {
            $this->finish($deliveryId, DeliveryStatus::Error, $errorCode);

            return;
        }

        $at = CarbonImmutable::now()->addMinutes(TicketDelivery::RETRY_DELAYS_MINUTES[$attempt]);
        TicketDelivery::whereKey($deliveryId)->update(['next_attempt_at' => $at, 'error_code' => $errorCode]);
        SendTicketsJob::dispatch($deliveryId)->delay($at);
    }

    private function finish(int $deliveryId, DeliveryStatus $status, ?string $errorCode, ?CarbonImmutable $sentAt = null): void
    {
        TicketDelivery::whereKey($deliveryId)->update([
            'status' => $status->value,
            'error_code' => $errorCode,
            'sent_at' => $sentAt,
            'next_attempt_at' => null,
        ]);
    }

    private function errorCode(Throwable $e): string
    {
        return mb_substr(class_basename($e), 0, 50);
    }

    private function authorizedOrder(User $actor, int $orderId): Order
    {
        $order = Order::find($orderId) ?? throw ApiException::notFound(self::ORDER_NOT_FOUND);
        if ($actor->role === UserRole::Client && $order->user_id !== $actor->id) {
            throw ApiException::forbidden();   // NFR-BEZ-07
        }

        return $order;
    }

    private function assertHasTickets(Order $order): void
    {
        if (! Ticket::whereHas('reservation', fn ($q) => $q->where('order_id', $order->id))->exists()) {
            throw ApiException::conflict(self::NO_TICKETS);
        }
    }

    private function uniqueTicketCode(): string
    {
        do {
            $code = TicketCodes::generate();
        } while (Ticket::where('ticket_code', $code)->exists());

        return $code;
    }
}
