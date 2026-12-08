import { useState, type FormEvent } from 'react';
import { Plus } from 'lucide-react';
import { ApiError } from '../../../shared/api';
import { Button, InlineError, Modal, TextField } from '../../../shared/ui';

interface CreateColumnDialogProps {
  open: boolean;
  onClose: () => void;
  onCreate: (name: string) => Promise<void>;
}

export function CreateColumnDialog({ open, onClose, onCreate }: CreateColumnDialogProps) {
  const [name, setName] = useState('');
  const [isSaving, setIsSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  function close() {
    if (isSaving) return;
    setName('');
    setError(null);
    onClose();
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setIsSaving(true);
    setError(null);
    try {
      await onCreate(name.trim());
      setName('');
    } catch (cause) {
      setError(
        cause instanceof ApiError
          ? cause.message
          : 'Не удалось создать колонку. Попробуйте ещё раз.',
      );
    } finally {
      setIsSaving(false);
    }
  }

  return (
    <Modal
      description="Колонка помогает разделить задачи по этапам работы."
      onClose={close}
      open={open}
      title="Новая колонка"
      size="sm"
    >
      <form className="stack-form" onSubmit={handleSubmit}>
        {error ? <InlineError>{error}</InlineError> : null}
        <TextField
          autoFocus
          label="Название колонки"
          maxLength={120}
          name="name"
          onChange={(event) => setName(event.target.value)}
          placeholder="Например, В работе"
          required
          value={name}
        />
        <div className="modal-actions">
          <Button onClick={close} variant="secondary">
            Отмена
          </Button>
          <Button disabled={isSaving || !name.trim()} icon={<Plus size={16} />} type="submit">
            {isSaving ? 'Добавляем…' : 'Добавить колонку'}
          </Button>
        </div>
      </form>
    </Modal>
  );
}
