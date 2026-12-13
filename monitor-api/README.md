# คู่มือติดตั้ง PC Monitor

เอกสารนี้ครอบคลุมการติดตั้ง Monitor Server ซึ่งประกอบด้วยหน้าเว็บ, Laravel API, PostgreSQL และ Caddy สำหรับ HTTPS บน Windows ที่ใช้ Docker Desktop/Laragon รวมถึงการเปิดให้เครื่องอื่นใน LAN ส่งข้อมูลเข้ามา

> **Agent v1.3:** ไฟล์ Agent ที่ให้มาถูกจัดเก็บใน [`../monitor-agent/`](../monitor-agent/README.md) มีตัวติดตั้ง Windows และไบนารี Linux/macOS คำสั่งในคู่มือนี้อ้างอิงจากไฟล์ดังกล่าว

## สถาปัตยกรรม

| ส่วน | หน้าที่ | พอร์ตที่เปิดจากเครื่อง Server |
|---|---|---|
| Caddy | HTTPS, เสิร์ฟทางเข้าเว็บและ reverse proxy | TCP 80, 443 |
| Monitor Web | Dashboard React | ผ่าน Caddy |
| Monitor API | Login, dashboard API และรับรายงาน Agent | ผ่าน Caddy |
| PostgreSQL | เก็บข้อมูล Monitor | ไม่เปิดออกสู่ LAN |
| Agent | อ่านข้อมูลเครื่องและส่งรายงานเป็นระยะ | ส่งออกไป Server ทาง HTTPS |

## สิ่งที่ต้องเตรียม

- Windows 10/11 หรือ Windows Server ที่เข้าถึงได้จากเครือข่าย และติดตั้ง Docker Desktop พร้อม Compose plugin
- พื้นที่ดิสก์สำหรับ Docker image และข้อมูลฐานข้อมูล
- สิทธิ์แก้ `.env` และสร้าง Windows Firewall rule บนเครื่อง Server
- หากใช้งานข้ามเครื่อง: IP คงที่หรือ DHCP reservation ให้เครื่อง Server และ DNS ภายใน หรือแก้ hosts file ของเครื่อง Agent

Laragon ใช้จัดการ PHP/เว็บในเครื่องได้ แต่ stack นี้รันผ่าน Docker Compose และไม่ต้องใช้ Apache, MySQL หรือ PHP ของ Laragon แยกต่างหาก

## ติดตั้งและเปิดใช้ในเครื่องเดียว (Local)

เปิด PowerShell แล้วไปยังโฟลเดอร์ API:

```powershell
cd D:\laragon\www\monitor-api
```

สร้างไฟล์ตั้งค่าจากตัวอย่าง หากยังไม่มี `.env`:

```powershell
Copy-Item .env.example .env
```

แก้ `.env` ก่อนเริ่มใช้งาน โดยอย่างน้อยกำหนดค่าเหล่านี้ให้เป็นรหัสผ่าน/คีย์ที่เดายากและไม่ซ้ำกัน:

```dotenv
APP_KEY=
APP_DEBUG=false
APP_URL=https://pc-monitor.localhost
DB_PASSWORD=<รหัสผ่านฐานข้อมูล>
POSTGRES_PASSWORD=<รหัสผ่านฐานข้อมูลเดียวกัน>
AGENT_API_KEY=<คีย์สุ่มยาวอย่างน้อย 32 bytes>
ADMIN_EMAIL=<อีเมลผู้ดูแล>
ADMIN_PASSWORD=<รหัสผ่านผู้ดูแล>
```

สร้าง `APP_KEY` หลังจากเตรียมไฟล์ `.env` แล้ว:

```powershell
docker compose run --rm app php artisan key:generate --force
```

Compose อ้างอิง Docker volumes แบบ external จึงสร้าง volume ก่อนครั้งแรก:

```powershell
docker volume create pc-monitor_postgres_data
docker volume create pc-monitor_caddy_data
docker volume create pc-monitor_caddy_config
```

สั่ง build และเปิดทุก service:

```powershell
docker compose up --build -d
docker compose ps
```

เปิด `https://pc-monitor.localhost` หรือ `https://monitor.localhost` แล้วเข้าสู่ระบบด้วย `ADMIN_EMAIL` และ `ADMIN_PASSWORD` ที่ตั้งไว้ Caddy ใช้ใบรับรองภายในเครื่อง (internal CA) เบราว์เซอร์ในเครื่องอาจแจ้งเตือนเรื่อง certificate จนกว่าจะ trust root certificate ของ Caddy

