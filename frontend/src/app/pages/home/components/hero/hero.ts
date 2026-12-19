import { Component, computed, inject, input } from '@angular/core';
import { HlmBadgeImports } from '@spartan-ng/helm/badge';
import { LucideTicket, LucideCirclePlay, LucideStar } from '@lucide/angular';
import { RouterLink } from '@angular/router';
import { formatRating } from '../../../../core/rating';
import { I18nService } from '../../../../core/i18n/i18n.service';
import { TPipe } from '../../../../core/i18n/t.pipe';

@Component({
  selector: 'app-hero',
  imports: [HlmBadgeImports, LucideTicket, LucideCirclePlay, LucideStar, RouterLink, TPipe],
  standalone: true,
  templateUrl: './hero.html',
  styleUrl: './hero.css',
})
export class Hero {
  private i18n = inject(I18nService);
  movieData = input.required<any>();
  readonly rating = computed(() => formatRating(this.movieData().rate));
  readonly duration = computed(() => {
    const total = Number(this.movieData().duration) || 0;
    return total > 0 ? this.i18n.t('movie.durationValue', { h: Math.floor(total / 60), m: total % 60 }) : null;
  });
}
