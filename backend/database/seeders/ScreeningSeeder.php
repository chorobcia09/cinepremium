<?php

namespace Database\Seeders;

use App\Enums\ScreeningStatus;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Screening;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Harmonogram na 14 dni (godziny w czasie kina Europe/Warsaw, zapis w UTC – NFR-NIE-04).
 * Odstępy między slotami ≥ najdłuższy seans + 15 min przerwy, więc ograniczenie EXCLUDE jest spełnione.
 */
class ScreeningSeeder extends Seeder
{
    private const TZ = 'Europe/Warsaw';

    public function run(): void
    {
        $halls = Hall::orderBy('id')->get();
        $playing = Movie::where('is_active', true)
            ->where('release_date', '<=', now(self::TZ)->toDateString())
            ->orderByDesc('release_date')
            ->get()
            ->reject(fn (Movie $m) => $m->title === 'Cicha zmiana') // po premierze, ale bez przyszłych seansów
            ->values();

        $slots = [
            0 => ['12:00', '15:15', '18:30', '21:45'],
            1 => ['13:00', '16:30', '20:00'],
            2 => ['14:00', '17:30', '21:00'],
        ];

        $rotation = 0;
        for ($day = 0; $day < 14; $day++) {
            $date = CarbonImmutable::now(self::TZ)->startOfDay()->addDays($day);
            foreach ($halls as $hallIndex => $hall) {
                foreach ($slots[$hallIndex] ?? [] as $time) {
                    $movie = $playing[$rotation++ % $playing->count()];
                    $this->create($movie, $hall, $date->setTimeFromTimeString($time));
                }
            }
        }

        // Film po premierze z wyłącznie przeszłym seansem (nie jest „grany”).
        $quiet = Movie::where('title', 'Cicha zmiana')->firstOrFail();
        $this->create($quiet, $halls[1], CarbonImmutable::now(self::TZ)->subDays(3)->setTime(10, 0));

        // Przykład seansu odwołanego (nie bierze udziału w kontroli nakładania się – Z13).
        $this->create($playing[0], $halls[0], CarbonImmutable::now(self::TZ)->addDays(2)->setTime(9, 0), ScreeningStatus::Cancelled);
    }

    private function create(Movie $movie, Hall $hall, CarbonImmutable $localStart, ScreeningStatus $status = ScreeningStatus::Scheduled): void
    {
        $start = $localStart->utc();

        Screening::create([
            'movie_id' => $movie->id,
            'hall_id' => $hall->id,
            'starts_at' => $start,
            'ends_at' => $start->addMinutes($movie->duration_min),
            'status' => $status,
        ]);
    }
}
