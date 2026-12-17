import { Component, computed, inject, input, OnInit, signal } from '@angular/core';
import { Movie, MovieService } from '../../services/movie-service';
import { LucideClock, LucideStar } from '@lucide/angular';
import { MovieShowPicker } from './components/movie-show-picker/movie-show-picker';
import { HlmSpinner } from '@spartan-ng/helm/spinner';

@Component({
  selector: 'app-movie-details',
  imports: [LucideStar, LucideClock, MovieShowPicker, HlmSpinner],
  templateUrl: './movie-details.html',
  styleUrl: './movie-details.css',
})
export class MovieDetails implements OnInit {
  private movieService = inject(MovieService);

  id = input.required<string>();

  movieData = signal<Movie | undefined>(undefined);

  movieDuration = computed(() => {
    const totalMinutes = this.movieData()?.duration;
    if (!totalMinutes) return '0h 0min';

    const hours = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;

    return `${hours}h ${minutes}min`;
  });

  async ngOnInit() {
    try {
      const data = await this.movieService.getMovieById(this.id());

      if (data) {
        this.movieData.set(data);
      } else {
        console.error('Nie znaleziono filmu o takim ID');
      }
    } catch (error) {
      console.error('Błąd ładowania filmu:', error);
    }
  }
}
