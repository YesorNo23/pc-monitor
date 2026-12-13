# สัญญา API ระหว่าง agent กับ server

`POST <server_url>` เช่น `http://SERVER/api/agent/report`
Header: `Authorization: Bearer <api_key>`, `Content-Type: application/json`

## Request (ฟิลด์หลัก)
agent_id (32 ตัวอักษร ใช้เป็น key ของเครื่อง), config_version (0 = ยังไม่เคยรับ), settings (ค่าที่ใช้อยู่),
agent_name, hostname, platform, ip, mac, logged_user, interfaces, system, interval_seconds, time,
processes[], metrics{cpu, memory, drives, disk_io}, health (ส่งเป็นรอบ อาจไม่มี)

ดูตัวอย่างจริง: `pc-agent -once` (สูตรคำนวณอยู่ใน README.md)

## Response (HTTP 200)
ไม่มีอะไรเปลี่ยน: `{}`

เมื่อ config_version ของเครื่องไม่ตรงกับ server:
```json
{"config_version": 3, "config": {"agent_name": "ACC-01", "location": "บัญชี",
 "interval_seconds": 60, "slow_interval_seconds": 900,
 "send_processes": true, "exclude_processes": ["svchost.exe"]}}
```
- config_version ต้องมากกว่า 0 และเปลี่ยนทุกครั้งที่แก้ค่า (รวมค่ากลาง)
- ส่งค่าที่ต้องการกำหนดให้ครบทุกครั้ง ฟิลด์ที่ไม่ส่งจะกลับไปใช้ค่าใน config.json
- interval 5-3600, slow 60-86400
- ออนไลน์ = รายงานล่าสุดไม่เกิน interval_seconds x 3
- ห้าม redirect (agent ถือว่าผิดพลาด) และ route ต้องอยู่ใน routes/api.php (ไม่ติด CSRF)
