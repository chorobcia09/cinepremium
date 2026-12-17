<?php

namespace App\Models;

use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * D3 Refund – kwota zwrotu nie jest kolumną: zawsze równa payment.amount_pln (FR-PAY-08).
 *
 * @property int $id
 * @property int $payment_id
 * @property RefundReason $reason
 * @property RefundStatus $status
 * @property string|null $p24_refund_id
 * @property int $attempt_count
 * @property CarbonImmutable|null $completed_at
 */
class Refund extends Model
{
    public $timestamps = false;

    /** Z5: najwyżej 3 próby zlecenia zwrotu. */
    public const MAX_ATTEMPTS = 3;

    protected $fillable = ['payment_id', 'reason', 'status', 'p24_refund_id', 'attempt_count', 'completed_at'];

    protected function casts(): array
    {
        return [
            'reason' => RefundReason::class,
            'status' => RefundStatus::class,
            'attempt_count' => 'integer',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /** R8 */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function amount(): string
    {
        return $this->payment->amount_pln;
    }
}
