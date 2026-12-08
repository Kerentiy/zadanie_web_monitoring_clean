import { useState, type FormEvent } from 'react';
import { ArrowRight, Eye, EyeOff, LockKeyhole, Mail } from 'lucide-react';
import { ApiError } from '../../../shared/api';
import { Button, InlineError, TextField } from '../../../shared/ui';

export type AuthMode = 'login' | 'register';

interface AuthFormProps {
  mode: AuthMode;
  onSubmit: (email: string, password: string, confirmation: string) => Promise<void>;
}

export function AuthForm({ mode, onSubmit }: AuthFormProps) {
  const isRegister = mode === 'register';
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [passwordVisible, setPasswordVisible] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError(null);
    setFieldErrors({});

    if (isRegister && password.length < 8) {
      setFieldErrors({ password: 'Пароль должен содержать не менее 8 символов.' });
      return;
    }
    if (isRegister && password !== confirmation) {
      setFieldErrors({ password_confirmation: 'Пароли не совпадают.' });
      return;
    }

    setIsSubmitting(true);
    try {
      await onSubmit(email.trim(), password, confirmation);
    } catch (cause) {
      if (cause instanceof ApiError) {
        setError(cause.message);
        setFieldErrors(cause.details ?? {});
      } else {
        setError('Не удалось связаться с сервером. Попробуйте ещё раз.');
      }
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <form className="auth-form" onSubmit={handleSubmit}>
      {error ? <InlineError>{error}</InlineError> : null}
      <TextField
        autoComplete="email"
        autoFocus
        error={fieldErrors.email}
        label="Электронная почта"
        maxLength={254}
        name="email"
        onChange={(event) => setEmail(event.target.value)}
        placeholder="you@example.com"
        required
        type="email"
        value={email}
      />
      <div className="password-wrap">
        <TextField
          autoComplete={isRegister ? 'new-password' : 'current-password'}
          error={fieldErrors.password}
          label="Пароль"
          maxLength={128}
          minLength={isRegister ? 8 : undefined}
          name="password"
          onChange={(event) => setPassword(event.target.value)}
          placeholder={isRegister ? 'Не менее 8 символов' : 'Введите пароль'}
          required
          type={passwordVisible ? 'text' : 'password'}
          value={password}
        />
        <button
          aria-label={passwordVisible ? 'Скрыть пароль' : 'Показать пароль'}
          className="password-toggle"
          onClick={() => setPasswordVisible((visible) => !visible)}
          type="button"
        >
          {passwordVisible ? <EyeOff size={17} /> : <Eye size={17} />}
        </button>
      </div>
      {isRegister ? (
        <TextField
          autoComplete="new-password"
          error={fieldErrors.password_confirmation}
          label="Повторите пароль"
          maxLength={128}
          name="password_confirmation"
          onChange={(event) => setConfirmation(event.target.value)}
          placeholder="Введите пароль ещё раз"
          required
          type="password"
          value={confirmation}
        />
      ) : null}
      <div className="auth-form-note">
        {isRegister ? <LockKeyhole size={15} /> : <Mail size={15} />}
        <span>
          {isRegister
            ? 'Ваши данные защищены и не видны другим участникам.'
            : 'Мы не будем передавать ваш адрес третьим лицам.'}
        </span>
      </div>
      <Button className="auth-submit" disabled={isSubmitting} fullWidth size="lg" type="submit">
        {isSubmitting ? 'Подождите…' : isRegister ? 'Создать аккаунт' : 'Войти в пространство'}
        {!isSubmitting ? <ArrowRight aria-hidden="true" size={17} /> : null}
      </Button>
    </form>
  );
}
