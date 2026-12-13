import { Link } from '@/compat/inertia';

export function DeviceViewToggle({ view }: { view: 'cards' | 'table' }) {
    const base = 'rounded-md px-3 py-1.5 text-sm font-medium transition-colors';
    const selected = 'bg-background text-foreground shadow-sm';
    const idle = 'text-muted-foreground hover:text-foreground';

    return <div role="group" aria-label="รูปแบบการแสดงอุปกรณ์" className="inline-flex items-center rounded-lg border bg-muted/60 p-1">
        <Link href="/devices" aria-current={view === 'cards' ? 'page' : undefined} className={`${base} ${view === 'cards' ? selected : idle}`}>การ์ด</Link>
        <Link href="/devices?view=table" aria-current={view === 'table' ? 'page' : undefined} className={`${base} ${view === 'table' ? selected : idle}`}>ตาราง</Link>
    </div>;
}
