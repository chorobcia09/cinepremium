<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * D4 TicketDelivery – wysyłka pliku PDF z biletami zamówienia (bez adresu i treści, NFR-DAN-01).
 *
 * @property int $id
 * @property int $order_id
 * @property DeliveryStatus $status
 * @property int $attempt_count
 * @property CarbonImmutable|null $next_attempt_at
 * @property CarbonImmutable|null $sent_at
 * @property string|null $error_code
 */
class TicketDelivery extends Model
{
    public $timestamps = false;

    /** NFR-NIE-08: pierwsza wysyłka + najwyżej 3 ponowienia. */
    public const MAX_ATTEMPTS = 4;

    /** Opóźnienia ponowień w minutach po próbie 1, 2, 3. */
    public const RETRY_DELAYS_MINUTES = [1 => 1, 2 => 5, 3 => 15];

    protected $fillable = ['order_id', 'status', 'attempt_count', 'next_attempt_at', 'sent_at', 'error_code'];

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'attempt_count' => 'integer',
            'next_attempt_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
        ];
    }

    /** R9 */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
