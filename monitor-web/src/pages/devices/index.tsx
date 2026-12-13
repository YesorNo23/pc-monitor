import { Head, Link } from '@/compat/inertia';
import { useEffect, useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { RefreshCw, Search } from 'lucide-react';
import { api, Card, dateTime, PageTitle, StatusPill } from '@/components/monitor-ui';
import { DeviceViewToggle } from '@/components/device-view-toggle';
import { DeviceCards, type DeviceCardData } from '@/pages/devices/cards';

type Device = DeviceCardData & { process_count:number; config_sync_status:string };
type Filter = 'all' | 'online' | 'offline';

export default function DevicesIndex() {
    const [searchParams] = useSearchParams();
    const view = searchParams.get('view') === 'table' ? 'table' : 'cards';
    const [items, setItems] = useState<Device[]>([]);
    const [query, setQuery] = useState('');
    const [status, setStatus] = useState<Filter>('all');
    const [error, setError] = useState('');
    const [updated, setUpdated] = useState('');

    useEffect(() => {
        let active = true;
        let timer = 0;
        const load = async () => {
            if (document.hidden) return;
            try {
                const result = await api<{data:Device[]}>('/admin/api/agents');
                if (active) {
                    setItems(result.data);
                    setError('');
                    setUpdated(new Date().toISOString());
                }
            } catch (cause) {
                if (active) setError(cause instanceof Error ? cause.message : 'โหลดรายการอุปกรณ์ไม่สำเร็จ');
            }
        };
        void load();
        void api<{data:{refresh_seconds:number}}>('/admin/api/settings/web')
            .then(({data}) => { if (active) timer = window.setInterval(load, Math.max(5, Math.min(300, data.refresh_seconds)) * 1000); })
            .catch(() => { if (active) timer = window.setInterval(load, 30000); });
        return () => { active = false; if (timer) clearInterval(timer); };
    }, []);

    const visible = useMemo(() => items.filter(device =>
        (status === 'all' || (status === 'online') === device.online)
        && `${device.agent_name} ${device.hostname} ${device.location} ${device.ip ?? ''}`.toLowerCase().includes(query.toLowerCase())), [items, query, status]);
    const onlineCount = items.filter(device => device.online).length;
    const offlineCount = items.length - onlineCount;

    return <><Head title="อุปกรณ์ทั้งหมด"/><main className="mx-auto w-full max-w-[1800px] p-4 md:p-6 xl:p-8">
        <PageTitle title="อุปกรณ์ทั้งหมด" subtitle={`${items.length} เครื่อง · ออนไลน์ ${onlineCount} · ออฟไลน์ ${offlineCount} · อัปเดต ${dateTime(updated)}`} action={<DeviceViewToggle view={view}/>}/>
        {error && <p className="mb-4 rounded-lg bg-destructive/10 p-3 text-sm text-destructive">{error}</p>}
        <Card className="mb-5"><div className="flex flex-col gap-4 lg:flex-row lg:items-center"><div className="flex flex-1 flex-wrap gap-2"><StatusPill tone="neutral">ทั้งหมด {items.length}</StatusPill><StatusPill tone="green">ออนไลน์ {onlineCount}</StatusPill><StatusPill tone="red">ออฟไลน์ {offlineCount}</StatusPill></div><div className="flex flex-col gap-2 sm:flex-row"><label className="relative min-w-0 flex-1 sm:min-w-72"><Search className="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"/><input aria-label="ค้นหาอุปกรณ์" value={query} onChange={event=>setQuery(event.target.value)} placeholder="ค้นหาชื่อเครื่อง, ตำแหน่ง หรือ IP" className="h-10 w-full rounded-lg border bg-background pl-9 pr-3 text-sm outline-none focus:ring-2 focus:ring-ring"/></label><select aria-label="กรองสถานะอุปกรณ์" value={status} onChange={event=>setStatus(event.target.value as Filter)} className="h-10 rounded-lg border bg-background px-3 text-sm"><option value="all">ทุกสถานะ</option><option value="online">ออนไลน์</option><option value="offline">ออฟไลน์</option></select><span className="inline-flex h-10 items-center gap-2 rounded-lg bg-muted/60 px-3 text-xs text-muted-foreground"><RefreshCw className="size-3.5"/> อัปเดตอัตโนมัติ</span></div></div></Card>
        {view === 'cards' ? <DeviceCards devices={visible}/> : <Card><div className="overflow-x-auto"><table className="w-full min-w-[760px] text-left text-sm"><thead className="text-muted-foreground"><tr className="border-b"><th className="pb-3">เครื่อง</th><th className="pb-3">สถานะ</th><th className="pb-3">CPU / RAM</th><th className="pb-3">Processes</th><th className="pb-3">Config</th><th className="pb-3">รายงานล่าสุด</th></tr></thead><tbody>{visible.map(device=><tr key={device.id} className="border-b last:border-0"><td className="py-3"><Link className="font-medium hover:underline" href={`/devices/${device.agent_id}`}>{device.agent_name}</Link><p className="text-xs text-muted-foreground">{device.hostname} · {device.location || 'ไม่ระบุสถานที่'} · {device.platform}</p></td><td><StatusPill tone={device.online?'green':'red'}>{device.online?'ออนไลน์':'ออฟไลน์'}</StatusPill></td><td className="tabular-nums">{device.cpu_percent ?? '—'}% / {device.ram_percent ?? '—'}%</td><td>{device.process_count}</td><td><StatusPill tone={device.config_sync_status==='synced'?'green':'amber'}>{device.config_sync_status==='synced'?'ตรงกัน':'รอ sync'}</StatusPill></td><td>{dateTime(device.last_reported_at)}</td></tr>)}</tbody></table>{!visible.length&&<p className="py-8 text-center text-sm text-muted-foreground">ไม่พบอุปกรณ์ที่ตรงกับการค้นหา</p>}</div></Card>}
    </main></>;
}
