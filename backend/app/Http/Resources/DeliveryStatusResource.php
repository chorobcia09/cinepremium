<?php

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\TicketDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * status_wysyłki_biletów (6.2): order_number + TicketDelivery (status, attempt_count, sent_at, error_code). Wymaga relacji ticketDeliveries.
 *
 * @mixin Order
 */
class DeliveryStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'orderId' => $this->id,
            'orderNumber' => $this->order_number,
            'deliveries' => $this->ticketDeliveries->map(fn (TicketDelivery $d) => [
                'id' => $d->id,
                'status' => $d->status->value,
                'statusLabel' => $d->status->label(),
                'attemptCount' => $d->attempt_count,
                'nextAttemptAt' => Formats::dateTime($d->next_attempt_at),
                'sentAt' => Formats::dateTime($d->sent_at),
                'errorCode' => $d->error_code,
            ])->values(),
        ];
    }
}
