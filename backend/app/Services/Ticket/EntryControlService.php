<?php

namespace App\Services\Ticket;

use App\Enums\OrderStatus;
use App\Enums\ScreeningStatus;
use App\Enums\TicketStatus;
use App\Enums\VerificationResult;
use App\Models\Screening;
use App\Models\Ticket;
use App\Support\CinemaClock;
use App\Support\TicketCodes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Proces 6.0 – kontrola wejścia (PSPEC 6.0: LISTA SEANSÓW, WERYFIKACJA – tablica decyzyjna 6.0; FR-TCK-09).
 * Weryfikacja jest dwuetapowa: verify tylko sprawdza, admit po potwierdzeniu zmienia bilet na Wykorzystany.
 */
class EntryControlService
{
    /**
     * LISTA SEANSÓW: seanse Zaplanowane z starts_at w bieżącym dniu wg czasu Europe/Warsaw (NFR-NIE-04).
     *
     * @return Collection<int, Screening>
     */
    public function todaysScreenings(): Collection
    {
        [$from, $to] = CinemaClock::todayRangeUtc();

        return Screening::query()
            ->with(['movie', 'hall'])
            ->where('status', ScreeningStatus::Scheduled->value)
            ->where('starts_at', '>=', $from)
            ->where('starts_at', '<', $to)
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
    }

    /** WERYFIKACJA bez zmiany stanu: Ważny – wpuść na salę / Już wykorzystany / Nieważny lub na inny seans. */
    public function verify(int $screeningId, string $code): VerificationOutcome
    {
        return $this->evaluate($screeningId, $code, admit: false);
    }

    /**
     * Potwierdzenie wejścia (A3): UPDATE … WHERE status = Aktywny. Jeśli nie zmieni żadnego wiersza, bilet został w tym czasie
     * zeskanowany na innym stanowisku, więc wynik to „Już wykorzystany” (A4) – podwójne wejście jest niemożliwe.
     */
    public function admit(int $screeningId, string $code): VerificationOutcome
    {
        return $this->evaluate($screeningId, $code, admit: true);
    }

    private function evaluate(int $screeningId, string $code, bool $admit): VerificationOutcome
    {
        $ticket = $this->find($code);

        // R1: brak biletu; R2: bilet na inny seans → „Nieważny lub na inny seans” (bez ujawniania danych cudzego biletu)
        if ($ticket === null || $ticket->reservation->screening_id !== $screeningId) {
            return new VerificationOutcome(VerificationResult::Invalid);
        }

        // R4: bilet już wykorzystany
        if ($ticket->status === TicketStatus::Used) {
            return new VerificationOutcome(VerificationResult::Used, $ticket, $ticket->scanned_at);
        }

        // R5: Wygasły lub Anulowany. Dodatkowo bilet Aktywny jest nieważny, gdy zamówienie nie jest Opłacone
        // albo seans już się zakończył (FR-TCK-02), nawet jeśli harmonogram jeszcze tego nie zapisał.
        $now = CarbonImmutable::now();
        if ($ticket->status !== TicketStatus::Active
            || $ticket->reservation->order->status !== OrderStatus::Paid
            || $ticket->reservation->screening->ends_at->lessThanOrEqualTo($now)) {
            return new VerificationOutcome(VerificationResult::Invalid);
        }

        // R3: bilet Aktywny na wybrany seans
        if (! $admit) {
            return new VerificationOutcome(VerificationResult::Valid, $ticket);
        }

        $updated = Ticket::whereKey($ticket->id)
            ->where('status', TicketStatus::Active->value)
            ->update(['status' => TicketStatus::Used->value, 'scanned_at' => $now]);

        $fresh = Ticket::with(TicketService::RELATIONS)->findOrFail($ticket->id);

        if ($updated === 1) {
            return new VerificationOutcome(VerificationResult::Valid, $fresh, $fresh->scanned_at);   // A2 + A3 (czas z bazy: zaokrąglony do sekundy)
        }

        // A4: ktoś był szybszy
        return new VerificationOutcome(VerificationResult::Used, $fresh, $fresh->scanned_at);
    }

    /** kod_biletu = [ticket_code | treść_kodu_QR]: kod wpisany ręcznie albo zawartość zeskanowanego QR (po skrócie SHA-256). */
    private function find(string $code): ?Ticket
    {
        $raw = trim($code);

        return Ticket::query()
            ->with(TicketService::RELATIONS)
            ->where(fn ($q) => $q
                ->where('ticket_code', TicketCodes::normalize($raw))
                ->orWhere('qr_code_hash', TicketCodes::hash($raw)))
            ->first();
    }
}
