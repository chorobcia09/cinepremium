import { Routes } from '@angular/router';
import { Home } from './pages/home/home';
import { MovieDetails } from './pages/movie-details/movie-details';
import { SeatPicker } from './pages/seat-picker/seat-picker.component';
import { Login } from './pages/login/login';
import { authGuard } from './guards/auth.guard';
import { CheckoutComponent } from './pages/checkout/checkout.component';
import { ActiveTicketsComponent } from './pages/tickets/active-tickets.component';

export const routes: Routes = [
  { path: '', component: Home },
  {
    path: 'my-tickets',
    component: ActiveTicketsComponent
  },
  { path: 'login', component: Login },
  {
    path: 'show/:id',
    component: SeatPicker, // <--- Tutaj trafia SeatPicker!
    canActivate: [authGuard],
  },
  { path: 'movie/:id', component: MovieDetails },
  { path: 'checkout', component: CheckoutComponent },  // <-- 2. DODAJ TĘ LINIKĘ
];
