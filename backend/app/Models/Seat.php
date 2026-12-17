<?php

namespace App\Models;

use App\Enums\PoolStatus;
use App\Enums\PricingZoneCode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * D2 Seat (agregat Hall).
 *
 * @property int $id
 * @property int $hall_id
 * @property string $row_label
 * @property int $seat_number
 * @property int $grid_row
 * @property int $grid_column
 * @property PricingZoneCode $zone_code
 * @property PoolStatus $pool_status
 */
class Seat extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['hall_id', 'row_label', 'seat_number', 'grid_row', 'grid_column', 'zone_code', 'pool_status'];

    protected function casts(): array
    {
        return [
            'seat_number' => 'integer',
            'grid_row' => 'integer',
            'grid_column' => 'integer',
            'zone_code' => PricingZoneCode::class,
            'pool_status' => PoolStatus::class,
        ];
    }

    /** R12 */
    public function hall(): BelongsTo
    {
        return $this->belongsTo(Hall::class);
    }

    /** R13 */
    public function pricingZone(): BelongsTo
    {
        return $this->belongsTo(PricingZone::class, 'zone_code', 'zone_code');
    }

    /** R5 */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
