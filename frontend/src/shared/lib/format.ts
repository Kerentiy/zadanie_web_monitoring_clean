export function initials(value: string): string {
  const parts =
    value
      .split('@')[0]
      ?.split(/[.\s_-]+/)
      .filter(Boolean) ?? [];
  return (
    parts
      .slice(0, 2)
      .map((part) => part.charAt(0).toUpperCase())
      .join('') || 'Я'
  );
}

export function formatDate(value: string, options: Intl.DateTimeFormatOptions = {}): string {
  return new Intl.DateTimeFormat('ru-RU', {
    day: 'numeric',
    month: 'short',
    ...options,
  }).format(new Date(value));
}

export function formatDueDate(value: string): { label: string; isOverdue: boolean } {
  const date = new Date(value);
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const dueDay = new Date(date);
  dueDay.setHours(0, 0, 0, 0);
  const isOverdue = dueDay < today;

  return {
    label: formatDate(value, { day: 'numeric', month: 'short' }),
    isOverdue,
  };
}

export function relativeGreeting(): string {
  const hour = new Date().getHours();
  if (hour < 12) return 'Доброе утро';
  if (hour < 18) return 'Добрый день';
  return 'Добрый вечер';
}
