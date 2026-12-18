<?php

namespace App\Services\Advisor;

/**
 * Maskowanie danych osobowych wpisanych przez użytkownika w treści wiadomości (NFR-DAN-04): adresy e-mail oraz numery
 * (telefon, PESEL, karta: co najmniej 9 cyfr z ewentualnymi spacjami lub myślnikami). Dane konta (imię, nazwisko, e-mail)
 * w ogóle nie trafiają do serwisu doradcy. To dodatkowa warstwa na tekst wolny.
 */
final class PiiScrubber
{
    public static function scrub(string $text): string
    {
        $text = (string) preg_replace('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u', '[e-mail]', $text);

        return (string) preg_replace('/(?<![\d])(?:\+?\d[\s\-]?){9,}(?![\d])/u', '[numer]', $text);
    }
}
