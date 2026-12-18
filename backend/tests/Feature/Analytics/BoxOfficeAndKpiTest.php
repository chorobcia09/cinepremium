<?php

namespace Tests\Feature\Analytics;

use App\Enums\AnalyticsEventType;
use App\Enums\OrderStatus;
use App\Models\AnalyticsEvent;
use App\Models\BoxOfficeReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** PSPEC 7.0 RAPORT KASOWY i PULPIT KPI (FR-ADM-07, FR-ADM-08, Z8). */
class BoxOfficeAndKpiTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
    }

    public function test_only_admin_has_access(): void
    {
        $this->getJson('/api/admin/kpi')->assertUnauthorized();
        $this->actingAsClient();
        $this->getJson('/api/admin/kpi')->assertForbidden();
        $this->putJson('/api/admin/box-office-reports/2027-03-09', ['ticketCount' => 1, 'revenuePln' => '10.00'])->assertForbidden();
    }

    public function test_report_is_created_then_corrected_one_per_date(): void
    {
        $admin = $this->actingAsAdmin();
        $this->putJson('/api/admin/box-office-reports/2027-03-09', ['ticketCount' => 120, 'revenuePln' => '3600.50'])
            ->assertCreated()->assertJsonPath('data.date', '2027-03-09')->assertJsonPath('data.revenuePln', '3600.50')->assertJsonPath('data.enteredById', $admin->id);

        $other = $this->actingAsAdmin();
        $this->putJson('/api/admin/box-office-reports/2027-03-09', ['ticketCount' => 125, 'revenuePln' => '3750.00'])
            ->assertOk()->assertJsonPath('data.ticketCount', 125)->assertJsonPath('data.enteredById', $admin->id);

        $this->assertSame(1, BoxOfficeReport::count());
        $this->getJson('/api/admin/box-office-reports/2027-03-09')->assertOk()->assertJsonPath('data.revenuePln', '3750.00');
        $this->getJson('/api/admin/box-office-reports/2027-03-01')->assertNotFound();
        $this->getJson('/api/admin/box-office-reports/nie-data')->assertNotFound();
        $this->getJson('/api/admin/box-office-reports?from=2027-03-01&to=2027-03-31')->assertOk()->assertJsonCount(1, 'data');
        $this->assertNotNull($other);
    }

    #[DataProvider('invalidReports')]
    public function test_report_values_must_be_non_negative(array $body): void
    {
        $this->actingAsAdmin();
        $this->putJson('/api/admin/box-office-reports/2027-03-09', $body)->assertUnprocessable();
        $this->assertSame(0, BoxOfficeReport::count());
    }

    public static function invalidReports(): array
    {
        return [
            'ujemna liczba' => [['ticketCount' => -1, 'revenuePln' => '10.00']],
            'ujemny przychód' => [['ticketCount' => 1, 'revenuePln' => '-0.01']],
            'brak pól' => [[]],
            'ułamek biletów' => [['ticketCount' => 1.5, 'revenuePln' => '1']],
        ];
    }

    public function test_kpi_shows_no_data_when_denominators_are_zero(): void
    {
        $this->actingAsAdmin();
        $data = $this->getJson('/api/admin/kpi?from=2027-03-01&to=2027-03-10')->assertOk()->json('data');
        foreach (['onlineShare', 'conversion', 'averagePurchaseTimeSec', 'averageTicketPricePln', 'advisorEffectiveness'] as $key) {
            $this->assertNull($data[$key]['value'], $key);
            $this->assertTrue($data[$key]['noData']);
            $this->assertSame('brak danych', $data[$key]['display']);
        }
    }

    public function test_kpi_values(): void
    {
        $user = User::factory()->create();
        $screening = $this->screeningWithSeats(3, 5);
        $seats = $this->seatIds($screening, 10);

        // dzień z raportem 2027-03-09: 3 bilety online (2 + 1) w opłaconych/zrealizowanych, anulowane się nie liczy
        $day = CarbonImmutable::parse('2027-03-09 10:00:00', 'UTC');
        $this->makeOrder(OrderStatus::Paid, $user, $screening, array_slice($seats, 0, 2), $day);
        $this->makeOrder(OrderStatus::Completed, $user, $screening, array_slice($seats, 2, 1), $day);
        $this->makeOrder(OrderStatus::RefundCompleted, $user, $screening, array_slice($seats, 3, 2), $day);
        // dzień bez raportu 2027-03-08: 2 bilety online – do średniej ceny, ale nie do udziału
        $this->makeOrder(OrderStatus::Paid, $user, $screening, array_slice($seats, 5, 2), CarbonImmutable::parse('2027-03-08 10:00:00', 'UTC'));
        BoxOfficeReport::create(['report_date' => '2027-03-09', 'ticket_count' => 9, 'revenue_pln' => '225.00', 'entered_by_id' => User::factory()->admin()->create()->id]);

        $now = CarbonImmutable::now();
        foreach (['a', 'b', 'c', 'd'] as $s) {
            AnalyticsEvent::create(['session_hash' => str_repeat($s, 64), 'event_type' => AnalyticsEventType::Visit, 'created_at' => $now]);
        }
        AnalyticsEvent::create(['session_hash' => str_repeat('a', 64), 'event_type' => AnalyticsEventType::Visit, 'created_at' => $now]);   // duplikat sesji
        AnalyticsEvent::create(['session_hash' => str_repeat('a', 64), 'event_type' => AnalyticsEventType::Paid, 'duration_sec' => 100, 'created_at' => $now]);
        AnalyticsEvent::create(['session_hash' => str_repeat('b', 64), 'event_type' => AnalyticsEventType::Paid, 'duration_sec' => 200, 'created_at' => $now]);
        AnalyticsEvent::create(['session_hash' => str_repeat('e', 64), 'event_type' => AnalyticsEventType::Paid, 'created_at' => $now]);       // bez czasu: poza średnią
        foreach (range(1, 4) as $i) {
            AnalyticsEvent::create(['session_hash' => str_repeat('f', 64), 'event_type' => AnalyticsEventType::AiOpen, 'created_at' => $now]);
        }
        AnalyticsEvent::create(['session_hash' => str_repeat('f', 64), 'event_type' => AnalyticsEventType::AiClick, 'created_at' => $now]);
        // poza okresem
        AnalyticsEvent::create(['session_hash' => str_repeat('z', 64), 'event_type' => AnalyticsEventType::AiClick, 'created_at' => $now->subDays(40)]);

        $this->actingAsAdmin();
        $data = $this->getJson('/api/admin/kpi?from=2027-03-01&to=2027-03-10')->assertOk()->json('data');

        $this->assertEquals(0.25, $data['onlineShare']['value']);                 // 3 / (3 + 9)
        $this->assertSame(3, $data['onlineShare']['details']['onlineTickets']);
        $this->assertEquals(0.75, $data['conversion']['value']);                  // 3 sesje z opłaceniem / 4 sesje z wizytą
        $this->assertEquals(150.0, $data['averagePurchaseTimeSec']['value']);
        $this->assertSame('25.00', $data['averageTicketPricePln']['value']);       // 5 biletów online po 25
        $this->assertEquals(0.25, $data['advisorEffectiveness']['value']);        // 1 / 4

        // domyślny okres: ostatnie 30 dni do dziś (strefa kina)
        $default = $this->getJson('/api/admin/kpi')->assertOk()->json('data.period');
        $this->assertSame('2027-03-10', $default['to']);
        $this->assertSame('2027-02-09', $default['from']);
        $this->getJson('/api/admin/kpi?from=2027-03-10&to=2027-03-01')->assertUnprocessable();
        $this->getJson('/api/admin/kpi?from=2025-01-01&to=2027-03-01')->assertUnprocessable();
    }
}
