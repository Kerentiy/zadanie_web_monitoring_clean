import { useCallback, useEffect, useMemo, useState } from 'react';
import {
  ArrowDownToLine,
  ArrowLeft,
  ArrowRight,
  CalendarDays,
  Check,
  CircleAlert,
  CirclePlus,
  Clock3,
  MoreHorizontal,
  Pencil,
  Plus,
  Trash2,
  Workflow,
} from 'lucide-react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
  boardApi,
  type BoardCard,
  type BoardColumn,
  type BoardWithColumns,
  type CreateCardInput,
  type UpdateCardInput,
} from '../../../entities/board';
import { CreateCardDialog } from '../../../features/create-card';
import { CreateColumnDialog } from '../../../features/create-column';
import { EditCardDialog } from '../../../features/edit-card';
import { ApiError } from '../../../shared/api';
import { formatDate, formatDueDate } from '../../../shared/lib/format';
import { Button, InlineError, LoadingState } from '../../../shared/ui';
import { useWorkspace } from '../../../widgets/workspace-shell';

function taskCountLabel(count: number): string {
  const lastTwo = count % 100;
  const last = count % 10;
  if (last === 1 && lastTwo !== 11) return `${count} задача`;
  if ([2, 3, 4].includes(last) && ![12, 13, 14].includes(lastTwo)) return `${count} задачи`;
  return `${count} задач`;
}

function stageCountLabel(count: number): string {
  const lastTwo = count % 100;
  const last = count % 10;
  if (last === 1 && lastTwo !== 11) return `${count} этап`;
  if ([2, 3, 4].includes(last) && ![12, 13, 14].includes(lastTwo)) return `${count} этапа`;
  return `${count} этапов`;
}

function getErrorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  return 'Не удалось выполнить действие. Попробуйте ещё раз.';
}

