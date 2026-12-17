<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class MovieSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('movies')->insert([
            // 1. Film dla "Hero" (Najnowszy, który już wyszedł)
            [
                'id' => 1,
                'title' => 'Gladiator II',
                'description' => 'Kontynuacja kultowego hitu po latach.',
                'rate' => 8.2,
                'genre' => 'Action/Drama',
                'duration' => 150,
                'releaseDate' => Carbon::yesterday()->toDateString(),
            ],
            // 2. Filmy dla "Now Playing" (Już w kinach)
            [
                'id' => 2,
                'title' => 'Inception',
                'description' => 'Złodziej wykrada sekrety z ludzkich snów.',
                'rate' => 8.8,
                'genre' => 'Sci-Fi',
                'duration' => 148,
                'releaseDate' => Carbon::now()->subMonths(2)->toDateString(),
            ],
            [
                'id' => 3,
                'title' => 'Interstellar',
                'description' => 'Podróż międzygwiezdna w poszukiwaniu nowego domu.',
                'rate' => 8.7,
                'genre' => 'Sci-Fi',
                'duration' => 169,
                'releaseDate' => Carbon::now()->subMonths(1)->toDateString(),
            ],
            // 3. Filmy dla "Upcoming" (Premiery za parę miesięcy)
            [
                'id' => 4,
                'title' => 'Avatar 3',
                'description' => 'Dalsze losy mieszkańców Pandory.',
                'rate' => 0.0,
                'genre' => 'Sci-Fi/Adventure',
                'duration' => 180,
                'releaseDate' => Carbon::now()->addMonths(2)->toDateString(),
            ],
            [
                'id' => 5,
                'title' => 'Dune: Part Three',
                'description' => 'Zwieńczenie trylogii na planecie Arrakis.',
                'rate' => 0.0,
                'genre' => 'Sci-Fi/Drama',
                'duration' => 165,
                'releaseDate' => Carbon::now()->addMonths(4)->toDateString(),
            ],
        ]);
    }
}
