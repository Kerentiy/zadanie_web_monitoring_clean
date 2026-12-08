import { useState, type FormEvent } from 'react';
import { CalendarDays, Plus } from 'lucide-react';
import { ApiError } from '../../../shared/api';
import { Button, InlineError, Modal, TextAreaField, TextField } from '../../../shared/ui';
import type { CreateCardInput } from '../../../entities/board';

interface CreateCardDialogProps {
  open: boolean;
  columnName: string;
  onClose: () => void;
  onCreate: (input: CreateCardInput) => Promise<void>;
}

function toIsoDate(value: string): string | null {
  return value ? new Date(value).toISOString() : null;
}

export function CreateCardDialog({ open, columnName, onClose, onCreate }: CreateCardDialogProps) {
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [dueDate, setDueDate] = useState('');
  const [isSaving, setIsSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  function close() {
    if (isSaving) return;
    setTitle('');
    setDescription('');
    setDueDate('');
    setError(null);
    onClose();
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setIsSaving(true);
    setError(null);
    try {
      await onCreate({
        title: title.trim(),
        description: description.trim() || null,
        due_at: toIsoDate(dueDate),
      });
      setTitle('');
      setDescription('');
      setDueDate('');
    } catch (cause) {
      setError(
        cause instanceof ApiError
          ? cause.message
          : 'Не удалось создать карточку. Попробуйте ещё раз.',
      );
    } finally {
      setIsSaving(false);
    }
  }

  return (
    <Modal
      description={`Карточка будет добавлена в колонку «${columnName}».`}
      onClose={close}
      open={open}
      title="Новая карточка"
    >
      <form className="stack-form" onSubmit={handleSubmit}>
        {error ? <InlineError>{error}</InlineError> : null}
        <TextField
          autoFocus
          label="Название задачи"
          maxLength={200}
          name="title"
          onChange={(event) => setTitle(event.target.value)}
          placeholder="Что нужно сделать?"
          required
          value={title}
        />
        <TextAreaField
          label="Описание"
          maxLength={20000}
          name="description"
          onChange={(event) => setDescription(event.target.value)}
          placeholder="Добавьте детали, чтобы команде было понятнее…"
          rows={4}
          value={description}
        />
        <TextField
          label="Срок выполнения"
          name="due_at"
          onChange={(event) => setDueDate(event.target.value)}
          type="datetime-local"
          value={dueDate}
        />
        <div className="modal-actions">
          <Button onClick={close} variant="secondary">
            Отмена
          </Button>
          <Button disabled={isSaving || !title.trim()} icon={<Plus size={16} />} type="submit">
            {isSaving ? 'Добавляем…' : 'Создать карточку'}
          </Button>
        </div>
        <p className="form-footnote">
          <CalendarDays size={14} /> Сроки можно оставить пустыми и добавить позже.
        </p>
      </form>
    </Modal>
  );
}
