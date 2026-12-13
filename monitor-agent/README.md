# PC Agent

ไฟล์ใน bin/ เป็นโปรแกรมสำเร็จรูป ไม่ต้องติดตั้ง runtime เพิ่ม

## Windows (โฟลเดอร์ windows/)
1. ตรวจว่าเครื่องเข้าถึง Server ได้และเชื่อถือ TLS certificate ของ Server
2. เปิด PCAgent-Setup.exe กรอก Server URL และ API Key

ติดตั้งเงียบ (cmd แบบ Administrator):
`PCAgent-Setup.exe /S /URL=http://SERVER/api/agent/report /APIKEY=xxxx /LOCATION=IT`

ถอน: Settings > Apps > PC Agent
`trust.bat` จะนำ `pcagent.cer` เข้า LocalMachine Root/TrustedPublisher และเพิ่มข้อยกเว้น Microsoft Defender ให้ executable ไม่ใช่ขั้นตอนจำเป็นสำหรับ TLS ของ Monitor; ใช้เฉพาะเมื่อผู้ดูแลตรวจสอบและอนุมัติ certificate กับข้อยกเว้นแล้วเท่านั้น สำหรับ Caddy HTTPS ภายใน ให้ trust Caddy root CA จาก Monitor Server แทน

antivirus ยี่ห้ออื่น: ปฏิบัติตามนโยบายองค์กรและตรวจสอบไฟล์ก่อนเพิ่มข้อยกเว้น

## macOS / Linux
แก้ `server_url` และ `api_key` ใน config.json แล้ว `sudo sh install.sh` (ถอน: `sudo sh install.sh uninstall`)

## config.json
- server_url: ปลายทางรับข้อมูล (HTTP POST, JSON)
- api_key: ส่งใน header `Authorization: Bearer <api_key>`
- agent_name: ชื่อเครื่องที่แสดง (ว่าง = hostname)
- location: แผนก/ห้อง
- interval_seconds: ความถี่การส่ง (ขั้นต่ำ 5)
- timeout_seconds: เวลารอ server
- send_processes: ส่งรายการ process หรือไม่
- max_processes: จำกัดจำนวน (0 = ทั้งหมด)
- exclude_processes: ชื่อ process ที่ไม่ส่ง เช่น ["svchost.exe"]
- log_file: ไฟล์ log (ว่าง = ออกหน้าจอ)

แก้ config หลังติดตั้ง: แก้ไฟล์ `config.json` ในโฟลเดอร์ติดตั้ง แล้ว restart service/daemon. ค่า `server_url` และ `api_key` เป็นข้อมูลสำคัญ ห้ามเผยแพร่หรือ commit key จริง

## ฝั่ง server
เครื่องออนไลน์ = ได้รับรายงานล่าสุดไม่เกิน interval_seconds x 3

## ข้อมูลดิบและสูตรฝั่ง server (agent ไม่คำนวณ)
d = ค่ารอบนี้ - ค่ารอบก่อน (ถ้าติดลบ หรือ boot_time เปลี่ยน ให้ข้ามรอบ)

| ค่า | สูตร | แจ้งเตือนเมื่อ |
|---|---|---|
| CPU % | 100 x (1 - d cpu.idle / d cpu.total) | > 90 นาน 5 นาที |
| CPU ต่อโปรแกรม % (จับคู่ด้วย pid+name) | 100 x d cpu_seconds / (วินาทีที่ห่าง x cpu_cores) | ใช้จัด 5 อันดับ |
| RAM % | 100 x (1 - memory.available / total) | > 90 |
| ไดรฟ์ว่าง % | 100 x drives.free / total | < 10 |
| ดิสก์ทำงาน % | 100 x (1 - d idle_time / d query_time) | ใกล้ 100 ต่อเนื่อง |
| เวลาตอบสนองดิสก์ ms | d(read_time+write_time) / d(read_count+write_count) / 10000 | สูงต่อเนื่อง |
| เปิดเครื่องนาน | เวลาปัจจุบัน - system.boot_time | > 7 วัน |

- health (ทุก slow_interval_seconds, เฉพาะ Windows): disks, events, pending_reboot รอบแรกย้อนหลัง 24 ชม.
- macOS: RAM ว่าง = (pages_free + pages_inactive) x page_size, CPU รวมใช้ผลรวม CPU ต่อโปรแกรม, ไม่มี disk_io
