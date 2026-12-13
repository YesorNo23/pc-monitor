import { type ReactNode } from 'react';

export async function api<T>(url: string, options: RequestInit = {}): Promise<T> {
    const csrf = decodeURIComponent(document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
    const response = await fetch(url, { credentials: 'same-origin', ...options, headers: { Accept: 'application/json', ...(options.body ? { 'Content-Type': 'application/json' } : {}), ...(csrf ? { 'X-XSRF-TOKEN': csrf } : {}), ...options.headers } });
    if (!response.ok) throw new Error((await response.json().catch(() => ({}))).message ?? `Request failed (${response.status})`);
    return response.json() as Promise<T>;
}

export function PageTitle({ title, subtitle, action }: { title: string; subtitle?: string; action?: ReactNode }) {
    return <div className="mb-6 flex flex-wrap items-end justify-between gap-3"><div><h1 className="text-2xl font-semibold tracking-tight">{title}</h1>{subtitle && <p className="mt-1 text-sm text-muted-foreground">{subtitle}</p>}</div>{action}</div>;
}
export function Card({ title, children, className = '' }: { title?: ReactNode; children: ReactNode; className?: string }) {
    return <section className={`rounded-xl border bg-card p-5 text-card-foreground shadow-sm ${className}`}>{title && <div role="heading" aria-level={2} className="mb-4 font-medium">{title}</div>}{children}</section>;
}
export function MetricCard({ label, value, note }: { label: string; value: ReactNode; note?: string }) {
    return <Card><p className="text-sm text-muted-foreground">{label}</p><p className="mt-2 text-3xl font-semibold">{value}</p>{note && <p className="mt-1 text-xs text-muted-foreground">{note}</p>}</Card>;
}
export function StatusPill({ children, tone = 'neutral' }: { children: ReactNode; tone?: 'green' | 'red' | 'amber' | 'neutral' }) {
    const color = { green: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300', red: 'bg-rose-500/10 text-rose-700 dark:text-rose-300', amber: 'bg-amber-500/10 text-amber-700 dark:text-amber-300', neutral: 'bg-muted text-muted-foreground' }[tone];
    return <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-medium ${color}`}>{children}</span>;
}
export const dateTime = (value?: string | null) => value ? new Intl.DateTimeFormat('th-TH', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Bangkok' }).format(new Date(value)) : 'ยังไม่เคยรายงาน';