ดู log เมื่อเริ่มต้นไม่สำเร็จ:

```powershell
docker compose logs --tail 100 app caddy web postgres scheduler
```

## เปิดใช้ภายในเครือข่าย LAN

ให้เครื่องที่รัน Docker เป็น Server และเครื่องอื่นเป็น Client/Agent โดยเปิด TCP 80 และ 443 เฉพาะเครือข่ายที่เชื่อถือได้ อย่าเปิด PostgreSQL (5432) ออกสู่เครือข่าย

1. กำหนด IP คงที่หรือ DHCP reservation ให้ Server ตรวจ IP ได้ด้วย `ipconfig` เช่น `192.168.1.20`.
2. ตั้ง DNS ภายในให้ชื่อ `pc-monitor.home.arpa` ชี้ไป IP ของ Server หรือเพิ่มรายการในไฟล์ `hosts` ของแต่ละเครื่องที่ต้องใช้งาน ซึ่งอยู่ที่ `C:\Windows\System32\drivers\etc\hosts`:

   ```text
   192.168.1.20 pc-monitor.home.arpa
   ```

3. อนุญาตเฉพาะ subnet ภายในบน Windows Firewall (แทน subnet ให้ตรงกับ LAN จริง):

   ```powershell
   New-NetFirewallRule -DisplayName "PC Monitor HTTPS (LAN)" -Direction Inbound -Protocol TCP -LocalPort 80,443 -RemoteAddress 192.168.1.0/24 -Action Allow
   ```

4. จากเครื่อง Client เปิด `https://pc-monitor.home.arpa`.
5. ให้เครื่อง Client เชื่อถือ Caddy internal root certificate ก่อนใช้งาน HTTPS โดยบน Server ส่งออกไฟล์จาก volume:

   ```powershell
   docker compose cp caddy:/data/caddy/pki/authorities/local/root.crt .\caddy-local-root.crt
   ```

   ส่งไฟล์ให้ผู้ดูแลเครื่อง Client ผ่านช่องทางภายในที่เชื่อถือได้ ตรวจสอบ fingerprint กับ Server แล้วติดตั้งเป็น Trusted Root CA บนเครื่อง Client ตามนโยบาย IT ขององค์กร การ trust certificate นี้อนุญาต CA ที่ออกใบรับรองภายใน จึงควรแจกจ่ายอย่างจำกัดและไม่ส่งไฟล์ผ่านช่องทางสาธารณะ

ชื่อ `pc-monitor.home.arpa` อยู่ใน Caddyfile แล้ว จึงไม่ต้องแก้ Caddyfile เพื่อรองรับชื่อนี้ เมื่อเปลี่ยนชื่อโดเมน ให้แก้ Caddyfile, DNS และ `APP_URL` ให้สอดคล้องกัน แล้วสั่ง `docker compose restart caddy app`.

## ติดตั้ง Agent บน Windows

ใช้ Agent จาก `D:\laragon\www\monitor-agent\windows` บนเครื่อง Windows ที่ต้องการ monitor. ตรวจสอบว่าเครื่องนั้น resolve `pc-monitor.home.arpa` ได้ และเชื่อมต่อ TCP 443 ไปยัง Server ได้

ก่อนติดตั้ง ตรวจว่า Server ทำงานและมีค่า `AGENT_API_KEY` ใน `.env` แล้ว จากนั้นกำหนด URL และ key ดังนี้:

- บนเครื่อง Server เดียวกัน: `https://pc-monitor.localhost/api/agent/report`
- บนเครื่องอื่นใน LAN: `https://pc-monitor.home.arpa/api/agent/report`
- API key: ใช้ค่า `AGENT_API_KEY` จาก `.env` ของ Server

เปิด `PCAgent-Setup.exe` แล้วกรอก Server URL, API key และ Location. สำหรับติดตั้งแบบเงียบตาม README ของ Agent ให้เปิด Command Prompt แบบ Administrator ในโฟลเดอร์ `windows` แล้วใช้:

```bat
PCAgent-Setup.exe /S /URL=https://pc-monitor.home.arpa/api/agent/report /APIKEY=<คีย์จริง> /LOCATION=IT
```

เปลี่ยน URL ให้ตรงกับกรณี Local หรือ LAN และเปลี่ยน Location ตามต้องการ คำสั่งนี้มี API key อยู่ใน command line จึงอาจปรากฏใน command history หรือรายการ process; ใช้การกรอกผ่าน installer หากไม่ต้องการเปิดเผย key ใน command line. ติดตั้งเสร็จแล้วตรวจ `Settings > Apps > PC Agent` และดูหน้า Devices ใน Monitor หลังส่งรายงานสำเร็จ

