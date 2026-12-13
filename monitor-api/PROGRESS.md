# บันทึกความคืบหน้า PC Monitor

อัปเดต: 12 ธันวาคม 2026 (Asia/Bangkok)

## เป้าหมายที่ตกลงกัน

- Server ใช้ Laravel และ React/Inertia, PostgreSQL, Docker Desktop
- ใช้ API key เดียวร่วมทุก agent และเพิ่มเครื่องอัตโนมัติเมื่อรายงานครั้งแรก
- เก็บ metrics, Top 5 process และ health events 15 วัน; เก็บ process เต็มเป็น snapshot ล่าสุดต่อเครื่อง
- รอบรายงานเริ่มต้น 300 วินาที และปรับได้จาก server
- ใช้ HTTPS local ระหว่างพัฒนา

## ทำแล้ว

- สร้าง Laravel 13 + React/Inertia ที่ `D:\laragon\www\pc-monitor`
- เพิ่ม `POST /api/agent/report` ตรวจ Bearer API key, validate payload, เพิ่ม/อัปเดตเครื่อง และส่ง config version กลับ
- เพิ่มฐานข้อมูล PostgreSQL สำหรับเครื่อง, config กลาง/รายเครื่อง, metrics, process ล่าสุด, Top 5 และ health events
- คำนวณ CPU/RAM และ CPU ต่อ process ฝั่ง server; ข้ามค่า delta เมื่อ counter ติดลบหรือ boot time เปลี่ยน
- เพิ่ม admin endpoints สำหรับรายการ/รายละเอียดเครื่องและการตั้งค่า; ปิด public registration และให้ admin มาจาก seeder
- เพิ่ม cleanup schedule 15 วัน และ Docker scheduler ที่ไม่มี API key ใน environment
- เพิ่ม Docker Compose สำหรับ Laravel, PostgreSQL, scheduler และ Caddy local HTTPS
- เพิ่ม `.env` local พร้อม secrets สุ่ม; ไฟล์นี้ถูก ignore จาก Git
- สร้าง Docker images และเปิดบริการครบ; migration ทั้งหมดผ่านและ admin ถูก seed แล้ว
- smoke check ผ่าน: HTTPS `/up` ตอบ 200, report แรกตอบ config version 1, report ซ้ำตอบ `{}`, request ที่ไม่มี key ตอบ 401
- ลบข้อมูล agent ทดสอบออกแล้ว; ฐานข้อมูลไม่มี test machine ค้าง
- PHP syntax check ผ่าน 57 ไฟล์ และ `docker compose config --quiet` ผ่าน

## ปัญหาที่พบและการแก้

- Build ครั้งแรกติด Wayfinder เพราะ frontend stage ไม่มี PHP/Artisan; ย้ายขั้นสร้าง assets มาอยู่ image ที่มี PHP/Composer แล้ว build ผ่าน
- เครื่อง Windows ไม่ resolve ชื่อ `pc-monitor.localhost` ใน sandbox request แรก; ตรวจจาก host ได้เมื่อเรียกผ่านสิทธิ์ local network
- Caddy สร้าง local CA แล้ว แต่ยังไม่ได้ติดตั้ง root certificate ใน Windows/browser/agent; วิธี export และ trust อยู่ใน README
- Composer autoload บน host Laragon ค้างระหว่าง optimize; Docker image สร้าง autoload บน Linux ได้ตามปกติ ให้ใช้ Docker Compose เป็น runtime

## สิ่งที่ยังไม่ทำ

- หน้า React สำหรับภาพรวมเครื่องและหน้ารายเครื่อง
- กฎแจ้งเตือนและการแสดงสถานะ alert
- เชื่อม agent จริง; ต้อง trust Caddy local root certificate บนอุปกรณ์ทดสอบก่อน

## แผน Frontend (ยังไม่เริ่มพัฒนา)

### เมนูและหน้า

- `/dashboard` ภาพรวม: จำนวนเครื่องทั้งหมด/ออนไลน์/ออฟไลน์, alert ที่ยังเปิด, แนวโน้ม CPU/RAM และเหตุการณ์ล่าสุด
- `/devices` รายการเครื่อง: ค้นหาและกรองออนไลน์/ออฟไลน์, location, platform; แสดง last seen และสถานะ config
- `/devices/{agent_id}` รายเครื่อง: กราฟ CPU/RAM/พื้นที่ดิสก์, Top 5 process, process ล่าสุด, health และ Event Log
- `/alerts` log การแจ้งเตือน: severity, เวลา, เครื่อง, ประเภท, สถานะ open/acknowledged/resolved และตัวกรอง
- `/settings/agents` ตั้งค่า agent: ค่ากลางและค่าเฉพาะเครื่อง พร้อมสถานะรอรับ/ใช้ค่าแล้ว
- `/settings/web` ตั้งค่าเว็บ: light/dark, ความถี่ refresh, timezone และรูปแบบวันที่
- `/reports` เลือกช่วงเวลา/กลุ่มเครื่องและส่งออก CSV; เพิ่ม PDF สรุปในระยะถัดไป

