<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * pozycja_rejestru (6.2): Order + kwota_zamówienia + 1{Payment} + (Refund). Bez danych osobowych klienta (userId).
 * Wymaga relacji: reservations, payments.refund.
 *
 * @mixin Order
 */
class RegistryOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'orderNumber' => $this->order_number,
            'userId' => $this->user_id,
            'screeningId' => $this->screening_id,
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'createdAt' => Formats::dateTime($this->created_at),
            'expiresAt' => Formats::dateTime($this->expires_at),
            'amountPln' => $this->totalAmount(),
            'payments' => $this->payments->map(fn (Payment $p) => [
                'id' => $p->id,
                'p24SessionId' => $p->p24_session_id,
                'p24OrderId' => $p->p24_order_id,
                'amountPln' => Formats::money($p->amount_pln),
                'status' => $p->status->value,
                'statusLabel' => $p->status->label(),
                'createdAt' => Formats::dateTime($p->created_at),
                'approvedAt' => Formats::dateTime($p->approved_at),
                'notificationCount' => $p->notification_count,
                'refund' => $p->refund === null ? null : [
                    'id' => $p->refund->id,
                    'reason' => $p->refund->reason->value,
                    'reasonLabel' => $p->refund->reason->label(),
                    'status' => $p->refund->status->value,
                    'statusLabel' => $p->refund->status->label(),
                    'p24RefundId' => $p->refund->p24_refund_id,
                    'attemptCount' => $p->refund->attempt_count,
                    'completedAt' => Formats::dateTime($p->refund->completed_at),
                ],
            ])->values(),
        ];
    }
}
