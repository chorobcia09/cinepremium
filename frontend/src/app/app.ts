import { Component } from '@angular/core';
import { AdvisorWidget } from './components/advisor/advisor-widget';
import { RouterOutlet } from '@angular/router';
import { Header } from './components/header/header';
import { Toaster } from './components/toaster/toaster';
import { LoadingBar } from './components/loading-bar/loading-bar';
import { TPipe } from './core/i18n/t.pipe';

@Component({
  selector: 'app-root',
  imports: [RouterOutlet, Header, Toaster, LoadingBar, TPipe, AdvisorWidget],
  templateUrl: './app.html',
  styleUrl: './app.css',
})
export class App {}
