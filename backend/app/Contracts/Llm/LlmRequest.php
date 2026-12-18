<?php

namespace App\Contracts\Llm;

/**
 * zapytanie_do_AI (6.2): instrukcja_systemowa + aktualny_repertuar + 1{wiadomość_czatu}, bez danych osobowych (NFR-DAN-04).
 * Instrukcja systemowa jest stała i oddzielona od treści użytkownika (NFR-BEZ-10): tekst z czatu trafia wyłącznie do $messages.
 */
final readonly class LlmRequest
{
    /**
     * @param  list<array{title: string, genre: string, durationMin: int, rating: float, description: string, screenings: list<array{screeningId: int, startsAt: string, startsAtLocal: string, hallName: string, freeSeats: int}>}>  $repertoire
     * @param  list<array{role: 'user'|'assistant', text: string}>  $messages
     */
    public function __construct(
        public string $systemInstruction,
        public array $repertoire,
        public array $messages,
    ) {}
}
