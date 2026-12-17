<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * D3 Payment – pojedyncza próba zapłaty w Przelewy24 (Z1).
 * amount_pln niezmienna po zapisie (NFR-BEZ-05, wymuszone wyzwalaczem).
 *
 * @property int $id
 * @property int $order_id
 * @property string $p24_session_id
 * @property int|null $p24_order_id
 * @property string $amount_pln
 * @property PaymentStatus $status
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $approved_at
 * @property int $notification_count
 */
class Payment extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'order_id', 'p24_session_id', 'p24_order_id', 'amount_pln', 'status',
        'created_at', 'approved_at', 'notification_count',
    ];

    protected function casts(): array
    {
        return [
            'p24_order_id' => 'integer',
            'amount_pln' => 'decimal:2',
            'status' => PaymentStatus::class,
            'created_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'notification_count' => 'integer',
        ];
    }

    /** R7 */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** R8 */
    public function refund(): HasOne
    {
        return $this->hasOne(Refund::class);
    }

    /** Kwota w groszach dla Przelewy24 (kwota_w_groszach = amount_pln × 100). */
    public function amountInGrosze(): int
    {
        return (int) round(((float) $this->amount_pln) * 100);
    }
}
