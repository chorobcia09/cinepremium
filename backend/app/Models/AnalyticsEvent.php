<?php

namespace App\Models;

use App\Enums\AnalyticsEventType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * D5 AnalyticsEvent – zanonimizowana telemetria, bez kluczy obcych i danych osobowych (NFR-DAN-01).
 *
 * @property int $id
 * @property string $session_hash
 * @property AnalyticsEventType $event_type
 * @property int|null $duration_sec
 * @property CarbonImmutable $created_at
 */
class AnalyticsEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['session_hash', 'event_type', 'duration_sec', 'created_at'];

    protected function casts(): array
    {
        return [
            'event_type' => AnalyticsEventType::class,
            'duration_sec' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
