<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * D5 BoxOfficeReport – dobowy raport sprzedaży kasowej (Z8).
 *
 * @property int $id
 * @property CarbonImmutable $report_date
 * @property int $ticket_count
 * @property string $revenue_pln
 * @property int $entered_by_id
 */
class BoxOfficeReport extends Model
{
    public $timestamps = false;

    protected $fillable = ['report_date', 'ticket_count', 'revenue_pln', 'entered_by_id'];

    protected function casts(): array
    {
        return [
            'report_date' => 'immutable_date',
            'ticket_count' => 'integer',
            'revenue_pln' => 'decimal:2',
        ];
    }

    /** R14 */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by_id');
    }
}
