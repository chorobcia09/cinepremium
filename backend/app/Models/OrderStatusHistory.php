<?php

namespace App\Models;

use App\Enums\ChangeSource;
use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * D3 OrderStatusHistory – wpisy wyłącznie dopisywane (Z14, wymuszone wyzwalaczem w bazie).
 *
 * @property int $id
 * @property int $order_id
 * @property OrderStatus|null $from_status
 * @property OrderStatus $to_status
 * @property ChangeSource $changed_by
 * @property CarbonImmutable $changed_at
 */
class OrderStatusHistory extends Model
{
    public $timestamps = false;

    protected $table = 'order_status_history';

    protected $fillable = ['order_id', 'from_status', 'to_status', 'changed_by', 'changed_at'];

    protected function casts(): array
    {
        return [
            'from_status' => OrderStatus::class,
            'to_status' => OrderStatus::class,
            'changed_by' => ChangeSource::class,
            'changed_at' => 'immutable_datetime',
        ];
    }

    /** R15 */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
