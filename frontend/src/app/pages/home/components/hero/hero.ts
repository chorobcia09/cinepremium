import { Component, input } from '@angular/core';
import { HlmBadgeImports } from '@spartan-ng/helm/badge';
import { LucideTicket, LucideCirclePlay } from '@lucide/angular';
import { RouterLink } from '@angular/router';

@Component({
  selector: 'app-hero',
  imports: [HlmBadgeImports, LucideTicket, LucideCirclePlay, RouterLink],
  standalone: true,
  templateUrl: './hero.html',
  styleUrl: './hero.css',
})
export class Hero {
  movieData = input.required<any>();
}
