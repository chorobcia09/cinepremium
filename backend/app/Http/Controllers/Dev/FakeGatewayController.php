<?php

namespace App\Http\Controllers\Dev;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payment\PaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * SYMULATOR STRONY PŁATNOŚCI PRZELEWY24 – wyłącznie sterownik fake poza produkcją (routes/api.php).
 * Pozwala przejść cały proces zakupu bez konta operatora: „zapłać” wywołuje przetwarzanie powiadomienia o wpłacie
 * (to samo, co po webhooku), a następnie przekierowuje klienta na adres powrotu (FR-PAY-07).
 */
class FakeGatewayController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    /** GET /api/dev/p24/pay/{sessionId} – strona z przyciskami „Zapłać” i „Anuluj”. */
    public function show(string $sessionId): Response
    {
        $payment = Payment::with('order')->where('p24_session_id', $sessionId)->firstOrFail();

        return response()->view('dev.fake-p24', [
            'payment' => $payment,
            'amount' => number_format((float) $payment->amount_pln, 2, '.', ''),
            'action' => url('/api/dev/p24/pay/'.$sessionId),
        ]);
    }

    /** POST /api/dev/p24/pay/{sessionId} – action=pay symuluje wpłatę, action=cancel wraca bez płatności. */
    public function pay(Request $request, string $sessionId): RedirectResponse
    {
        $payment = Payment::with('order')->where('p24_session_id', $sessionId)->firstOrFail();

        if ($request->input('action') === 'pay' && $payment->status !== PaymentStatus::Approved) {
            $this->payments->applyNotification([
                'sessionId' => $payment->p24_session_id,
                'orderId' => 900000000 + $payment->id,
                'amount' => $payment->amountInGrosze(),
                'approvedAt' => CarbonImmutable::now()->utc()->format('Y-m-d\TH:i:s\Z'),
                'status' => 'success',
            ]);
        }

        return redirect()->away(PaymentService::returnUrl($payment->order));
    }
}