### API ที่มีแล้ว

- `GET /admin/api/agents`, `GET /admin/api/agents/{agent_id}`
- `GET|PUT /admin/api/config`
- `PUT|DELETE /admin/api/agents/{agent_id}/config`
- หน้ารายเครื่องส่ง metrics, Top 5 และ health events ล่าสุดได้จาก endpoint รายเครื่อง

### API/ข้อมูลที่ต้องเพิ่มก่อนหรือระหว่างทำ UI

- `GET /admin/api/overview` สรุป KPI และเหตุการณ์ล่าสุดสำหรับ dashboard
- pagination/search/filter/sort บนรายการเครื่อง และ query ช่วงเวลาของ metrics
- `alert_events` และ endpoints สำหรับดู, acknowledge, resolve alerts; ยังต้องสรุปตัวเลข threshold ของ disk busy/latency
- เก็บ `reported_config_version`/`config_synced_at` เพื่อแสดงว่า agent รับ config แล้วหรือยัง และเพิ่มประวัติผู้แก้ config
- `user_preferences` สำหรับ refresh/timezone; theme ปัจจุบันต่อยอดจาก appearance ของ starter kit ได้
- endpoint ส่งออก CSV แบบ stream; การออกรายงานเกิน 15 วันต้องมี daily aggregate หรือปรับ retention

### ข้อเสนอการใช้งาน

- ใช้ Inertia สำหรับการเปลี่ยนหน้าและส่งฟอร์ม; ใช้ admin JSON endpoints สำหรับ refresh ข้อมูลเป็นรอบ
- polling dashboard ทุก 30 วินาทีและหยุดเมื่อแท็บไม่ active; รายละเอียดกราฟค่อยโหลดเมื่อเปิดหน้าเครื่อง
- แสดง last seen ควบคู่สถานะ online ตามเกณฑ์ `interval_seconds × 3` เพื่อลดความสับสนเมื่อ agent ส่งข้อมูลช้า
- เริ่ม export ด้วย CSV ก่อน แล้วทำ PDF สรุปที่จัดหน้าได้ในงานถัดไป
- ใช้ภาษาไทยและแสดงเวลา Asia/Bangkok โดยเก็บ timestamp ในฐานข้อมูลเป็น UTC
- กำหนดสิทธิ์และ audit สำหรับการเปิดดู process/ชื่อผู้ใช้และการส่งออกข้อมูล

### เพิ่มเติม: ไอคอน process/application

- แสดง icon ขนาดเล็กพร้อมชื่อ process ใน Top 5 และรายการ process ล่าสุดบนหน้ารายเครื่อง
- map จาก executable basename เช่น `msedge.exe`, `chrome.exe`, `teams.exe` ไปยัง asset ที่เก็บในโปรเจกต์
- ใช้ brand SVG สำหรับแอปที่รู้จัก และ generic icon แยกกลุ่มสำหรับโปรแกรมที่ไม่มี asset
- ดาวน์โหลด/คัดเลือกไอคอนตอนพัฒนาและเก็บใน React assets; browser ไม่เรียก CDN ภายนอกระหว่างใช้งาน
- Simple Icons เป็นแหล่งเริ่มต้นสำหรับ brand marks ที่มีในชุดไอคอน; ต้องมี fallback เพราะไม่ครอบคลุม executable ทุกตัว
- normalize ชื่อ process เช่น lowercase และตัด path ก่อน lookup; ไม่พบ mapping ให้ใช้ fallback icon

## ทำต่อ

1. ยืนยันขอบเขต alert states และ thresholds ของ disk busy/latency
2. เพิ่ม overview, alert, config-sync และ reports endpoints ที่ UI ต้องใช้
3. สร้างหน้า React ตามแผน พร้อม light/dark และ responsive layout
4. Trust local root CA บนอุปกรณ์ทดสอบ แล้วทดลอง agent จริง
5. อัปเดตเอกสารนี้เมื่อมีงานเสร็จหรือพบ blocker ใหม่

## Frontend implementation progress (2026-12-12)

- Implemented Laravel/Inertia React pages for dashboard, device list and detail, alerts, global and per-agent settings, web preferences, and CSV reports.
- Added APIs for overview, alert list/acknowledge/resolve, per-user theme/refresh/timezone preferences, and streamed metric CSV export. Existing administrator middleware protects the UI and admin APIs.
- Added offline-agent alert checks to the minute scheduler. Dashboard polls every 30 seconds; the web preference allows refresh intervals from 5 to 300 seconds (dashboard currently uses the 30-second default).
- Added bundled process icons under `public/process-icons` for Edge, Chrome, Firefox, Teams, Zoom, and VS Code, with generic fallback icons.
- Docker build completed successfully, containers report healthy, migrations are current, the dashboard route is present, and `https://pc-monitor.localhost` responds with a redirect to `/dashboard`.
- PHP syntax validation completed without errors. Host `npm run build` is blocked by missing host `vendor` and PowerShell's npm script policy; the Docker image build successfully ran Wayfinder generation and the React production bundle.

