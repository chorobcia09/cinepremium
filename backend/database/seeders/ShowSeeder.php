<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ShowSeeder extends Seeder
{
    public function run(): void
    {
        $movies = DB::table('movies')
            ->whereIn('id', range(1, 9))
            ->pluck('duration', 'id');

        $shows = [];

        for ($day = 0; $day < 30; $day++) {
            $currentDay = Carbon::now()->addDays($day);

            foreach ($movies as $movieId => $duration) {
                $movieDuration = $duration ?? 120;

                $startTime = $currentDay->copy()->setTime(10, 0)->addHours(($movieId - 1) * 2);
                $endTime = $startTime->copy()->addMinutes($movieDuration);

                $shows[] = [
                    'movieId' => $movieId,
                    'startDate' => $startTime->toDateTimeString(),
                    'endDate' => $endTime->toDateTimeString(),
                ];
            }
        }

        DB::table('shows')->insert($shows);
    }
}