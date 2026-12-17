<?php

namespace App\Http\Resources;

use App\Domain\Orders\OrderRules;
use App\Enums\OrderAction;
use App\Models\Order;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * pozycja_zamówienia (6.2): order_number + order_status + title + starts_at + 1{miejsce_zamówienia}10
 * + kwota_zamówienia + (refund_status) + 0{akcja_zamówienia}3.
 * Wymaga relacji: screening.movie, screening.hall, reservations.seat, payments.refund, tickets.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $refund = $this->primaryRefund();

        return [
            'id' => $this->id,
            'orderNumber' => $this->order_number,
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'createdAt' => Formats::dateTime($this->created_at),
            'expiresAt' => Formats::dateTime($this->expires_at),
            'paymentDeadline' => Formats::dateTime($this->paymentDeadline()),
            'amountPln' => $this->totalAmount(),
            'screening' => ScreeningResource::make($this->screening),
            'seats' => $this->reservations->map(fn (Reservation $r) => [
                'reservationId' => $r->id,
                'seatId' => $r->seat_id,
                'rowLabel' => $r->seat->row_label,
                'seatNumber' => $r->seat->seat_number,
                'zoneCode' => $r->seat->zone_code->value,
                'zoneLabel' => $r->seat->zone_code->label(),
                'unitPricePln' => Formats::money($r->unit_price_pln),
                'reservationStatus' => $r->status->value,
            ])->values(),
            'refundStatus' => $refund?->status->value,
            'refundStatusLabel' => $refund?->status->label(),
            'actions' => array_map(
                fn (OrderAction $a) => ['code' => $a->value, 'label' => $a->label()],
                OrderRules::actions($this->resource, CarbonImmutable::now()),
            ),
        ];
    }
}
