/**
 * The shared notification API, as the Company account pages call it.
 */

import { xsrfToken } from '@/lib/xsrf';

export async function notificationApi<T = unknown>(
  url: string,
  options: { method?: 'GET' | 'POST' | 'PATCH'; body?: unknown } = {},
): Promise<T> {
  const response = await fetch(url, {
    method: options.method ?? 'GET',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': xsrfToken(),
      ...(options.body !== undefined ? { 'Content-Type': 'application/json' } : {}),
    },
    body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
  });

  if (! response.ok) {
    throw new Error(`Request failed (${response.status})`);
  }

  return response.status === 204 ? (undefined as T) : ((await response.json().catch(() => undefined)) as T);
}
