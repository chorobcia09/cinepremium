<?php

namespace App\Enums;

enum RefundReason: string
{
    use EnumValues;

    case ClientCancellation = 'client_cancellation';
    case ScreeningCancelled = 'screening_cancelled';
    case LatePayment = 'late_payment';
    case DoublePayment = 'double_payment';
    case AdminManual = 'admin_manual';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::ClientCancellation => 'Anulowanie_klienta',
            self::ScreeningCancelled => 'Odwołanie_seansu',
            self::LatePayment => 'Spóźniona_wpłata',
            self::DoublePayment => 'Podwójna_wpłata',
            self::AdminManual => 'Ręczny_admin',
        };
    }
}
