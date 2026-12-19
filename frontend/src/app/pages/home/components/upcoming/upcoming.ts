import { Component, input } from '@angular/core';
import { UpcomingMovieCard } from '../ui/upcoming-movie-card/upcoming-movie-card';
import { TPipe } from '../../../../core/i18n/t.pipe';

@Component({
  selector: 'app-upcoming',
  imports: [UpcomingMovieCard, TPipe],
  templateUrl: './upcoming.html',
  styleUrl: './upcoming.css',
})
export class Upcoming {
  moviesData = input.required<any>();
}
