import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { HomeData, MovieService } from '../../services/movie-service';
import { AnalyticsService } from '../../services/analytics.service';
import { Hero } from './components/hero/hero';
import { NowPlaying } from './components/now-playing/now-playing';
import { Upcoming } from './components/upcoming/upcoming';
import { HlmSpinner } from '@spartan-ng/helm/spinner';

@Component({
  selector: 'app-home',
  imports: [Hero, NowPlaying, Upcoming, HlmSpinner],
  templateUrl: './home.html',
  styleUrl: './home.css',
})
export class Home implements OnInit, OnDestroy {
  private movieService = inject(MovieService);
  private analytics = inject(AnalyticsService);
  homeData = signal<HomeData | undefined>(undefined);

  /** Zdarzenie „wizyta” (F41) z czasem na stronie głównej: wysyłane raz, przy wyjściu ze strony albo zamknięciu karty. */
  private visitStart = Date.now();
  private visitSent = false;
  private readonly onPageHide = () => this.sendVisit();

  ngOnInit() {
    window.addEventListener('pagehide', this.onPageHide);
    this.loadHomeData();
  }

  ngOnDestroy() {
    window.removeEventListener('pagehide', this.onPageHide);
    this.sendVisit();
  }

  async loadHomeData() {
    try {
      this.homeData.set(await this.movieService.getHome());
    } catch (error) {
      console.error('Błąd inicjalizacji strony głównej:', error);
    }
  }

  private sendVisit() {
    if (this.visitSent) return;
    this.visitSent = true;
    this.analytics.recordVisit((Date.now() - this.visitStart) / 1000);
  }
}
