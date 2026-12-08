import { useEffect, useState, type FormEvent } from 'react';
import { Save, Trash2 } from 'lucide-react';
import { ApiError } from '../../../shared/api';
import { Button, InlineError, Modal, TextAreaField, TextField } from '../../../shared/ui';
import type { BoardCard, BoardColumn, UpdateCardInput } from '../../../entities/board';

interface EditCardDialogProps {
  card: BoardCard | null;
  columns: BoardColumn[];
  onClose: () => void;
  onSave: (input: UpdateCardInput) => Promise<void>;
  onDelete: () => Promise<void>;
}

function toLocalDateTime(value: string | null): string {
  if (!value) return '';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '';
  return new Date(date.getTime() - date.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
}

function toIsoDate(value: string): string | null {
  return value ? new Date(value).toISOString() : null;
}

export function EditCardDialog({ card, columns, onClose, onSave, onDelete }: EditCardDialogProps) {
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [dueDate, setDueDate] = useState('');
  const [columnId, setColumnId] = useState('');
  const [isSaving, setIsSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    setTitle(card?.title ?? '');
    setDescription(card?.description ?? '');
    setDueDate(toLocalDateTime(card?.due_at ?? null));
    setColumnId(card ? String(card.column_id) : '');
    setError(null);
  }, [card]);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!card) return;
    setIsSaving(true);
    setError(null);
    try {
      await onSave({
        title: title.trim(),
        description: description.trim() || null,
        due_at: toIsoDate(dueDate),
        column_id: Number(columnId),
      });
      onClose();
    } catch (cause) {
      setError(
        cause instanceof ApiError
          ? cause.message
          : 'Не удалось сохранить карточку. Попробуйте ещё раз.',
      );
    } finally {
      setIsSaving(false);
    }
  }

  async function handleDelete() {
    if (!card || !window.confirm(`Удалить карточку «${card.title}»? Это действие нельзя отменить.`))
      return;
    setIsSaving(true);
    setError(null);
    try {
      await onDelete();
      onClose();
    } catch (cause) {
      setError(
        cause instanceof ApiError
          ? cause.message
          : 'Не удалось удалить карточку. Попробуйте ещё раз.',
      );
    } finally {
      setIsSaving(false);
    }
  }

  return (
    <Modal
      description="Обновите описание, срок или переместите задачу в другую колонку."
      onClose={onClose}
      open={card !== null}
      title="Карточка задачи"
    >
      <form className="stack-form" onSubmit={handleSubmit}>
        {error ? <InlineError>{error}</InlineError> : null}
        <TextField
          autoFocus
          label="Название"
          maxLength={200}
          name="title"
          onChange={(event) => setTitle(event.target.value)}
          required
          value={title}
        />
        <TextAreaField
          label="Описание"
          maxLength={20000}
          name="description"
          onChange={(event) => setDescription(event.target.value)}
          placeholder="Добавьте детали…"
          rows={4}
          value={description}
        />
        <div className="edit-card-fields">
          <TextField
            label="Срок выполнения"
            name="due_at"
            onChange={(event) => setDueDate(event.target.value)}
            type="datetime-local"
            value={dueDate}
          />
          {columns.length > 1 ? (
            <div className="field-shell">
              <label className="field-label" htmlFor="card-column">
                Колонка
              </label>
              <select
                className="text-input"
                id="card-column"
                onChange={(event) => setColumnId(event.target.value)}
                value={columnId}
              >
                {columns.map((column) => (
                  <option key={column.id} value={column.id}>
                    {column.name}
                  </option>
                ))}
              </select>
            </div>
          ) : null}
        </div>
        <div className="modal-actions modal-actions--split">
          <Button
            disabled={isSaving}
            icon={<Trash2 size={15} />}
            onClick={handleDelete}
            variant="danger"
          >
            Удалить
          </Button>
          <div className="modal-actions-group">
            <Button disabled={isSaving} onClick={onClose} variant="secondary">
              Отмена
            </Button>
            <Button disabled={isSaving || !title.trim()} icon={<Save size={15} />} type="submit">
              {isSaving ? 'Сохраняем…' : 'Сохранить'}
            </Button>
          </div>
        </div>
      </form>
    </Modal>
  );
}
