/**
 * Minimal API client shared by the student app and portals. Every route is versioned under /api/v1.
 */
export interface HealthResponse {
  status: 'ok' | 'degraded';
  app: string;
  api_version: 'v1';
  checks: Record<string, boolean>;
}

export function createApiClient(baseUrl: string, fetchImpl: typeof fetch = fetch) {
  const root = `${baseUrl.replace(/\/+$/, '')}/api/v1`;

  async function get<T>(path: string): Promise<T> {
    const res = await fetchImpl(`${root}${path}`, { headers: { Accept: 'application/json' } });
    if (!res.ok && res.status !== 503) {
      throw new Error(`API ${path} failed with ${res.status}`);
    }
    return (await res.json()) as T;
  }

  return {
    health: () => get<HealthResponse>('/health'),
  };
}
