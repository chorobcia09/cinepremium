<?php

namespace Tests\Feature\Tickets;

use App\Contracts\PdfRenderer;
use App\Integrations\Dompdf\DompdfRenderer;
use App\Models\Ticket;
use App\Support\PosterImage;
use App\Support\QrImage;
use App\Support\TicketCodes;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Tests\Support\BuildsOrders;
use Tests\TestCase;

/** Sterownik PDF dompdf: pełny układ biletu z kodem QR ≥ 35 mm (FR-TCK-03, 6.4 kod_QR) i polskie znaki. */
class DompdfRendererTest extends TestCase
{
    use BuildsOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.pdf.driver' => 'dompdf']);
        PosterImage::forgetCache();
        Http::fake(['*' => Http::response('', 404)]);   // testy nie łączą się z internetem (plakaty)
        Http::preventStrayRequests();
    }

    public function test_driver_is_selected_by_configuration(): void
    {
        $this->assertInstanceOf(DompdfRenderer::class, app(PdfRenderer::class));
    }

    public function test_qr_image_is_an_svg_data_uri_and_print_size_is_at_least_35_mm(): void
    {
        $uri = QrImage::svgDataUri(TicketCodes::qrContent('TK-ABCDE-FGHIJ'));

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);
        $svg = base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')));
        $this->assertStringContainsString('<svg', $svg);
        $this->assertGreaterThanOrEqual(35, QrImage::QR_SIZE_MM);
    }

    public function test_ticket_view_sets_the_qr_size_in_millimetres(): void
    {
        $html = View::make('pdf.tickets', $this->sampleData())->render();

        $this->assertStringContainsString('width: '.QrImage::QR_SIZE_MM.'mm', $html);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
        $this->assertStringContainsString('BILET NIEWAŻNY – Wygasły', $html);
    }

    public function test_order_pdf_is_generated_with_the_real_driver(): void
    {
        $user = $this->actingAsClient();
        $screening = $this->screeningWithSeats(start: CarbonImmutable::parse('2027-03-12 18:30:00', 'UTC'));
        $order = $this->paidOrderWithTickets($user, $screening, $this->seatIds($screening, 3));

        $response = $this->get("/api/orders/{$order->id}/tickets/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $pdf = $response->getContent();

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);
        $this->assertStringContainsString('DejaVu', $pdf);          // czcionka z polskimi znakami
        $this->assertGreaterThan(8000, strlen($pdf));
        $this->assertSame(3, Ticket::count());
    }

    public function test_personal_data_export_pdf_is_generated_with_the_real_driver(): void
    {
        $this->actingAsClient();

        $response = $this->get('/api/me/export?format=pdf')->assertOk();

        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('DejaVu', $response->getContent());
    }

    /** @return array<string, mixed> */
    private function sampleData(): array
    {
        $ticket = fn (bool $active) => [
            'ticketCode' => 'TK-AAAAA-BBBBB', 'qrContent' => 'CPTK1.TK-AAAAA-BBBBB', 'qrImage' => QrImage::svgDataUri('CPTK1.TK-AAAAA-BBBBB'),
            'posterImage' => null, 'isActive' => $active, 'statusLabel' => $active ? 'Aktywny' : 'Wygasły', 'movieTitle' => 'Echo nad Wisłą',
            'durationMin' => 128, 'hallName' => 'Sala 3 – VIP', 'startsAt' => '18.12.2026 19:00', 'endsAt' => '18.12.2026 21:08',
            'rowLabel' => 'A', 'seatNumber' => 1, 'zone' => 'Premium',
        ];

        return ['orderNumber' => 'CP-261218-TEST01', 'tickets' => [$ticket(true), $ticket(false)]];
    }
}