### HTTPS certificate สำหรับ Agent ใน LAN

Agent ใช้ HTTPS และต้องเชื่อถือ certificate ของ Server. หากใช้ Caddy internal CA ให้ export root certificate บน Server ตามขั้นตอน LAN ข้างต้น แล้วคัดลอกไฟล์ไปยัง Agent ผ่านช่องทางภายในที่เชื่อถือได้ ตรวจสอบ fingerprint ก่อนติดตั้ง จาก PowerShell แบบ Administrator บน Agent:

```powershell
Import-Certificate -FilePath .\caddy-local-root.crt -CertStoreLocation Cert:\LocalMachine\Root
```

การ trust root certificate ทำให้เครื่องเชื่อถือ certificate ที่ CA นี้ออกให้ จึงต้องตรวจสอบแหล่งที่มาและ fingerprint ก่อนเสมอ ไฟล์ `pcagent.cer` และ `trust.bat` ในแพ็กเกจ Agent ไม่ใช่ Caddy root certificate; `trust.bat` เพิ่ม certificate ของ Agent ลง Root/TrustedPublisher และตั้งข้อยกเว้น Microsoft Defender ให้ executable. ไม่จำเป็นสำหรับการเชื่อม TLS กับ Monitor และไม่ควรรัน เว้นแต่ผู้ดูแลได้ตรวจสอบและอนุมัติการเปลี่ยนแปลงเหล่านั้นแยกต่างหาก

## ติดตั้ง Agent บน Linux หรือ macOS

คัดลอกโฟลเดอร์ `monitor-agent` ไปยังเครื่องปลายทาง หรือส่ง archive ผ่านช่องทางภายในที่เชื่อถือได้ แก้ `config.json` ก่อนติดตั้ง:

```json
{
  "server_url": "https://pc-monitor.home.arpa/api/agent/report",
  "api_key": "ใส่ค่า AGENT_API_KEY ของ Server",
  "agent_name": "",
  "location": "IT",
  "interval_seconds": 30,
  "timeout_seconds": 10,
  "send_processes": true,
  "max_processes": 0,
  "exclude_processes": [],
  "slow_interval_seconds": 900,
  "log_file": "agent.log"
}
```

เครื่องเดียวกันใช้ URL `https://pc-monitor.localhost/api/agent/report` ส่วนเครื่อง LAN ใช้ `pc-monitor.home.arpa`. Agent ต้อง resolve ชื่อได้และเชื่อถือ Caddy root CA (หรือติดตั้ง certificate จาก CA ที่เชื่อถืออยู่แล้ว) ก่อนรายงานผ่าน HTTPS

ติดตั้งจากโฟลเดอร์ `monitor-agent` บนเครื่องปลายทาง:

```sh
sudo sh install.sh
```

สคริปต์ติดตั้ง Linux เป็น systemd service ชื่อ `pc-agent` ที่ `/opt/pc-agent`; บน macOS ใช้ LaunchDaemon ที่ `/usr/local/pc-agent`. ตรวจ Linux ด้วย `sudo systemctl status pc-agent` และ `sudo journalctl -u pc-agent -n 100 --no-pager`. ถอนการติดตั้งด้วย `sudo sh install.sh uninstall` (การถอนลบโฟลเดอร์ติดตั้งและไฟล์ config/agent ID)

ไฟล์ config มี API key และควรจำกัดสิทธิ์อ่าน แพ็กเกจตั้ง permission `600` ระหว่างติดตั้งบน Linux/macOS. อย่า commit key จริงเข้า Git หรือส่งผ่านช่องทางสาธารณะ

## การตั้งค่าและตรวจสอบ Agent

Agent ส่ง `POST /api/agent/report` พร้อม `Authorization: Bearer <AGENT_API_KEY>`. คีย์ว่าง/ไม่ตรงจะได้ `401`; รายงานที่ผ่านจะลงทะเบียนเครื่องใน dashboard. Agent เริ่มต้นจากค่าท้องถิ่นใน `config.json`; หลังรายงาน Server อาจส่งการตั้งค่ากลับมา โดยค่าในหน้า **ตั้งค่า Agent** จะเป็นค่าที่ Agent ใช้สำหรับชื่อ, location, รอบรายงาน, และ process filters. `server_url` กับ `api_key` ไม่ถูกเปลี่ยนจากการตั้งค่าระยะไกล

