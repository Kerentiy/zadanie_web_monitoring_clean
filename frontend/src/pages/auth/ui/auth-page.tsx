import { ArrowLeft, PanelsTopLeft, Sparkles } from 'lucide-react';
import { Link } from 'react-router-dom';
import { AuthForm, type AuthMode } from '../../../features/auth-form';

interface AuthPageProps {
  mode: AuthMode;
  onSubmit: (email: string, password: string, confirmation: string) => Promise<void>;
}

export function AuthPage({ mode, onSubmit }: AuthPageProps) {
  const isRegister = mode === 'register';

  return (
    <main className="auth-page">
      <section className="auth-story">
        <Link aria-label="Поток — ко входу" className="brand brand--light" to="/login">
          <span className="brand-mark">
            <PanelsTopLeft size={19} strokeWidth={2.5} />
          </span>
          <span>поток</span>
        </Link>
        <div className="auth-story-copy">
          <span className="eyebrow eyebrow--light">
            <Sparkles size={14} /> ПЛАНИРУЙТЕ С ЛЁГКОСТЬЮ
          </span>
          <h1>Хорошая работа начинается с ясного плана.</h1>
          <p>
            Соберите задачи, идеи и команду в одном пространстве. Спокойно двигайтесь от мысли к
            результату.
          </p>
        </div>
        <div className="auth-story-card" aria-hidden="true">
          <div className="auth-story-card-head">
            <span className="story-dot story-dot--purple" />
            <span className="story-dot story-dot--orange" />
            <span className="story-dot story-dot--green" />
          </div>
          <div className="story-preview-title">
            Запуск нового продукта <span>↗</span>
          </div>
          <div className="story-preview-columns">
            <div>
              <span>ИДЕИ</span>
              <i />
              <i />
            </div>
            <div>
              <span>В РАБОТЕ</span>
              <i />
              <i />
            </div>
            <div>
              <span>ГОТОВО</span>
              <i />
            </div>
          </div>
        </div>
        <span className="auth-story-foot">Меньше хаоса. Больше движения.</span>
      </section>

      <section className="auth-panel">
        <div className="auth-panel-top">
          <Link className="auth-back" to={isRegister ? '/login' : '/register'}>
            <ArrowLeft size={16} /> {isRegister ? 'Ко входу' : 'Создать аккаунт'}
          </Link>
          <span className="auth-panel-caption">Ваше рабочее пространство</span>
        </div>
        <div className="auth-box">
          <div className="auth-mobile-brand">
            <span className="brand-mark">
              <PanelsTopLeft size={18} />
            </span>
            <span>поток</span>
          </div>
          <span className="eyebrow">
            {isRegister ? 'НАЧНИТЕ СЕГОДНЯ' : 'С РАДОСТЬЮ СНОВА ВИДИМ'}
          </span>
          <h2>{isRegister ? 'Создайте аккаунт' : 'С возвращением'}</h2>
          <p className="auth-intro">
            {isRegister
              ? 'Пара минут — и можно собирать своё пространство задач.'
              : 'Войдите, чтобы продолжить работу над своими досками.'}
          </p>
          <AuthForm mode={mode} onSubmit={onSubmit} />
          <p className="auth-switch">
            {isRegister ? 'Уже есть аккаунт?' : 'Впервые в Потоке?'}{' '}
            <Link to={isRegister ? '/login' : '/register'}>
              {isRegister ? 'Войти' : 'Создать аккаунт'}
            </Link>
          </p>
        </div>
        <div className="auth-legal">
          Продолжая, вы соглашаетесь с условиями использования сервиса.
        </div>
      </section>
    </main>
  );
}
