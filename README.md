# PC Monitor workspace

- `monitor-api`: Laravel API, PostgreSQL schema, scheduler, and Docker Compose file.
- `monitor-web`: standalone React/Vite SPA and its static Nginx image.
- `monitor-agent`: PC Agent v1.3 source, installers, binaries, and [Agent instructions](monitor-agent/README.md).

ดูคู่มือติดตั้งภาษาไทย รวมการใช้งาน Local และ LAN, การตั้งค่า Agent, TLS และการแก้ปัญหาได้ที่ [`monitor-api/README.md`](monitor-api/README.md).

เริ่ม stack จากโฟลเดอร์ `monitor-api` ด้วย `docker compose up --build -d` แล้วเปิด `https://pc-monitor.localhost`.
