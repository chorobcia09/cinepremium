<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Kody biletów (PSPEC 6.0, słownik: ticket_code, treść_kodu_QR, qr_code_hash).
 * Treść kodu QR jest wyliczana z ticket_code, a w bazie zapisujemy tylko jej SHA-256 (qr_code_hash).
 * Dzięki temu PDF można odtworzyć w dowolnym momencie, a ważność kodu nie zależy od klucza aplikacji.
 */
final class TicketCodes
{
    /** Bez znaków łatwych do pomylenia (0/O, 1/I). 5 + 5 znaków = ok. 50 bitów entropii. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const QR_PREFIX = 'CPTK1.';

    /** np. TK-7H2KQ-9XM4P (14 znaków, limit kolumny: 20). */
    public static function generate(): string
    {
        $group = fn () => implode('', array_map(fn () => self::ALPHABET[random_int(0, 31)], range(1, 5)));

        return 'TK-'.$group().'-'.$group();
    }

    public static function qrContent(string $ticketCode): string
    {
        return self::QR_PREFIX.$ticketCode;
    }

    public static function hash(string $qrContent): string
    {
        return hash('sha256', $qrContent);
    }

    /**
     * Kod wpisany ręcznie: wielkie litery, bez spacji, myślniki opcjonalne (tk7h2kq9xm4p → TK-7H2KQ-9XM4P).
     * Treść kodu QR nie jest normalizowana – jest dopasowywana po skrócie SHA-256 (hash()).
     */
    public static function normalize(string $input): string
    {
        $clean = Str::upper((string) preg_replace('/[^A-Za-z0-9]/', '', $input));
        if (preg_match('/^TK([A-HJ-NP-Z2-9]{5})([A-HJ-NP-Z2-9]{5})$/', $clean, $m)) {
            return 'TK-'.$m[1].'-'.$m[2];
        }

        return Str::upper((string) preg_replace('/\s+/', '', $input));
    }
}
