import { Component, computed, input } from '@angular/core';
import { formatRating } from '../../../../../core/rating';
import { RouterLink } from '@angular/router';
import { LucideStar } from '@lucide/angular';

@Component({
  selector: 'app-movie-card',
  imports: [LucideStar, RouterLink],
  templateUrl: './movie-card.html',
  styleUrl: './movie-card.css',
})
export class MovieCard {
  movieData = input.required<any>();
  rating = computed(() => formatRating(this.movieData().rate));
}
