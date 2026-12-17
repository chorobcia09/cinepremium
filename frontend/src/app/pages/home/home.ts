import { Component, inject, signal } from '@angular/core';
import { Movie, MovieService } from '../../services/movie-service';
import { Hero } from './components/hero/hero';
import { NowPlaying } from './components/now-playing/now-playing';
import { Upcoming } from './components/upcoming/upcoming';
import { LoyaltyClub } from './components/loyalty-club/loyalty-club';
import { HlmSpinner } from '@spartan-ng/helm/spinner';

interface HomeData {
  hero: Movie;
  nowPlaying: Movie[];
  upcoming: Movie[];
}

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
      const heroData = await this.movieService.getHero();
      const nowPlayingData = await this.movieService.getNowPlaying();
      const upcomingData = await this.movieService.getUpcoming();

      if (heroData && nowPlayingData && upcomingData) {
        this.homeData.set({
          hero: heroData,
          nowPlaying: nowPlayingData,
          upcoming: upcomingData,
        });
      }
    } catch (error) {
      console.error('Błąd inicjalizacji strony głównej:', error);
    }
  }
}
