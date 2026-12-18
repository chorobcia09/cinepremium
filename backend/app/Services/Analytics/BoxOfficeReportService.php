<?php

namespace App\Services\Analytics;

use App\Models\BoxOfficeReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Proces 7.0 – dobowy raport kasowy (FR-ADM-08, Z8: jeden raport na datę, z możliwością poprawy). */
class BoxOfficeReportService
{
    /** @return Collection<int, BoxOfficeReport> */
    public function list(?CarbonImmutable $from, ?CarbonImmutable $to)
    {
        return BoxOfficeReport::query()
            ->when($from, fn ($q) => $q->where('report_date', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->where('report_date', '<=', $to->toDateString()))
            ->orderByDesc('report_date')->limit(366)->get();
    }

    public function find(string $date): ?BoxOfficeReport
    {
        return BoxOfficeReport::query()->where('report_date', $date)->first();
    }

    /**
     * RAPORT KASOWY: istnieje raport z report_date → popraw (entered_by_id nie zmienia się); inaczej utwórz (Z8).
     * Wyścig dwóch pierwszych zapisów kończy się naruszeniem UNIQUE, więc ponawiamy jako poprawkę.
     *
     * @return array{report: BoxOfficeReport, created: bool}
     */
    public function upsert(User $admin, string $date, int $ticketCount, string $revenuePln): array
    {
        try {
            return $this->write($admin, $date, $ticketCount, $revenuePln);
        } catch (QueryException $e) {
            if ($e->getCode() !== '23505') {
                throw $e;
            }

            return $this->write($admin, $date, $ticketCount, $revenuePln);
        }
    }

    private function write(User $admin, string $date, int $ticketCount, string $revenuePln): array
    {
        return DB::transaction(function () use ($admin, $date, $ticketCount, $revenuePln) {
            $report = BoxOfficeReport::query()->where('report_date', $date)->lockForUpdate()->first();
            if ($report) {
                $report->update(['ticket_count' => $ticketCount, 'revenue_pln' => $revenuePln]);

                return ['report' => $report, 'created' => false];
            }

            return ['report' => BoxOfficeReport::create([
                'report_date' => $date, 'ticket_count' => $ticketCount, 'revenue_pln' => $revenuePln, 'entered_by_id' => $admin->id,
            ]), 'created' => true];
        });
    }
}
