<?php

namespace App\Services\Analytics;

use App\Enums\AnalyticsEventType;
use App\Enums\OrderStatus;
use App\Models\AnalyticsEvent;
use App\Models\Order;
use App\Support\CinemaClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Proces 7.0 – zdarzenia analityczne (F17, F22, F40–F42) i pulpit KPI (FR-ADM-07, PSPEC 7.0).
 * Zdarzenia nie zawierają identyfikatora użytkownika ani danych osobowych (NFR-DAN-01).
 */
class AnalyticsService
{
    public const NO_DATA = 'brak danych';

    private const PURCHASE_TTL_HOURS = 3;

    /**
     * session_hash = SHA-256(sól dzienna + anonimowy identyfikator sesji). Sól zmienia się o północy UTC,
     * więc nie da się śledzić tej samej osoby między dobami (tabela analytics_events, rozdz. 2.4.4).
     */
    public function hashSession(?string $rawSession): string
    {
        $raw = $rawSession !== null && $rawSession !== '' ? $rawSession : Str::random(40);   // brak sesji = osobna, nieskojarzona sesja
        $salt = hash_hmac('sha256', CarbonImmutable::now()->utc()->toDateString(), (string) config('app.key'));

        return hash('sha256', $salt.'|'.$raw);
    }

    /** ZDARZENIE: zapis rekordu bez PII. Błąd analityki nigdy nie przerywa procesu biznesowego. */
    public function record(AnalyticsEventType $type, ?string $rawSession = null, ?int $durationSec = null, ?string $hash = null): void
    {
        try {
            AnalyticsEvent::create([
                'session_hash' => $hash ?? $this->hashSession($rawSession),
                'event_type' => $type,
                'duration_sec' => $durationSec === null ? null : max(0, min(86400, $durationSec)),
                'created_at' => CarbonImmutable::now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Nie zapisano zdarzenia analitycznego', ['type' => $type->value, 'error' => $e::class]);
        }
    }

    /** F22: start zakupu. Zapamiętujemy (tymczasowo, w cache) hash sesji i czas startu, żeby zdarzenie „opłacenie” dostało czas zakupu. */
    public function purchaseStarted(Order $order, ?string $rawSession): void
    {
        $hash = $this->hashSession($rawSession);
        $this->record(AnalyticsEventType::PurchaseStart, hash: $hash);
        Cache::put($this->purchaseKey($order->id), ['hash' => $hash, 'at' => CarbonImmutable::now()->getTimestamp()], now()->addHours(self::PURCHASE_TTL_HOURS));
    }

    /** F42: opłacenie; czas zakupu liczony od startu zakupu w tej samej sesji. Płatność po wygaśnięciu pamięci = bez czasu. */
    public function orderPaid(Order $order): void
    {
        $started = Cache::pull($this->purchaseKey($order->id));
        if (! is_array($started)) {
            $this->record(AnalyticsEventType::Paid);

            return;
        }
        $this->record(AnalyticsEventType::Paid, durationSec: max(0, CarbonImmutable::now()->getTimestamp() - (int) $started['at']), hash: $started['hash']);
    }

    private function purchaseKey(int $orderId): string
    {
        return 'analytics:purchase:'.$orderId;
    }

    /**
     * PULPIT KPI(okres): daty brzegowe włącznie, w strefie kina.
     *
     * @return array<string, mixed>
     */
    public function kpi(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $tz = CinemaClock::timezone();
        $fromUtc = $from->setTimezone($tz)->startOfDay()->utc();
        $toUtc = $to->setTimezone($tz)->startOfDay()->addDay()->utc();

        // bilety_online: rezerwacje zamówień Opłacone/Zrealizowane utworzonych w okresie, z podziałem na dni kina.
        $online = DB::table('reservations as r')
            ->join('orders as o', 'o.id', '=', 'r.order_id')
            ->whereIn('o.status', [OrderStatus::Paid->value, OrderStatus::Completed->value])
            ->where('o.created_at', '>=', $fromUtc)->where('o.created_at', '<', $toUtc)
            ->selectRaw('(o.created_at AT TIME ZONE ?)::date as day, count(*) as tickets, coalesce(sum(r.unit_price_pln), 0) as revenue', [$tz])
            ->groupBy('day')->get();

        $onlineTotal = (int) $online->sum('tickets');
        $onlineRevenue = (float) $online->sum('revenue');

        $reports = DB::table('box_office_reports')
            ->whereBetween('report_date', [$from->toDateString(), $to->toDateString()])
            ->pluck('ticket_count', 'report_date');
        $reportDays = $reports->mapWithKeys(fn ($count, $date) => [substr((string) $date, 0, 10) => (int) $count]);

        $onlineInReportDays = (int) $online->filter(fn ($row) => $reportDays->has((string) $row->day))->sum('tickets');
        $boxOfficeTickets = (int) $reportDays->sum();

        $events = AnalyticsEvent::query()->where('created_at', '>=', $fromUtc)->where('created_at', '<', $toUtc);
        $visits = (clone $events)->where('event_type', AnalyticsEventType::Visit->value)->distinct()->count('session_hash');
        $paidSessions = (clone $events)->where('event_type', AnalyticsEventType::Paid->value)->distinct()->count('session_hash');
        $avgDuration = (clone $events)->where('event_type', AnalyticsEventType::Paid->value)->whereNotNull('duration_sec')->avg('duration_sec');
        $aiOpen = (clone $events)->where('event_type', AnalyticsEventType::AiOpen->value)->count();
        $aiClick = (clone $events)->where('event_type', AnalyticsEventType::AiClick->value)->count();

        $shareDenominator = $onlineInReportDays + $boxOfficeTickets;

        return [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'onlineShare' => $this->metric($shareDenominator > 0 ? round($onlineInReportDays / $shareDenominator, 4) : null, [
                'onlineTickets' => $onlineInReportDays,
                'boxOfficeTickets' => $boxOfficeTickets,
                'reportDays' => $reportDays->count(),
            ]),
            'conversion' => $this->metric($visits > 0 ? round($paidSessions / $visits, 4) : null, [
                'paidSessions' => $paidSessions,
                'visitSessions' => $visits,
            ]),
            'averagePurchaseTimeSec' => $this->metric($avgDuration === null ? null : round((float) $avgDuration, 1)),
            'averageTicketPricePln' => $this->metric($onlineTotal > 0 ? number_format($onlineRevenue / $onlineTotal, 2, '.', '') : null, [
                'onlineTickets' => $onlineTotal,
            ]),
            'advisorEffectiveness' => $this->metric($aiOpen > 0 ? round($aiClick / $aiOpen, 4) : null, [
                'clicks' => $aiClick,
                'opens' => $aiOpen,
            ]),
        ];
    }

    /** Wartość wskaźnika; mianownik 0 → „brak danych” (PSPEC 7.0). */
    private function metric(float|string|null $value, array $details = []): array
    {
        return ['value' => $value, 'noData' => $value === null, 'display' => $value === null ? self::NO_DATA : null] + ($details ? ['details' => $details] : []);
    }
}
