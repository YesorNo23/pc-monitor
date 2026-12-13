import { createContext, useContext, useEffect, useState, type FormEvent } from 'react';
import { Navigate, NavLink, Outlet, Route, Routes, useLocation, useNavigate, useParams } from 'react-router-dom';
import { Activity, Bell, FileBarChart2, LayoutDashboard, LogOut, Monitor, Moon, Settings, SlidersHorizontal, Sun } from 'lucide-react';
import Dashboard from '@/pages/dashboard';
import Devices from '@/pages/devices/index';
import Device from '@/pages/devices/show';
import Alerts from '@/pages/alerts/index';
import AgentSettings from '@/pages/settings/agents';
import AgentSetting from '@/pages/settings/agent';
import WebSettings from '@/pages/settings/web';
import Reports from '@/pages/reports';
import { api } from '@/components/monitor-ui';
import { initializeTheme, useAppearance } from '@/hooks/use-appearance';

type User = { id: number; name: string; email: string };
type AuthContextValue = { user: User | null; setUser: (user: User | null) => void; loading: boolean };
const AuthContext = createContext<AuthContextValue>({ user: null, setUser: () => {}, loading: true });
const useAuth = () => useContext(AuthContext);

function Login() {
  const { user, setUser } = useAuth(); const navigate = useNavigate();
  const [email, setEmail] = useState(''); const [password, setPassword] = useState(''); const [error, setError] = useState(''); const [busy, setBusy] = useState(false);
  if (user) return <Navigate to="/dashboard" replace/>;
  async function submit(event: FormEvent) {
    event.preventDefault(); setBusy(true); setError('');
    try { await api('/admin/api/auth/csrf'); const result = await api<{data:User}>('/admin/api/auth/login', { method: 'POST', body: JSON.stringify({ email, password }) }); setUser(result.data); navigate('/dashboard', { replace: true }); }
    catch (e) { setError(e instanceof Error ? e.message : 'เข้าสู่ระบบไม่สำเร็จ'); }
    finally { setBusy(false); }
  }
  return <main className="grid min-h-screen place-items-center bg-muted/40 p-4"><form onSubmit={submit} className="w-full max-w-sm rounded-2xl border bg-card p-7 shadow-lg"><div className="mb-6 flex items-center gap-3"><span className="grid size-11 place-items-center rounded-xl bg-primary text-primary-foreground"><Activity/></span><div><h1 className="text-xl font-semibold">PC Monitor</h1><p className="text-sm text-muted-foreground">ลงชื่อเข้าใช้ผู้ดูแลระบบ</p></div></div>{error&&<p className="mb-4 rounded-md bg-destructive/10 p-3 text-sm text-destructive">{error}</p>}<label className="mb-4 grid gap-1.5 text-sm">อีเมล<input type="email" required autoComplete="username" value={email} onChange={e=>setEmail(e.target.value)} className="h-10 rounded-md border bg-background px-3"/></label><label className="mb-5 grid gap-1.5 text-sm">รหัสผ่าน<input type="password" required autoComplete="current-password" value={password} onChange={e=>setPassword(e.target.value)} className="h-10 rounded-md border bg-background px-3"/></label><button disabled={busy} className="w-full rounded-md bg-primary px-4 py-2.5 font-medium text-primary-foreground disabled:opacity-60">{busy?'กำลังเข้าสู่ระบบ…':'เข้าสู่ระบบ'}</button></form></main>;
}

function Protected() {
  const { user, loading } = useAuth(); const location = useLocation();
  if (loading) return <div className="grid min-h-screen place-items-center text-sm text-muted-foreground">กำลังตรวจสอบบัญชี…</div>;
  if (!user) return <Navigate to="/login" state={{ from: location }} replace/>;
  return <Outlet/>;
}

