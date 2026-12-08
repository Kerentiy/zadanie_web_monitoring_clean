import { useState, type FormEvent } from 'react';
import { LayoutDashboard } from 'lucide-react';
import { ApiError } from '../../../shared/api';
import { Button, InlineError, Modal, TextAreaField, TextField } from '../../../shared/ui';
import type { CreateBoardInput } from '../../../entities/board';

interface CreateBoardDialogProps {
  open: boolean;
  onClose: () => void;
  onCreate: (input: CreateBoardInput) => Promise<void>;
}

export function CreateBoardDialog({ open, onClose, onCreate }: CreateBoardDialogProps) {
  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [isSaving, setIsSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  function close() {
    if (isSaving) return;
    setName('');
    setDescription('');
    setError(null);
    onClose();
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setIsSaving(true);
    setError(null);
    try {
      await onCreate({ name: name.trim(), description: description.trim() || null });
      setName('');
      setDescription('');
    } catch (cause) {
      setError(
        cause instanceof ApiError ? cause.message : 'Не удалось создать доску. Попробуйте ещё раз.',
      );
    } finally {
      setIsSaving(false);
    }
  }

  return (
    <Modal
      description="Дайте проекту название — колонки и карточки можно добавить сразу после создания."
      onClose={close}
      open={open}
      title="Новая доска"
    >
      <form className="stack-form" onSubmit={handleSubmit}>
        {error ? <InlineError>{error}</InlineError> : null}
        <div className="board-preview-icon">
          <LayoutDashboard size={23} />
        </div>
        <TextField
          autoFocus
          label="Название доски"
          maxLength={120}
          name="name"
          onChange={(event) => setName(event.target.value)}
          placeholder="Например, Запуск продукта"
          required
          value={name}
        />
        <TextAreaField
          label="Короткое описание"
          maxLength={4000}
          name="description"
          onChange={(event) => setDescription(event.target.value)}
          placeholder="Для чего эта доска? (необязательно)"
          rows={3}
          value={description}
        />
        <div className="modal-actions">
          <Button onClick={close} variant="secondary">
            Отмена
          </Button>
          <Button
            disabled={isSaving || !name.trim()}
            icon={<LayoutDashboard size={16} />}
            type="submit"
          >
            {isSaving ? 'Создаём…' : 'Создать доску'}
          </Button>
        </div>
      </form>
    </Modal>
  );
}
