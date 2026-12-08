import type { InputHTMLAttributes, ReactNode, TextareaHTMLAttributes } from 'react';

interface FieldShellProps {
  label: string;
  htmlFor?: string;
  hint?: string;
  error?: string;
  children: ReactNode;
}

export function FieldShell({ label, htmlFor, hint, error, children }: FieldShellProps) {
  return (
    <div className="field-shell">
      <label className="field-label" htmlFor={htmlFor}>
        {label}
      </label>
      {children}
      {error ? (
        <span className="field-error">{error}</span>
      ) : hint ? (
        <span className="field-hint">{hint}</span>
      ) : null}
    </div>
  );
}

interface TextFieldProps extends InputHTMLAttributes<HTMLInputElement> {
  label: string;
  hint?: string;
  error?: string;
}

export function TextField({ label, id, hint, error, className = '', ...props }: TextFieldProps) {
  const fieldId = id ?? props.name;
  return (
    <FieldShell label={label} htmlFor={fieldId} hint={hint} error={error}>
      <input id={fieldId} className={`text-input ${className}`.trim()} {...props} />
    </FieldShell>
  );
}

interface TextAreaFieldProps extends TextareaHTMLAttributes<HTMLTextAreaElement> {
  label: string;
  hint?: string;
  error?: string;
}

export function TextAreaField({
  label,
  id,
  hint,
  error,
  className = '',
  ...props
}: TextAreaFieldProps) {
  const fieldId = id ?? props.name;
  return (
    <FieldShell label={label} htmlFor={fieldId} hint={hint} error={error}>
      <textarea id={fieldId} className={`text-input text-area ${className}`.trim()} {...props} />
    </FieldShell>
  );
}