const nav = [
  { to: '/dashboard', title: 'ภาพรวม', icon: LayoutDashboard }, { to: '/devices', title: 'อุปกรณ์', icon: Monitor },
  { to: '/alerts', title: 'การแจ้งเตือน', icon: Bell }, { to: '/settings/agents', title: 'ตั้งค่า Agent', icon: SlidersHorizontal },
  { to: '/reports', title: 'รายงาน', icon: FileBarChart2 }, { to: '/settings/web', title: 'ตั้งค่าเว็บ', icon: Settings },
];
function Shell() {
  const { user, setUser } = useAuth(); const navigate = useNavigate(); const { appearance, updateAppearance } = useAppearance();
  async function logout() { try { await api('/admin/api/auth/logout', { method: 'POST' }); } finally { setUser(null); navigate('/login'); } }
  return <div className="min-h-screen bg-background text-foreground md:flex"><aside className="border-b bg-card md:fixed md:inset-y-0 md:flex md:w-64 md:flex-col md:border-b-0 md:border-r"><div className="flex h-16 items-center gap-3 px-5"><span className="grid size-9 place-items-center rounded-lg bg-primary text-primary-foreground"><Activity className="size-5"/></span><div><p className="font-semibold">PC Monitor</p><p className="text-xs text-muted-foreground">Local monitoring</p></div></div><nav className="flex gap-1 overflow-x-auto px-3 pb-3 md:flex-1 md:flex-col md:overflow-visible">{nav.map(({to,title,icon:Icon})=><NavLink key={to} to={to} end={to==='/dashboard'} className={({isActive})=>`flex shrink-0 items-center gap-3 rounded-lg px-3 py-2.5 text-sm transition-colors ${isActive?'bg-primary/10 font-medium text-primary':'text-muted-foreground hover:bg-muted hover:text-foreground'}`}><Icon className="size-4"/><span>{title}</span></NavLink>)}</nav><div className="hidden border-t p-4 md:flex md:items-center md:gap-2"><div className="min-w-0 flex-1"><p className="truncate text-sm font-medium">{user?.name}</p><p className="truncate text-xs text-muted-foreground">{user?.email}</p></div><button title="สลับโหมดสี" onClick={()=>updateAppearance(appearance==='dark'?'light':'dark')} className="rounded-md p-2 hover:bg-muted">{appearance==='dark'?<Sun className="size-4"/>:<Moon className="size-4"/>}</button><button title="ออกจากระบบ" onClick={()=>void logout()} className="rounded-md p-2 hover:bg-muted"><LogOut className="size-4"/></button></div></aside><section className="min-w-0 flex-1 md:ml-64"><div className="flex items-center justify-between border-b px-4 py-3 md:hidden"><span className="truncate text-sm">{user?.name}</span><div className="flex gap-2"><button onClick={()=>updateAppearance(appearance==='dark'?'light':'dark')} className="rounded-md border p-2">{appearance==='dark'?<Sun className="size-4"/>:<Moon className="size-4"/>}</button><button onClick={()=>void logout()} className="rounded-md border p-2"><LogOut className="size-4"/></button></div></div><Outlet/></section></div>;
}

function DeviceRoute() { const { agentId = '' } = useParams(); return <Device agentId={agentId}/>; }
function AgentRoute() { const { agentId = '' } = useParams(); return <AgentSetting agentId={agentId}/>; }

export default function App() {
  const [user, setUser] = useState<User|null>(null); const [loading, setLoading] = useState(true);
  useEffect(() => { initializeTheme(); api<{data:User}>('/admin/api/auth/user').then(x=>setUser(x.data)).catch(()=>setUser(null)).finally(()=>setLoading(false)); }, []);
  return <AuthContext.Provider value={{user,setUser,loading}}><Routes><Route path="/login" element={<Login/>}/><Route element={<Protected/>}><Route element={<Shell/>}><Route index element={<Navigate to="/dashboard" replace/>}/><Route path="dashboard" element={<Dashboard/>}/><Route path="devices" element={<Devices/>}/><Route path="devices/table" element={<Navigate to="/devices?view=table" replace/>}/><Route path="devices/cards" element={<Navigate to="/devices" replace/>}/><Route path="devices/:agentId" element={<DeviceRoute/>}/><Route path="alerts" element={<Alerts/>}/><Route path="settings/agents" element={<AgentSettings/>}/><Route path="settings/agents/:agentId" element={<AgentRoute/>}/><Route path="settings/web" element={<WebSettings/>}/><Route path="reports" element={<Reports/>}/></Route></Route><Route path="*" element={<Navigate to="/dashboard" replace/>}/></Routes></AuthContext.Provider>;
}
