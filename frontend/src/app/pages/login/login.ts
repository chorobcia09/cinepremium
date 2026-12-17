import { Component, inject, signal } from '@angular/core';
import { AuthService } from '../../services/auth-service';
import { Router } from '@angular/router';
import { FormsModule } from '@angular/forms';
import { HlmCardImports } from '@spartan-ng/helm/card';
import { HlmButtonImports } from '@spartan-ng/helm/button';

@Component({
  selector: 'app-login',
  imports: [FormsModule, HlmCardImports, HlmButtonImports],
  templateUrl: './login.html',
  styleUrl: './login.css',
})
export class Login {
  private authService = inject(AuthService);
  private router = inject(Router);

  email = signal('');
  password = signal('');
  errorMessage = signal('');

  async onSubmit() {
    const success = await this.authService.login(this.email(), this.password());

    if (success) {
      this.router.navigate(['/']);
    } else {
      this.errorMessage.set('Błędny login lub hasło');
    }
  }
}
