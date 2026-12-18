<?php

namespace App\Http\Resources;

use App\Models\BoxOfficeReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BoxOfficeReport */
class BoxOfficeReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'date' => Formats::date($this->report_date),
            'ticketCount' => $this->ticket_count,
            'revenuePln' => Formats::money($this->revenue_pln),
            'enteredById' => $this->entered_by_id,
        ];
    }
}
