<?php

/*
| Doradca filmowy AI (proces 3.0, PSPEC 3.0). Limity chronią koszt i jakość odpowiedzi; zmiana nie wymaga zmian w kodzie.
*/
return [
    /** Maksymalna długość wiadomości użytkownika (znaki). Dokumentacja: 1{znak}, górna granica to nasza ochrona przed nadużyciem. */
    'max_message_length' => 1000,

    /** Historia rozmowy w pamięci podręcznej: bezwzględnie 24 h od otwarcia, nie w bazie (Z9, NFR-DAN-04). */
    'history_ttl_hours' => 24,

    /** Najwyżej tyle ostatnich wiadomości zapisujemy w historii i najwyżej tyle przekazujemy modelowi. */
    'history_limit' => 30,
    'llm_history_limit' => 20,

    /** aktualny_repertuar: seanse z najbliższych dni, z wolnymi miejscami online (FR-AI-03). */
    'repertoire_days' => 7,
    'repertoire_max_movies' => 25,
    'repertoire_max_screenings_per_movie' => 6,
    'repertoire_cache_seconds' => 60,

    /** Najwyżej tyle rekomendacji w jednej odpowiedzi i maksymalna długość uzasadnienia. */
    'max_recommendations' => 3,
    'max_reason_length' => 300,

    /** Blokada równoległych wiadomości jednej rozmowy (sekundy; zwalniana po zakończeniu strumienia). */
    'lock_seconds' => 60,
];
