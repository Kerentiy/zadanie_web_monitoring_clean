import { apiRequest, resetCsrfToken } from '../../../shared/api';
import type { User } from './types';

interface AuthResponse {
  user: User;
  csrf_token: string;
}

export const authApi = {
  getCsrfToken: () => apiRequest<{ csrf_token: string }>('/api/auth/csrf'),
  me: () => apiRequest<{ user: User }>('/api/auth/me'),
  login: (email: string, password: string) =>
    apiRequest<AuthResponse>('/api/auth/login', {
      method: 'POST',
      body: { email, password },
    }),
  register: (email: string, password: string, passwordConfirmation: string) =>
    apiRequest<AuthResponse>('/api/auth/register', {
      method: 'POST',
      body: { email, password, password_confirmation: passwordConfirmation },
    }),
  logout: async () => {
    await apiRequest<void>('/api/auth/logout', { method: 'POST' });
    resetCsrfToken();
  },
};
