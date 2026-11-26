import { getToken, isNative } from './token';

export const API_BASE_URL = process.env.EXPO_PUBLIC_API_URL ?? '';

export interface Problem {
  title: string;
  status: number;
  detail: string;
  errors?: Record<string, string[]>;
}

export class ApiError extends Error {
  readonly status: number;
  readonly problem: Problem | null;

  constructor(status: number, problem: Problem | null) {
    super(problem?.detail ?? `Request failed with status ${status}`);
    this.name = 'ApiError';
    this.status = status;
    this.problem = problem;
  }
}

function xsrfToken(): string | null {
  if (typeof document === 'undefined') {
    return null;
  }
  const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return match ? decodeURIComponent(match[1]) : null;
}

let csrfReady: Promise<void> | null = null;

function ensureCsrfCookie(): Promise<void> {
  csrfReady ??= fetch(`${API_BASE_URL}/sanctum/csrf-cookie`, { credentials: 'include' }).then(
    () => undefined,
    (error: unknown) => {
      csrfReady = null;
      throw error;
    },
  );
  return csrfReady;
}

export async function apiFetch(path: string, init?: RequestInit): Promise<Response> {
  const method = init?.method ?? 'GET';
  const headers: Record<string, string> = { Accept: 'application/json' };
  const native = isNative();

  if (native) {
    const bearer = await getToken();
    if (bearer) {
      headers.Authorization = `Bearer ${bearer}`;
    }
  }

  if (method !== 'GET') {
    if (!native) {
      await ensureCsrfCookie();
      const token = xsrfToken();
      if (token) {
        headers['X-XSRF-TOKEN'] = token;
      }
    }
    if (typeof init?.body === 'string') {
      headers['Content-Type'] = 'application/json';
    }
  }

  return fetch(`${API_BASE_URL}${path}`, {
    ...init,
    credentials: native ? 'omit' : 'include',
    headers: { ...headers, ...(init?.headers as Record<string, string> | undefined) },
  });
}

export async function apiJson<T>(path: string, init?: RequestInit): Promise<T> {
  const response = await apiFetch(path, init);

  if (response.status === 419) {
    csrfReady = null;
  }

  if (!response.ok) {
    const problem = (await response.json().catch(() => null)) as Problem | null;
    throw new ApiError(response.status, problem);
  }

  if (response.status === 204) {
    return undefined as T;
  }

  return (await response.json()) as T;
}
