<?php

namespace App\Models;

use App\Enums\PricingZoneCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * D2 PricingZone – klucz główny to kod strefy.
 *
 * @property PricingZoneCode $zone_code
 * @property string $current_price_pln
 */
class PricingZone extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'zone_code';

    protected $keyType = 'string';

    protected $fillable = ['zone_code', 'current_price_pln'];

    protected function casts(): array
    {
        return [
            'zone_code' => PricingZoneCode::class,
            'current_price_pln' => 'decimal:2',
        ];
    }

    /** R13 */
    public function seats(): HasMany
    {
        return $this->hasMany(Seat::class, 'zone_code', 'zone_code');
    }
}
