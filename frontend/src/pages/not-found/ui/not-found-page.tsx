import { ArrowLeft, CircleHelp } from 'lucide-react';
import { Link } from 'react-router-dom';

export function NotFoundPage() {
  return (
    <main className="not-found-page">
      <span className="not-found-icon">
        <CircleHelp size={28} />
      </span>
      <span className="eyebrow">СТРАНИЦА НЕ НАЙДЕНА</span>
      <h1>Похоже, эта страница потерялась.</h1>
      <p>Возможно, ссылка устарела или адрес был введён с ошибкой.</p>
      <Link className="button button--primary" to="/">
        <ArrowLeft size={16} /> Вернуться в пространство
      </Link>
    </main>
  );
}
