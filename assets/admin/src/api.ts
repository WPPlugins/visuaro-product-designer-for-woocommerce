/** Shared helpers for the admin screens: globals, REST calls and job polling. */

export interface AdminGlobals {
  restUrl: string;
  restNonce: string;
  i18n: Record<string, string>;
}

export function globals(): AdminGlobals | undefined {
  return (window as unknown as { VisuaroAdmin?: AdminGlobals }).VisuaroAdmin;
}

export function str(key: string, fallback: string): string {
  return globals()?.i18n[key] ?? fallback;
}

/** Translated string with %s, %d or numbered %1$s placeholders filled in order. */
export function fmt(key: string, fallback: string, ...args: (string | number)[]): string {
  let next = 0;
  return str(key, fallback).replace(/%(\d+)\$[sd]|%[sd]/g, (_m, n?: string) => String(args[n ? Number(n) - 1 : next++] ?? ''));
}

export async function post(path: string, body: unknown): Promise<Response> {
  const g = globals();
  if (!g) throw new Error('missing globals');
  return fetch(`${g.restUrl}${path}`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': g.restNonce }, credentials: 'same-origin', body: JSON.stringify(body ?? {}) });
}

export async function get(path: string): Promise<Response> {
  const g = globals();
  if (!g) throw new Error('missing globals');
  let url = `${g.restUrl}${path}`;
  if (g.restUrl.includes('?')) url = `${g.restUrl}${path.replace('?', '&')}`;
  return fetch(`${url}${url.includes('?') ? '&' : '?'}_=${Date.now()}`, { headers: { 'X-WP-Nonce': g.restNonce }, credentials: 'same-origin' });
}

export async function message(res: Response | null): Promise<string> {
  if (!res) return str('error', 'Error');
  const data = await res.json().catch(() => ({})) as { message?: string };
  return data.message || str('error', 'Error');
}

export interface JobState { status: string; error: string | null }

/** Polls the production row until the tracked job completes or fails (about five minutes at most). */
export async function waitForJob(rowId: string, jobId: number): Promise<JobState | null> {
  for (let i = 0; i < 100; i++) {
    await new Promise((r) => window.setTimeout(r, 3000));
    const res = await get(`production/${rowId}?job=${jobId}`).catch(() => null);
    if (!res || !res.ok) continue;
    const data = await res.json().catch(() => null) as { job: JobState | null } | null;
    const job = data?.job;
    if (job && (job.status === 'completed' || job.status === 'failed' || (job.status === 'queued' && job.error))) return job;
  }
  return null;
}

/** Queues print files for a production row and runs the job right away. Resolves with the final job state. */
export async function generateRow(rowId: string): Promise<{ job: JobState | null; error: string | null }> {
  const res = await post(`production/${rowId}/regenerate`, {}).catch(() => null);
  const queued = res && res.ok ? await res.json().catch(() => null) as { job_id?: number } | null : null;
  if (!queued?.job_id) return { job: null, error: await message(res) };
  // Run it now; the background runner stays as the fallback if this request times out.
  void post(`production/jobs/${queued.job_id}/run`, {}).catch(() => null);
  return { job: await waitForJob(rowId, queued.job_id), error: null };
}

/** Ids of the checked production rows. */
export function selectedRows(): number[] {
  return Array.from(document.querySelectorAll<HTMLInputElement>('.dsgn-select-row:checked')).map((cb) => Number(cb.value));
}

/** Runs a callback once the DOM is ready. */
export function ready(fn: () => void): void {
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn);
  else fn();
}
