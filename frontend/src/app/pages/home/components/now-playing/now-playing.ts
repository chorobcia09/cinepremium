import { Component, input } from '@angular/core';
import { HlmCarouselImports } from '@spartan-ng/helm/carousel';
import { MovieCard } from '../ui/movie-card/movie-card';
import { TPipe } from '../../../../core/i18n/t.pipe';

@Component({
  selector: 'app-now-playing',
  imports: [HlmCarouselImports, MovieCard, TPipe],
  templateUrl: './now-playing.html',
  styleUrl: './now-playing.css',
})
export class NowPlaying {
  moviesData = input.required<any>();
}
