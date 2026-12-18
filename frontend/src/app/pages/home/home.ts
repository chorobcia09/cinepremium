import { Component, inject, signal } from '@angular/core';
import { HomeData, MovieService } from '../../services/movie-service';
import { Hero } from './components/hero/hero';
import { NowPlaying } from './components/now-playing/now-playing';
import { Upcoming } from './components/upcoming/upcoming';
import { LoyaltyClub } from './components/loyalty-club/loyalty-club';
import { HlmSpinner } from '@spartan-ng/helm/spinner';

@Component({
  selector: 'app-home',
  imports: [Hero, NowPlaying, Upcoming, LoyaltyClub, HlmSpinner],
  templateUrl: './home.html',
  styleUrl: './home.css',
})
export class Home {
  private movieService = inject(MovieService);
  homeData = signal<HomeData | undefined>(undefined);

  ngOnInit() {
    this.loadHomeData();
  }

  async loadHomeData() {
    try {
      this.homeData.set(await this.movieService.getHome());
    } catch (error) {
      console.error('Błąd inicjalizacji strony głównej:', error);
    }
  }
}
