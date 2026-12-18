<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\RefundReason;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * D3 Order – korzeń agregatu Order (Reservation, Payment, Refund, OrderStatusHistory).
 * Kwota zamówienia NIE jest kolumną – zob. totalAmount() (NFR-BEZ-05).
 * Status zmienia wyłącznie App\Domain\Orders\OrderStateMachine (Z14).
 *
 * @property int $id
 * @property string $order_number
 * @property int $user_id
 * @property int $screening_id
 * @property OrderStatus $status
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $expires_at
 */
class Order extends Model
{
    use HasFactory;

    public $timestamps = false;

    /** Czas na płatność od utworzenia zamówienia (1.5 pkt 4, Z3). */
    public const PAYMENT_WINDOW_MINUTES = 15;

    /** Czas do wygaśnięcia: 15 min + 2 min bufora technicznego. */
    public const EXPIRY_MINUTES = 17;

    public const MAX_SEATS = 10;

    protected $fillable = ['order_number', 'user_id', 'screening_id', 'status', 'created_at', 'expires_at'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'created_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    /** R1 */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** R2 */
    public function screening(): BelongsTo
    {
        return $this->belongsTo(Screening::class);
    }

    /** R3 */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** R7 */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** R8 (przez Payment) */
    public function refunds(): HasManyThrough
    {
        return $this->hasManyThrough(Refund::class, Payment::class);
    }

    /** R6 (przez Reservation) */
    public function tickets(): HasManyThrough
    {
        return $this->hasManyThrough(Ticket::class, Reservation::class);
    }

    /** R9 */
    public function ticketDeliveries(): HasMany
    {
        return $this->hasMany(TicketDelivery::class);
    }

    /** R15 */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    /**
     * Zwrot dotyczący zamówienia (refund_status w pozycja_zamówienia): zwrot podwójnej wpłaty jest drugorzędny,
     * więc ma pierwszeństwo zwrot z tytułu anulowania, odwołania seansu, spóźnionej wpłaty lub ręczny.
     * Wymaga załadowanych relacji payments.refund.
     */
    public function primaryRefund(): ?Refund
    {
        $refunds = $this->payments->pluck('refund')->filter()->values();

        return $refunds->first(fn (Refund $r) => $r->reason !== RefundReason::DoublePayment) ?? $refunds->first();
    }

    /** Kwota zamówienia = suma unit_price_pln rezerwacji (wielkość wyliczana, 2.4.6). */
    public function totalAmount(): string
    {
        $cents = $this->reservations->sum(fn (Reservation $r) => (int) round(((float) $r->unit_price_pln) * 100));

        return number_format($cents / 100, 2, '.', '');
    }

    /** Termin, do którego wpłata jest ważna i do którego można ponowić płatność (Z3, FR-PAY-04). */
    public function paymentDeadline(): CarbonImmutable
    {
        return $this->created_at->addMinutes(self::PAYMENT_WINDOW_MINUTES);
    }
}
