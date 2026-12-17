<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * D3 Reservation – miejsce na seansie w ramach zamówienia.
 * unit_price_pln = cena strefy z chwili zakupu (NFR-ROZ-03).
 *
 * @property int $id
 * @property int $order_id
 * @property int $screening_id
 * @property int $seat_id
 * @property string $unit_price_pln
 * @property ReservationStatus $status
 */
class Reservation extends Model
{
    public $timestamps = false;

    protected $fillable = ['order_id', 'screening_id', 'seat_id', 'unit_price_pln', 'status'];

    protected function casts(): array
    {
        return [
            'unit_price_pln' => 'decimal:2',
            'status' => ReservationStatus::class,
        ];
    }

    /** R3 */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** R4 */
    public function screening(): BelongsTo
    {
        return $this->belongsTo(Screening::class);
    }

    /** R5 */
    public function seat(): BelongsTo
    {
        return $this->belongsTo(Seat::class);
    }

    /** R6 */
    public function ticket(): HasOne
    {
        return $this->hasOne(Ticket::class);
    }
}
