import { useState } from 'react';
import { AppWindow, Globe, Terminal } from 'lucide-react';

const iconMap: Record<string,string> = {
 'msedge.exe':'microsoft-edge.svg','microsoftedge.exe':'microsoft-edge.svg','chrome.exe':'google-chrome.svg','google-chrome':'google-chrome.svg',
 'firefox.exe':'firefox.svg','zoom.exe':'zoom.svg','teams.exe':'microsoft-teams.svg','ms-teams.exe':'microsoft-teams.svg','code.exe':'visual-studio-code.svg','code':'visual-studio-code.svg',
};
export function ProcessIcon({ name, className = 'size-5' }: {name: string; className?: string}) {
 const executable = name.split(/[\\/]/).pop()?.toLowerCase() ?? ''; const [failed,setFailed] = useState(false); const src = iconMap[executable];
 if (src && !failed) return <img src={`/process-icons/${src}`} alt="" className={`${className} object-contain`} onError={()=>setFailed(true)}/>;
 if (/chrome|edge|firefox|browser/.test(executable)) return <Globe className={className}/>;
 if (/terminal|powershell|cmd|console/.test(executable)) return <Terminal className={className}/>;
 return <AppWindow className={className}/>;
}
