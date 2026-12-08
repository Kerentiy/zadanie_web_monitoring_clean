import { useMemo, useState } from 'react';
import {
  ArrowRight,
  ArrowUpRight,
  CalendarDays,
  CirclePlus,
  LayoutDashboard,
  Plus,
  Search,
  Sparkles,
  Workflow,
} from 'lucide-react';
import { Link } from 'react-router-dom';
import { formatDate, relativeGreeting } from '../../../shared/lib/format';
import { Button, InlineError, LoadingState } from '../../../shared/ui';
import { useWorkspace } from '../../../widgets/workspace-shell';

const boardThemes = ['lavender', 'peach', 'mint', 'blue', 'rose'];

function boardCountLabel(count: number): string {
  if (count % 10 === 1 && count % 100 !== 11) return `${count} доска`;
  if ([2, 3, 4].includes(count % 10) && ![12, 13, 14].includes(count % 100))
    return `${count} доски`;
  return `${count} досок`;
}

export function DashboardPage() {
  const { boards, boardsLoading, boardError, refreshBoards, openCreateBoard } = useWorkspace();
  const [search, setSearch] = useState('');
  const filteredBoards = useMemo(
    () => boards.filter((board) => board.name.toLowerCase().includes(search.toLowerCase())),
    [boards, search],
  );

  return (
    <div className="page dashboard-page">
      <header className="page-topbar">
        <div className="breadcrumbs">
          <span>ПРОСТРАНСТВО</span>
          <span className="breadcrumb-divider">/</span>
          <strong>Обзор</strong>
        </div>
        <div className="topbar-right">
          <span className="live-indicator">
            <i /> Все изменения сохранены
          </span>
          <div className="topbar-date">
            <CalendarDays size={15} />{' '}
            {formatDate(new Date().toISOString(), {
              weekday: 'short',
              day: 'numeric',
              month: 'short',
            })}
          </div>
        </div>
      </header>

      <section className="welcome-hero">
        <div className="welcome-copy">
          <span className="eyebrow eyebrow--light">
            <Sparkles size={14} /> ВАШЕ ПРОСТРАНСТВО
          </span>
          <h1>
            {relativeGreeting()},<br />
            давайте наведём порядок.
          </h1>
          <p>Все проекты и задачи — в одном месте. Выберите доску или начните новую.</p>
          <Button
            className="hero-cta"
            icon={<Plus size={17} />}
            onClick={openCreateBoard}
            size="lg"
          >
            Создать доску
          </Button>
        </div>
        <div aria-hidden="true" className="hero-art">
          <div className="hero-art-glow" />
          <div className="hero-board-card hero-board-card--back">
            <span />
            <i />
            <i />
          </div>
          <div className="hero-board-card hero-board-card--front">
            <div className="hero-card-top">
              <span className="hero-card-dot" />
              <span>Сегодня в фокусе</span>
              <Sparkles size={13} />
            </div>
            <div className="hero-check-row">
              <span className="hero-check is-done">✓</span>
              <i>План на неделю</i>
            </div>
            <div className="hero-check-row">
              <span className="hero-check">2</span>
              <i>Дизайн главной страницы</i>
            </div>
            <div className="hero-check-row">
              <span className="hero-check">3</span>
              <i>Обсудить идеи с командой</i>
            </div>
            <div className="hero-progress">
              <span />
              <strong>2 из 4 готовы</strong>
            </div>
          </div>
          <div className="hero-sticker">
            <Workflow size={18} />
            <span>
              Всё
              <br />
              на местах
            </span>
          </div>
        </div>
        <div className="hero-orbit hero-orbit--one" />
        <div className="hero-orbit hero-orbit--two" />
      </section>

      <section className="dashboard-section dashboard-summary-row">
        <div className="section-intro">
          <span className="section-icon">
            <LayoutDashboard size={16} />
          </span>
          <div>
            <strong>Рабочая область</strong>
            <span>Ваши проекты в одном взгляде</span>
          </div>
        </div>
        <div className="summary-chips">
          <span className="summary-chip">
            <b>{boards.length}</b> {boards.length === 1 ? 'доска' : 'досок'}
          </span>
          <span className="summary-chip">
            <i className="summary-dot" />
            Личное пространство
          </span>
        </div>
      </section>

      <section className="dashboard-section boards-section">
        <div className="section-heading">
          <div>
            <span className="eyebrow">ПРОЕКТЫ</span>
            <h2>
              Ваши доски <span>{boardCountLabel(boards.length)}</span>
            </h2>
          </div>
          <div className="board-controls">
            <label className="board-search">
              <Search size={16} />
              <input
                aria-label="Поиск досок"
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Найти доску"
                value={search}
              />
            </label>
            <Button icon={<CirclePlus size={16} />} onClick={openCreateBoard} variant="secondary">
              Новая доска
            </Button>
          </div>
        </div>

        {boardError ? (
          <div className="dashboard-load-error">
            <InlineError>{boardError}</InlineError>
            <Button onClick={() => void refreshBoards()} variant="secondary">
              Повторить
            </Button>
          </div>
        ) : null}
        {boardsLoading && boards.length === 0 ? (
          <LoadingState label="Загружаем ваши доски…" />
        ) : null}
        {!boardsLoading && filteredBoards.length === 0 && boards.length > 0 ? (
          <div className="empty-search">
            <Search size={21} />
            <strong>Досок не найдено</strong>
            <span>Попробуйте изменить поисковый запрос.</span>
          </div>
        ) : null}
        {!boardsLoading && !boardError && boards.length === 0 ? (
          <div className="empty-workspace">
            <div className="empty-illustration">
              <div className="empty-illustration-card">
                <span />
                <i />
                <i />
                <i />
              </div>
              <span className="empty-illustration-plus">
                <Plus size={17} />
              </span>
            </div>
            <span className="eyebrow">НАЧНЁМ С ЧИСТОГО ЛИСТА</span>
            <h3>Пока здесь тихо</h3>
            <p>Создайте первую доску — и разложите идеи по полочкам. Это займёт всего минуту.</p>
            <Button icon={<Plus size={16} />} onClick={openCreateBoard}>
              Создать первую доску
            </Button>
          </div>
        ) : null}

        {filteredBoards.length > 0 ? (
          <div className="board-grid">
            {filteredBoards.map((board, index) => (
              <Link
                className={`board-card board-card--${boardThemes[index % boardThemes.length]}`}
                key={board.id}
                to={`/boards/${board.id}`}
              >
                <div className="board-card-art">
                  <div className="board-art-shape board-art-shape--one" />
                  <div className="board-art-shape board-art-shape--two" />
                  <div className="board-art-mini-board">
                    <span />
                    <i />
                    <i />
                    <i />
                  </div>
                  <span className="board-art-arrow">
                    <ArrowUpRight size={17} />
                  </span>
                </div>
                <div className="board-card-info">
                  <span className="board-card-kicker">ПРОЕКТ · ДОСКА</span>
                  <h3>{board.name}</h3>
                  <p>{board.description?.trim() || 'Задачи, планы и идеи проекта.'}</p>
                  <div className="board-card-footer">
                    <span>
                      <CalendarDays size={14} /> Обновлена {formatDate(board.updated_at)}
                    </span>
                    <span className="board-card-open">
                      <ArrowRight size={15} />
                    </span>
                  </div>
                </div>
              </Link>
            ))}
            <button className="board-create-card" onClick={openCreateBoard} type="button">
              <span className="board-create-icon">
                <Plus size={19} />
              </span>
              <strong>Создать новую доску</strong>
              <span>Новый проект начинается с идеи</span>
            </button>
          </div>
        ) : null}
      </section>

      <footer className="dashboard-footer">
        <span>Сделано для ясных мыслей и спокойной работы.</span>
        <button className="dashboard-footer-action" onClick={openCreateBoard} type="button">
          Создать новую доску <ArrowRight size={14} />
        </button>
      </footer>
    </div>
  );
}
