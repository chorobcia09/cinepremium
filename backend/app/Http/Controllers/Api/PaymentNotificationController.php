<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentService;
use App\Services\Payment\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Webhooki Przelewy24 (5.3): dostęp tylko z podpisem i adresu IP operatora (NFR-BEZ-06), bez tokenu i bez limitu 60/min.
 */
class PaymentNotificationController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly RefundService $refunds,
    ) {}

    /** POST /api/payments/p24/notification – 200 także dla powtórzonego (Z2); 400 błędny podpis, IP, sesja lub kwota. */
    public function payment(Request $request): JsonResponse
    {
        $this->payments->handleNotification($request->all(), (string) $request->ip());

        return response()->json(['message' => 'OK']);
    }

    /** POST /api/refunds/p24/notification – 200 przyjęcie powiadomienia o zwrocie; 400 błędny podpis lub IP. */
    public function refund(Request $request): JsonResponse
    {
        $this->refunds->handleNotification($request->all(), (string) $request->ip());

        return response()->json(['message' => 'OK']);
    }
}
