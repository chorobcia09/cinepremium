/** Użytkownik z GET /me i z odpowiedzi logowania (docs/api/frontend-contract.md, „Konto i RODO”). */
export type UserRole = 'client' | 'entry_staff' | 'admin';

export interface User {
  id: number;
  firstName: string;
  lastName: string;
  email: string;
  role: UserRole;
  roleLabel: string;
  emailVerified: boolean;
  isActive: boolean;
}

export interface AuthToken {
  accessToken: string;
  tokenType: string;
  expiresAt: string;
  user: User;
}

/** Strona startowa po zalogowaniu dla każdej roli. */
export const HOME_BY_ROLE: Record<UserRole, string> = {
  client: '/',
  entry_staff: '/entry',
  admin: '/admin',
};
