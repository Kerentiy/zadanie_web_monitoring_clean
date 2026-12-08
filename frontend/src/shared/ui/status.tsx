import { AlertCircle, LoaderCircle } from 'lucide-react';
import type { ReactNode } from 'react';

export function LoadingState({ label = 'Загружаем…' }: { label?: string }) {
  return (
    <div aria-live="polite" className="loading-state">
      <LoaderCircle aria-hidden="true" className="spin" size={22} />
      <span>{label}</span>
    </div>
  );
}

export function InlineError({ children }: { children: ReactNode }) {
  return (
    <div className="inline-error" role="alert">
      <AlertCircle aria-hidden="true" size={18} />
      <span>{children}</span>
    </div>
  );
}
