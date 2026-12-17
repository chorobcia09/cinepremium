<?php

namespace App\Models;

use App\Enums\ScreeningStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * D2 Screening (seans).
 *
 * @property int $id
 * @property int $movie_id
 * @property int $hall_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property ScreeningStatus $status
 */
class Screening extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['movie_id', 'hall_id', 'starts_at', 'ends_at', 'status'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'status' => ScreeningStatus::class,
        ];
    }

    /** R10 */
    public function movie(): BelongsTo
    {
        return $this->belongsTo(Movie::class);
    }

    /** R11 */
    public function hall(): BelongsTo
    {
        return $this->belongsTo(Hall::class);
    }

    /** R2 */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** R4 */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