### Remaining follow-up

- Dashboard refresh currently uses the 30-second default rather than the saved per-user refresh preference; wire the preference through shared page props or the overview request.
- CSV reporting is implemented; PDF export is not included yet.
- The device chart currently shows CPU bars with CPU/RAM values in tooltips. Disk busy/latency alert thresholds still need agreed rules before adding those alerts.
- Verify the UI after signing in with the local administrator account and connect a real agent; this workspace check confirmed the unauthenticated HTTPS redirect and Docker health, not a signed-in browser session.
- Final rebuild after wiring the dashboard polling interval to saved web preferences also completed; app container healthy and scheduler running.

## Folder split and independent SPA (2026-12-13)

- Renamed the Laravel project folder from `pc-monitor` to `monitor-api`.
- Created the independent React/Vite SPA in sibling folder `monitor-web`; its runtime bundle no longer uses Inertia. The Laravel project no longer contains the React source, Vite config, npm packages, or bundled UI assets.
- Added same-origin Caddy routing at `https://monitor.localhost`: `/admin/api/*` to Laravel administrator APIs, `/api/*` to agent ingestion, and all browser pages to the React/Nginx SPA. Added session login, CSRF bootstrap, current-user, and logout endpoints for the standalone frontend.
- Compose now builds the API and web as separate images and still runs PostgreSQL, Caddy, and scheduler. Explicit volume names preserve the existing PostgreSQL, Caddy certificate, and Caddy config volumes.
- React `typecheck` and production bundle both pass inside the standalone frontend Docker build. The first check exposed unresolved TypeScript path aliases; adding `@/*` paths fixed them. A remaining Inertia import in the report page was also corrected.
- Current smoke check: HTTPS root and `/devices` return 200, CSRF endpoint returns 200, unauthenticated admin API responds with redirect when called without an `Accept: application/json` header, and agent ingestion returns 401 without the configured bearer key. All five containers are healthy/running after the folder split.
- After changing the Compose project name, I found the previous `pc-monitor` containers still running beside the new stack. I stopped only the old containers without removing volumes, marked the existing DB/Caddy volumes external, and recreated Caddy with ports 80/443. `docker compose ls` now shows only the `monitor` stack; old database data remains mounted.
- Final verification: SPA root and deep route return 200 on both `https://pc-monitor.localhost` and `https://monitor.localhost`; XSRF endpoint returns 200; a deliberately invalid login reaches Laravel validation with 422 (CSRF succeeded); protected endpoint returns JSON 401; agent ingestion returns 401 without the agent bearer key. Laravel reports no pending migrations and PHP syntax checks pass for 38 files.
- The legacy URL `pc-monitor.localhost` remains available so existing agent configuration does not need a URL change. The Laravel API no longer contains `resources/js`, `resources/css`, Vite/npm files, node_modules, or UI build assets.

## Agent registration diagnosis (2026-12-13)

- PostgreSQL currently has `0` rows in `agents` and no `last_reported_at`; this is an ingestion issue before the web UI list.
- The provided/downloaded Agent `config.json` points to `http://192.168.1.10:8000/api/agent/report`. This Compose stack only publishes Caddy ports 80/443; Laravel port 8000 is internal. A TCP check to `192.168.1.10:8000` fails.
- The API key is present on both sides, but a local equality check shows the Agent config key does not match the API `.env` key. No key value was printed.
- So the inspected config has two independent blockers: wrong/unreachable URL and mismatched bearer key. On the same PC, use `https://pc-monitor.localhost/api/agent/report`; from another PC use an HTTPS-reachable LAN hostname/IP and trust the Caddy CA. Then configure the same `AGENT_API_KEY` on the Agent. The actual installed Windows service config may differ from the package config; verify it if it was configured separately.
- Added `pc-monitor.home.arpa` to Caddy as a LAN-only friendly HTTPS hostname and documented mapping it to the Docker host's LAN IP on Agent devices. Caddy was restarted; routing check follows.
- Follow-up from screenshot of the installed Agent config: the active `config` file shown by the user has no `api_key` field. It must be populated locally from `AGENT_API_KEY` in `monitor-api/.env`; do not request or record the key in chat. This is distinct from the earlier downloaded-package config sample and is the confirmed auth blocker after DNS is fixed.
- Attempted to apply the Agent URL/key, local hosts mapping, and Caddy root trust automatically. Windows denied read access to `C:\Program Files\PCAgent\config.json` under the current user token; the guarded script stopped before modifying the config or hosts file. Caddy root cert is safely exported to the API project, but importing it and updating the installed Agent still need an elevated Administrator PowerShell session.
