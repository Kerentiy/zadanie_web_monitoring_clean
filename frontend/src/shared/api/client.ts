interface ApiErrorBody {
  error?: {
    code?: string;
    message?: string;
    details?: Record<string, string>;
  };
}

interface ApiEnvelope<T> {
  data: T;
}

export class ApiError extends Error {
  constructor(
    message: string,
    public readonly status: number,
    public readonly code?: string,
    public readonly details?: Record<string, string>,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

let csrfToken: string | null = null;

async function fetchCsrfToken(): Promise<string> {
  const response = await fetch('/api/auth/csrf', {
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  });
  const envelope = (await response.json().catch(() => null)) as ApiEnvelope<{
    csrf_token: string;
  }> | null;

  if (!response.ok || !envelope?.data?.csrf_token) {
    const body = envelope as unknown as ApiErrorBody | null;
    throw new ApiError(
      body?.error?.message ?? 'Не удалось установить безопасное соединение с сервером.',
      response.status,
      body?.error?.code,
      body?.error?.details,
    );
  }

  csrfToken = envelope.data.csrf_token;
  return csrfToken;
}

export function resetCsrfToken(): void {
  csrfToken = null;
}

interface RequestOptions extends Omit<RequestInit, 'body'> {
  body?: unknown;
  retryCsrf?: boolean;
}

export async function apiRequest<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const method = (options.method ?? 'GET').toUpperCase();
  const isMutation = !['GET', 'HEAD', 'OPTIONS'].includes(method);
  const headers = new Headers(options.headers);
  headers.set('Accept', 'application/json');

  if (options.body !== undefined) {
    headers.set('Content-Type', 'application/json');
  }

  if (isMutation) {
    if (!csrfToken) {
      await fetchCsrfToken();
    }
    headers.set('X-CSRF-Token', csrfToken ?? '');
  }

  const response = await fetch(path, {
    ...options,
    method,
    headers,
    credentials: 'same-origin',
    body: options.body === undefined ? undefined : JSON.stringify(options.body),
  });

  if (response.status === 419 && isMutation && options.retryCsrf !== false) {
    csrfToken = null;
    await fetchCsrfToken();
    return apiRequest<T>(path, { ...options, retryCsrf: false });
  }

  if (response.status === 204) {
    return undefined as T;
  }

  const envelope = (await response.json().catch(() => null)) as
    ApiEnvelope<T> | ApiErrorBody | null;
  if (!response.ok) {
    const body = envelope as ApiErrorBody | null;
    throw new ApiError(
      body?.error?.message ?? 'Не удалось выполнить запрос. Попробуйте ещё раз.',
      response.status,
      body?.error?.code,
      body?.error?.details,
    );
  }

  const data = (envelope as ApiEnvelope<T> | null)?.data;
  if (data === undefined) {
    throw new ApiError('Сервер вернул неожиданный ответ.', response.status, 'INVALID_RESPONSE');
  }

  if (typeof data === 'object' && data !== null && 'csrf_token' in data) {
    const token = (data as { csrf_token?: unknown }).csrf_token;
    if (typeof token === 'string') {
      csrfToken = token;
    }
  }

  return data;
}