export function BoardPage() {
  const { boardId: boardIdParam } = useParams();
  const boardId = Number(boardIdParam);
  const navigate = useNavigate();
  const { refreshBoards } = useWorkspace();
  const [board, setBoard] = useState<BoardWithColumns | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [mutationError, setMutationError] = useState<string | null>(null);
  const [createColumnOpen, setCreateColumnOpen] = useState(false);
  const [createCardColumn, setCreateCardColumn] = useState<BoardColumn | null>(null);
  const [editingCard, setEditingCard] = useState<BoardCard | null>(null);
  const [movingCardId, setMovingCardId] = useState<number | null>(null);

  const loadBoard = useCallback(
    async (showLoading = true) => {
      if (!Number.isSafeInteger(boardId) || boardId < 1) {
        setBoard(null);
        setError('Доска не найдена. Проверьте ссылку или вернитесь к обзору.');
        setIsLoading(false);
        return;
      }
      if (showLoading) setIsLoading(true);
      setError(null);
      try {
        setBoard(await boardApi.get(boardId));
      } catch (cause) {
        setError(getErrorMessage(cause));
        setBoard(null);
      } finally {
        if (showLoading) setIsLoading(false);
      }
    },
    [boardId],
  );

  useEffect(() => {
    void loadBoard();
  }, [loadBoard]);

  const columns = useMemo(
    () => [...(board?.columns ?? [])].sort((left, right) => left.position - right.position),
    [board?.columns],
  );
  const totalCards = columns.reduce((total, column) => total + column.cards.length, 0);

  async function reloadAfterMutation() {
    setMutationError(null);
    await loadBoard(false);
    await refreshBoards();
  }

  async function createColumn(name: string) {
    await boardApi.createColumn(boardId, { name });
    setCreateColumnOpen(false);
    await reloadAfterMutation();
  }

  async function createCard(input: CreateCardInput) {
    if (!createCardColumn) return;
    await boardApi.createCard(createCardColumn.id, input);
    setCreateCardColumn(null);
    await reloadAfterMutation();
  }

  async function saveCard(input: UpdateCardInput) {
    if (!editingCard) return;
    await boardApi.updateCard(editingCard.id, input);
    await reloadAfterMutation();
  }

  async function deleteCard() {
    if (!editingCard) return;
    await boardApi.deleteCard(editingCard.id);
    await reloadAfterMutation();
  }

  async function moveCard(cardId: number, targetColumnId: number) {
    if (movingCardId !== null) return;
    setMovingCardId(cardId);
    setMutationError(null);
    try {
      await boardApi.updateCard(cardId, { column_id: targetColumnId });
      await reloadAfterMutation();
    } catch (cause) {
      setMutationError(getErrorMessage(cause));
    } finally {
      setMovingCardId(null);
    }
  }

  async function renameBoard() {
    if (!board) return;
    const name = window.prompt('Название доски', board.name)?.trim();
    if (!name || name === board.name) return;
    try {
      await boardApi.update(board.id, { name });
      await reloadAfterMutation();
    } catch (cause) {
      setMutationError(getErrorMessage(cause));
    }
  }

  async function deleteBoard() {
    if (
      !board ||
      !window.confirm(
        `Удалить доску «${board.name}» вместе со всеми задачами? Это действие нельзя отменить.`,
      )
    )
      return;
    try {
      await boardApi.delete(board.id);
      await refreshBoards();
      navigate('/');
    } catch (cause) {
      setMutationError(getErrorMessage(cause));
    }
  }

  async function renameColumn(column: BoardColumn) {
    const name = window.prompt('Название колонки', column.name)?.trim();
    if (!name || name === column.name) return;
    try {
      await boardApi.updateColumn(column.id, { name });
      await reloadAfterMutation();
    } catch (cause) {
      setMutationError(getErrorMessage(cause));
    }
  }

  async function deleteColumn(column: BoardColumn) {
    const message = column.cards.length
      ? `Удалить колонку «${column.name}» и ${taskCountLabel(column.cards.length)} внутри? Это действие нельзя отменить.`
      : `Удалить колонку «${column.name}»?`;
    if (!window.confirm(message)) return;
    try {
      await boardApi.deleteColumn(column.id);
      await reloadAfterMutation();
    } catch (cause) {
      setMutationError(getErrorMessage(cause));
    }
  }

  if (isLoading)
    return (
      <div className="page">
        <LoadingState label="Открываем доску…" />
      </div>
    );
  if (!board) {
    return (
      <div className="page board-error-page">
        <header className="page-topbar">
          <Link className="back-link" to="/">
            <ArrowLeft size={16} /> Все доски
          </Link>
        </header>
        <div className="empty-workspace board-load-error">
          <span className="empty-error-icon">
            <CircleAlert size={22} />
          </span>
          <h2>Не получилось открыть доску</h2>
          <p>{error}</p>
          <Button onClick={() => void loadBoard()} variant="secondary">
            Попробовать ещё раз
          </Button>
        </div>
      </div>
    );
  }

  return (
    <div className="page board-page">
      <header className="page-topbar board-topbar">
        <div className="breadcrumbs">
          <Link to="/">Моё пространство</Link>
          <span className="breadcrumb-divider">/</span>
          <strong>{board.name}</strong>
        </div>
        <div className="topbar-right">
          <span className="live-indicator">
            <i /> Изменения сохраняются автоматически
          </span>
          <div className="topbar-date">
            <CalendarDays size={15} /> {formatDate(board.updated_at)}
          </div>
        </div>
      </header>

      <section className="board-heading">
        <div className="board-heading-main">
          <Link aria-label="Вернуться к обзору" className="board-back-button" to="/">
            <ArrowLeft size={17} />
          </Link>
          <div className="board-heading-title">
            <span className="eyebrow">ПРОЕКТ · ДОСКА</span>
            <h1>{board.name}</h1>
            <p>{board.description?.trim() || 'Пространство для планов, задач и хороших идей.'}</p>
          </div>
        </div>
        <div className="board-heading-actions">
          <div className="board-overview-chip">
            <span className="board-overview-icon">
              <Workflow size={15} />
            </span>
            {stageCountLabel(columns.length)}
          </div>
          <div className="board-overview-chip">
            <span className="board-overview-icon board-overview-icon--green">
              <Check size={15} />
            </span>
            {taskCountLabel(totalCards)}
          </div>
          <details className="more-menu board-more-menu">
            <summary aria-label="Действия с доской">
              <MoreHorizontal size={19} />
            </summary>
            <div className="more-menu-popover">
              <button onClick={() => void renameBoard()} type="button">
                <Pencil size={15} /> Переименовать
              </button>
              <button className="menu-danger" onClick={() => void deleteBoard()} type="button">
                <Trash2 size={15} /> Удалить доску
              </button>
            </div>
          </details>
        </div>
      </section>

      <section className="board-toolbar">
        <div className="board-toolbar-left">
          <span className="board-view-icon">
            <Workflow size={16} />
          </span>
          <strong>Канбан</strong>
          <span className="toolbar-divider" />
          <span className="board-update-caption">
            Обновлено {formatDate(board.updated_at, { hour: '2-digit', minute: '2-digit' })}
          </span>
        </div>
        <div className="board-toolbar-right">
          <span className="drag-hint">
            <ArrowDownToLine size={14} /> Перетащите карточку в другой этап
          </span>
          <Button icon={<Plus size={15} />} onClick={() => setCreateColumnOpen(true)} size="sm">
            Добавить колонку
          </Button>
        </div>
      </section>

      {mutationError ? <InlineError>{mutationError}</InlineError> : null}

      {columns.length === 0 ? (
        <div className="board-empty-columns">
          <div className="board-empty-illustration">
            <div />
            <div />
            <div />
          </div>
          <span className="eyebrow">ВАШ ПЛАН — С ЧИСТОГО ЛИСТА</span>
          <h2>Добавьте первый этап</h2>
          <p>Разделите работу на этапы — например, «К выполнению», «В работе» и «Готово».</p>
          <Button icon={<CirclePlus size={16} />} onClick={() => setCreateColumnOpen(true)}>
            Добавить первую колонку
          </Button>
        </div>
      ) : (
        <div aria-label="Колонки доски" className="kanban-scroll-area">
          <div className="kanban-columns">
            {columns.map((column, index) => (
              <section
                aria-label={column.name}
                className={`kanban-column kanban-column--${index % 4}`}
                key={column.id}
                onDragOver={(event) => event.preventDefault()}
                onDrop={(event) => {
                  event.preventDefault();
                  const cardId = Number(event.dataTransfer.getData('text/plain'));
                  if (cardId) void moveCard(cardId, column.id);
                }}
              >
                <header className="column-header">
                  <div className="column-title-wrap">
                    <span className={`column-status-dot column-status-dot--${index % 4}`} />
                    <h2>{column.name}</h2>
                    <span className="column-task-count">{column.cards.length}</span>
                  </div>
                  <details className="more-menu column-more-menu">
                    <summary aria-label={`Действия для колонки ${column.name}`}>
                      <MoreHorizontal size={17} />
                    </summary>
                    <div className="more-menu-popover">
                      <button onClick={() => void renameColumn(column)} type="button">
                        <Pencil size={14} /> Переименовать
                      </button>
                      <button
                        className="menu-danger"
                        onClick={() => void deleteColumn(column)}
                        type="button"
                      >
                        <Trash2 size={14} /> Удалить колонку
                      </button>
                    </div>
                  </details>
                </header>
                <div className="column-card-list">
                  {[...column.cards]
                    .sort((left, right) => left.position - right.position)
                    .map((card) => (
                      <button
                        aria-label={`Открыть карточку ${card.title}`}
                        className={`task-card${movingCardId === card.id ? ' is-moving' : ''}`}
                        draggable
                        key={card.id}
                        onClick={() => setEditingCard(card)}
                        onDragStart={(event) => {
                          event.dataTransfer.effectAllowed = 'move';
                          event.dataTransfer.setData('text/plain', String(card.id));
                        }}
                        type="button"
                      >
                        <span className={`task-card-accent task-card-accent--${index % 4}`} />
                        <span className="task-card-title">{card.title}</span>
                        {card.description?.trim() ? (
                          <span className="task-card-description">{card.description}</span>
                        ) : null}
                        <span className="task-card-meta">
                          {card.due_at ? (
                            (() => {
                              const dueDate = formatDueDate(card.due_at);
                              return (
                                <span
                                  className={`due-chip${dueDate.isOverdue ? ' is-overdue' : ''}`}
                                >
                                  <Clock3 size={13} />
                                  {dueDate.label}
                                </span>
                              );
                            })()
                          ) : (
                            <span className="task-card-type">
                              <span /> Задача
                            </span>
                          )}
                          <span className="task-card-open">
                            <ArrowRight size={14} />
                          </span>
                        </span>
                      </button>
                    ))}
                  {column.cards.length === 0 ? (
                    <div className="column-empty">Пока нет задач. Добавьте первую.</div>
                  ) : null}
                </div>
                <button
                  className="add-task-button"
                  onClick={() => setCreateCardColumn(column)}
                  type="button"
                >
                  <Plus size={15} /> Добавить карточку
                </button>
              </section>
            ))}
            <button
              className="kanban-add-column"
              onClick={() => setCreateColumnOpen(true)}
              type="button"
            >
              <span>
                <Plus size={17} />
              </span>{' '}
              Добавить колонку
            </button>
          </div>
        </div>
      )}

      <footer className="board-footer">
        <span>
          <span className="footer-sparkle">✦</span> Небольшой прогресс каждый день складывается в
          большой результат.
        </span>
        <Link to="/">
          К обзору досок <ArrowRight size={14} />
        </Link>
      </footer>

      <CreateColumnDialog
        onClose={() => setCreateColumnOpen(false)}
        onCreate={createColumn}
        open={createColumnOpen}
      />
      <CreateCardDialog
        columnName={createCardColumn?.name ?? ''}
        onClose={() => setCreateCardColumn(null)}
        onCreate={createCard}
        open={createCardColumn !== null}
      />
      <EditCardDialog
        card={editingCard}
        columns={columns}
        onClose={() => setEditingCard(null)}
        onDelete={deleteCard}
        onSave={saveCard}
      />
    </div>
  );
}
