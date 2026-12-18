<?php

namespace App\Listeners;

use App\Enums\AnalyticsEventType;
use App\Events\AdvisorChatOpened;
use App\Events\AdvisorRecommendationClicked;
use App\Events\ClientRegistered;
use App\Events\OrderPaid;
use App\Events\PurchaseStarted;
use App\Services\Analytics\AnalyticsService;

/** 7.0 ZDARZENIE: zapisuje zanonimizowane zdarzenia z procesów 1.0, 3.0, 4.0 i 5.0 (F17, F22, F40, F42). */
class RecordAnalyticsEvents
{
    public const SESSION_HEADER = 'X-Analytics-Session';

    public function __construct(private readonly AnalyticsService $analytics) {}

    public function handleRegistered(ClientRegistered $event): void
    {
        $this->analytics->record(AnalyticsEventType::Registration, $this->session());
    }

    public function handlePurchaseStarted(PurchaseStarted $event): void
    {
        $this->analytics->purchaseStarted($event->order, $this->session());
    }

    public function handlePaid(OrderPaid $event): void
    {
        $this->analytics->orderPaid($event->order);
    }

    public function handleChatOpened(AdvisorChatOpened $event): void
    {
        $this->analytics->record(AnalyticsEventType::AiOpen, 'advisor:'.$event->sessionId);
    }

    public function handleRecommendationClicked(AdvisorRecommendationClicked $event): void
    {
        $this->analytics->record(AnalyticsEventType::AiClick, 'advisor:'.$event->sessionId);
    }

    private function session(): ?string
    {
        return request()->header(self::SESSION_HEADER);
    }
}
