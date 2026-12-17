<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Formats;
use App\Http\Resources\RegistryOrderResource;
use App\Models\Refund;
use App\Services\Payment\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Proces 5.4 – rejestr zamówień, zwroty ręczne i rozliczenia (tylko Administrator, 5.3; FR-ADM-05). */
class AdminOrderController extends Controller
{
    public function __construct(private readonly RefundService $refunds) {}

    /** GET /api/admin/orders – 200 rejestr_zamówień (zamówienia, płatności, zwroty) + alerty zwrotów (Z5). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $registry = $this->refunds->registry(min(max((int) $request->query('perPage', 25), 1), 100));

        return RegistryOrderResource::collection($registry['orders'])->additional([
            'alerts' => $registry['alerts']->map(fn (Refund $r) => [
                'refundId' => $r->id,
                'orderNumber' => $r->payment->order->order_number,
                'reason' => $r->reason->value,
                'attemptCount' => $r->attempt_count,
            ])->values(),
        ]);
    }

    /** POST /api/admin/orders/{id}/refund – 200 zwrot zlecony; 409 zamówienie nie jest Opłacone. */
    public function refund(int $order): JsonResponse
    {
        $refunded = $this->refunds->manualRefund($order);

        return response()->json(['data' => [
            'orderNumber' => $refunded->order_number,
            'status' => $refunded->status->value,
            'statusLabel' => $refunded->status->label(),
        ]]);
    }

    /** POST /api/admin/refunds/{id}/settle – 200 zwrot rozliczony ręcznie; 409 zwrot nie ma statusu Nieudany. */
    public function settle(int $refund): JsonResponse
    {
        $settled = $this->refunds->settle($refund);

        return response()->json(['data' => [
            'refundId' => $settled->id,
            'status' => $settled->status->value,
            'statusLabel' => $settled->status->label(),
            'completedAt' => Formats::dateTime($settled->completed_at),
        ]]);
    }
}
