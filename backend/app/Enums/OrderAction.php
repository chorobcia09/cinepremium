<?php

namespace App\Enums;

enum OrderAction: string
{
    use EnumValues;

    case RetryPayment = 'retry_payment';
    case Cancel = 'cancel';
    case DownloadTickets = 'download_tickets';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::RetryPayment => 'ponów płatność',
            self::Cancel => 'anuluj',
            self::DownloadTickets => 'pobierz bilety',
        };
    }
}
