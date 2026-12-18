import { Routes } from '@angular/router';
import { Home } from './pages/home/home';
import { MovieDetails } from './pages/movie-details/movie-details';
import { SeatPicker } from './pages/seat-picker/seat-picker.component';
import { Login } from './pages/login/login';
import { authGuard } from './guards/auth.guard';
import { CheckoutComponent } from './pages/checkout/checkout.component';
import { ActiveTicketsComponent } from './pages/tickets/active-tickets.component';
import { PaymentResultComponent } from './pages/payment-result/payment-result.component';

export const routes: Routes = [
  { path: '', component: Home },
  {
    path: 'my-tickets',
    component: ActiveTicketsComponent,
    canActivate: [authGuard],
  },
  { path: 'login', component: Login },
  {
    path: 'show/:id',
    component: SeatPicker, // plan sali seansu (screeningId)
    canActivate: [authGuard],
  },
  { path: 'movie/:id', component: MovieDetails },
  { path: 'checkout', component: CheckoutComponent, canActivate: [authGuard] },
  // strona powrotu z bramki płatności (FR-PAY-07): {FRONTEND_URL}/orders/{id}/payment-result
  { path: 'orders/:id/payment-result', component: PaymentResultComponent, canActivate: [authGuard] },
];
