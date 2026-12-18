<?php

namespace App\Enums;

enum AnalyticsEventType: string
{
    use EnumValues;

    case Visit = 'visit';
    case Registration = 'registration';
    case PurchaseStart = 'purchase_start';
    case Paid = 'paid';
    case AiOpen = 'ai_open';
    case AiClick = 'ai_click';

    /** Etykieta PL dosłownie z dokumentacji (rozdz. 6.5). */
    public function label(): string
    {
        return match ($this) {
            self::Visit => 'wizyta',
            self::Registration => 'rejestracja',
            self::PurchaseStart => 'start_zakupu',
            self::Paid => 'opłacenie',
            self::AiOpen => 'otwarcie_ai',
            self::AiClick => 'kliknięcie_ai',
        };
    }
}
