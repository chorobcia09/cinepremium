<?php

namespace App\Models;

use App\Enums\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * D4 Ticket – treść kodu QR nie jest przechowywana, tylko jej SHA-256 (qr_code_hash).
 *
 * @property int $id
 * @property int $reservation_id
 * @property string $ticket_code
 * @property string $qr_code_hash
 * @property TicketStatus $status
 * @property CarbonImmutable|null $scanned_at
 */
class Ticket extends Model
{
    public $timestamps = false;

    protected $fillable = ['reservation_id', 'ticket_code', 'qr_code_hash', 'status', 'scanned_at'];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'scanned_at' => 'immutable_datetime',
        ];
    }

    /** R6 */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }
}
