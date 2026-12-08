import { useState } from 'react';
import {
  ArrowUpRight,
  ChevronDown,
  LayoutDashboard,
  LogOut,
  PanelsTopLeft,
  Plus,
  Search,
  Sparkles,
  X,
} from 'lucide-react';
import { Link, NavLink, useLocation } from 'react-router-dom';
import type { Board } from '../../../entities/board';
import type { User } from '../../../entities/user';
import { initials } from '../../../shared/lib/format';

interface SidebarProps {
  boards: Board[];
  boardsLoading: boolean;
  user: User;
  onCreateBoard: () => void;
  onLogout: () => Promise<void>;
}

export function Sidebar({ boards, boardsLoading, user, onCreateBoard, onLogout }: SidebarProps) {
  const [search, setSearch] = useState('');
  const [searchOpen, setSearchOpen] = useState(false);
  const location = useLocation();
  const filteredBoards = boards.filter((board) =>
    board.name.toLowerCase().includes(search.toLowerCase()),
  );

  async function handleLogout() {
    try {
      await onLogout();
    } catch {
      window.alert('Не удалось завершить сессию. Проверьте соединение и попробуйте ещё раз.');
    }
  }

  return (
    <aside className="sidebar">
      <div className="sidebar-top">
        <Link aria-label="Поток — обзор" className="brand" to="/">
          <span className="brand-mark">
            <PanelsTopLeft size={19} strokeWidth={2.5} />
          </span>
          <span className="brand-word">поток</span>
          <span className="brand-beta">beta</span>
        </Link>
      </div>

      <div className="workspace-switcher">
        <div className="workspace-avatar">{initials(user.email)}</div>
        <div className="workspace-switcher-copy">
          <strong>Моё пространство</strong>
          <span>Личный план</span>
        </div>
        <ChevronDown aria-hidden="true" className="workspace-switcher-chevron" size={15} />
      </div>

      <nav aria-label="Основная навигация" className="sidebar-nav">
        <NavLink
          className={({ isActive }) =>
            `sidebar-link${isActive && location.pathname === '/' ? ' is-active' : ''}`
          }
          end
          to="/"
        >
          <LayoutDashboard size={17} />
          <span>Обзор</span>
          <span className="sidebar-shortcut">⌘ 1</span>
        </NavLink>
        <button className="sidebar-link" onClick={onCreateBoard} type="button">
          <Plus size={17} />
          <span>Новая доска</span>
        </button>
      </nav>

      <div className="sidebar-section-head">
        <div className="sidebar-section-title">
          <span>ВАШИ ДОСКИ</span>
          <span className="board-count">{boards.length}</span>
        </div>
        <div className="sidebar-search-actions">
          {searchOpen ? (
            <div className="sidebar-search">
              <Search size={14} />
              <input
                aria-label="Найти доску"
                autoFocus
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Поиск"
                value={search}
              />
              <button
                aria-label="Закрыть поиск"
                onClick={() => {
                  setSearchOpen(false);
                  setSearch('');
                }}
                type="button"
              >
                <X size={14} />
              </button>
            </div>
          ) : (
            <button
              aria-label="Найти доску"
              className="sidebar-mini-button"
              onClick={() => setSearchOpen(true)}
              type="button"
            >
              <Search size={15} />
            </button>
          )}
          <button
            aria-label="Создать доску"
            className="sidebar-mini-button"
            onClick={onCreateBoard}
            type="button"
          >
            <Plus size={15} />
          </button>
        </div>
      </div>

      <div className="sidebar-board-list">
        {boardsLoading && boards.length === 0 ? (
          <div className="sidebar-loading">
            <span />
            <span />
            <span />
          </div>
        ) : null}
        {!boardsLoading && filteredBoards.length === 0 ? (
          <div className="sidebar-empty">
            {search ? 'Ничего не найдено' : 'Здесь появятся ваши доски'}
          </div>
        ) : null}
        {filteredBoards.map((board, index) => (
          <Link
            className={`sidebar-board${location.pathname === `/boards/${board.id}` ? ' is-active' : ''}`}
            key={board.id}
            to={`/boards/${board.id}`}
          >
            <span className={`board-color board-color--${index % 5}`} />
            <span className="sidebar-board-name">{board.name}</span>
            <ArrowUpRight className="sidebar-board-open" size={14} />
          </Link>
        ))}
      </div>

      <div className="sidebar-spacer" />
      <div className="sidebar-tip">
        <span className="tip-icon">
          <Sparkles size={16} />
        </span>
        <div>
          <strong>Маленький шаг — тоже шаг</strong>
          <span>Добавьте задачу и двигайтесь дальше.</span>
        </div>
      </div>
      <div className="sidebar-user">
        <div className="user-avatar">{initials(user.email)}</div>
        <div className="sidebar-user-copy">
          <strong>{user.email.split('@')[0]}</strong>
          <span>{user.email}</span>
        </div>
        <button
          aria-label="Выйти из аккаунта"
          className="sidebar-logout"
          onClick={() => void handleLogout()}
          title="Выйти"
          type="button"
        >
          <LogOut size={16} />
        </button>
      </div>
    </aside>
  );
}
