<?php

namespace Database\Seeders;

use App\Models\Movie;
use Illuminate\Database\Seeder;

/**
 * Filmy obejmujące wszystkie przypadki repertuaru (PSPEC 2.0):
 * aktualnie grane (z seansami), film po premierze bez przyszłych seansów, film zarchiwizowany,
 * nadchodzące premiery w ciągu 90 dni i jedna poza tym oknem.
 * Daty względem dnia uruchomienia seedera.
 */
class MovieSeeder extends Seeder
{
    public function run(): void
    {
        $movies = [
            // [tytuł, gatunek, czas, ocena, przesunięcie premiery w dniach, aktywny, opis]
            ['Echo nad Wisłą', 'Dramat', 128, 8.1, -2, true, 'Saga rodzinna rozpięta między Krakowem a Gdańskiem.'],
            ['Ostatni kurs', 'Thriller', 112, 7.6, -9, true, 'Nocny taksówkarz wplątuje się w sprawę, której nie miał widzieć.'],
            ['Orbita 9', 'Sci-Fi', 141, 8.4, -16, true, 'Załoga stacji badawczej odbiera sygnał z wnętrza Jowisza.'],
            ['Pierogi i miłość', 'Komedia romantyczna', 98, 6.9, -23, true, 'Dwoje kucharzy, jedna kuchnia i wigilijny konkurs.'],
            ['Lis z Bieszczad', 'Animacja', 92, 7.8, -30, true, 'Mały lis wyrusza na poszukiwanie zaginionego brata.'],
            ['Cień Twierdzy', 'Przygodowy', 155, 7.2, -45, true, 'Archeolodzy odkrywają podziemne korytarze średniowiecznej twierdzy.'],
            ['Cicha zmiana', 'Dramat', 117, 7.0, -80, true, 'Pielęgniarka z oddziału nocnego staje przed trudnym wyborem.'],
            ['Stary repertuar', 'Komedia', 101, 6.1, -200, false, 'Film zarchiwizowany – widoczny tylko w historii zamówień.'],
            ['Kometa', 'Sci-Fi', 133, 0.0, 12, true, 'Zapowiedź: wyścig z czasem przed zderzeniem z kometą.'],
            ['Bałtyk', 'Dokumentalny', 95, 0.0, 34, true, 'Zapowiedź: rok z życia polskiego wybrzeża.'],
            ['Detektyw Zawada', 'Kryminał', 121, 0.0, 70, true, 'Zapowiedź: łódzki detektyw i sprawa sprzed trzydziestu lat.'],
            ['Wielka Zima', 'Fantasy', 160, 0.0, 120, true, 'Zapowiedź poza oknem 90 dni – nie pojawia się na stronie głównej.'],
        ];

        foreach ($movies as [$title, $genre, $duration, $rating, $offset, $active, $description]) {
            $slug = rawurlencode($title);
            Movie::create([
                'title' => $title,
                'description' => $description,
                'genre' => $genre,
                'duration_min' => $duration,
                'rating' => $rating,
                'release_date' => now('Europe/Warsaw')->addDays($offset)->toDateString(),
                'poster_url' => "https://placehold.co/400x600/1a1a2e/ffffff?text={$slug}",
                'banner_url' => "https://placehold.co/1600x600/1a1a2e/ffffff?text={$slug}",
                'trailer_url' => 'https://www.youtube.com/embed/dQw4w9WgXcQ',
                'featured_image_url' => "https://placehold.co/1920x1080/1a1a2e/ffffff?text={$slug}",
                'is_active' => $active,
            ]);
        }
    }
}