ค่าเริ่มต้นฝั่ง Server คือรอบรายงานปกติ 300 วินาที และรอบตรวจ health แบบช้า 900 วินาที แก้ค่ากลางหรือรายเครื่องได้ในหน้า **ตั้งค่า Agent**. Agent ใน dashboard จะแสดงออนไลน์เมื่อรายงานล่าสุดอยู่ในช่วงเวลาตามรอบรายงานที่กำหนด

README และสัญญา API ของ Agent อยู่ที่ [`../monitor-agent/README.md`](../monitor-agent/README.md) และ [`../monitor-agent/SERVER.md`](../monitor-agent/SERVER.md); `config.json` ที่รวมมากับแพ็กเกจเป็นตัวอย่างที่มี key ปลอม ให้แทนที่ก่อนติดตั้งทุกครั้ง

## ตรวจสอบการทำงานและหยุดระบบ

- สถานะ container: `docker compose ps`
- Health API บน Server: `Invoke-WebRequest https://pc-monitor.localhost/up` (คาดหวัง HTTP 200)
- Health API จาก Client: `https://pc-monitor.home.arpa/up`
- ดู log: `docker compose logs -f app scheduler caddy`
- หยุดชั่วคราว: `docker compose down` (เก็บ volumes และข้อมูลไว้)
- เปิดอีกครั้ง: `docker compose up -d`

อย่าใช้ `docker compose down -v` หากต้องการเก็บประวัติและฐานข้อมูลไว้ การลบ external volumes จะลบข้อมูล Monitor อย่างถาวร

## สำรองและคืนค่าฐานข้อมูล

สำรองฐานข้อมูลเป็นไฟล์ custom dump:

```powershell
docker compose exec -T postgres pg_dump -U pc_monitor -Fc pc_monitor > .\pc-monitor-backup.dump
```

เก็บไฟล์ backup และ `.env` (ซึ่งมี secret) ในที่จัดเก็บที่ควบคุมสิทธิ์ หากต้องกู้คืน ให้หยุดแอปก่อน แล้วคืนค่าด้วย `pg_restore` ไปยังฐานข้อมูลที่เตรียมไว้ อย่าแชร์ไฟล์ `.env` หรือ backup ผ่านช่องทางสาธารณะ

## แก้ปัญหาเบื้องต้น

- **พอร์ต 80/443 ถูกใช้งาน:** ปิดหรือเปลี่ยน service อื่นที่ใช้พอร์ตดังกล่าว แล้ว `docker compose up -d` ใหม่
- **เปิดหน้าเว็บไม่ได้จาก LAN:** ตรวจ IP/DNS/hosts, Firewall และ `docker compose ps`; ตรวจว่าเข้าผ่านชื่อ `pc-monitor.home.arpa` ไม่ใช่ IP โดยตรง เพราะ certificate ออกให้ hostname
- **เบราว์เซอร์แจ้ง certificate:** ติดตั้งและ trust Caddy root CA บนเครื่อง Client ตรวจวันหมดอายุ/เวลาเครื่องด้วย
- **Agent ได้ 401:** ตรวจว่า `AGENT_API_KEY` ตรงกันทั้ง Server และ Agent และไม่เว้นวรรค
- **ฐานข้อมูลเชื่อมต่อไม่ได้:** ตรวจ `DB_PASSWORD` ให้ตรง `POSTGRES_PASSWORD`; หากเปลี่ยนรหัสหลังสร้างฐานข้อมูลแล้ว ต้องปรับรหัส user ใน PostgreSQL ให้ตรงด้วย การเปลี่ยน env เพียงอย่างเดียวไม่เปลี่ยนรหัสเดิมใน volume
- **เปลี่ยนค่าใน `.env`:** สั่ง `docker compose up -d --force-recreate app scheduler postgres` ตาม service ที่ได้รับผล และหลีกเลี่ยงการ recreate PostgreSQL โดยไม่จำเป็น

## ส่วนประกอบ API

- `POST /api/agent/report` — รับข้อมูล Agent ด้วย Bearer API key
- `/admin/api/*` — API สำหรับ dashboard และผู้ดูแล (ใช้ session)
- `GET /up` — health check

Container `app` รัน migrations และ seed ผู้ดูแลเมื่อเริ่มต้น; `scheduler` ตรวจ Agent offline ทุกนาทีและจัดการลบประวัติตามค่า `PC_MONITOR_RETENTION_DAYS` (ค่าเริ่มต้น 15 วัน)
