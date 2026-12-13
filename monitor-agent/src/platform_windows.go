package main

import (
	"encoding/json"
	"fmt"
	"strings"
	"syscall"
	"time"
	"unsafe"
)

// native API calls only (no child processes) on every fast cycle
var k32 = syscall.NewLazyDLL("kernel32.dll")

func call(name string, args ...uintptr) uintptr {
	r, _, _ := k32.NewProc(name).Call(args...)
	return r
}

func ticks(f syscall.Filetime) uint64 { return uint64(f.HighDateTime)<<32 | uint64(f.LowDateTime) }

func each(fn func(pid uint32, name string, h syscall.Handle)) {
	snap, err := syscall.CreateToolhelp32Snapshot(syscall.TH32CS_SNAPPROCESS, 0)
	if err != nil {
		return
	}
	defer syscall.CloseHandle(snap)
	var e syscall.ProcessEntry32
	e.Size = uint32(unsafe.Sizeof(e))
	for err = syscall.Process32First(snap, &e); err == nil; err = syscall.Process32Next(snap, &e) {
		h, _ := syscall.OpenProcess(0x1000, false, e.ProcessID) // query limited information
		fn(e.ProcessID, syscall.UTF16ToString(e.ExeFile[:]), h)
		if h != 0 {
			syscall.CloseHandle(h)
		}
	}
}

func processes() (list []Process) {
	each(func(pid uint32, name string, h syscall.Handle) {
		p := Process{PID: int(pid), Name: name}
		if h != 0 {
			var c, x, k, u syscall.Filetime
			if syscall.GetProcessTimes(h, &c, &x, &k, &u) == nil {
				p.CPU = float64(ticks(k)+ticks(u)) / 1e7
			}
			var m struct {
				cb, faults uint32
				v          [8]uintptr
			}
			m.cb = uint32(unsafe.Sizeof(m))
			if call("K32GetProcessMemoryInfo", uintptr(h), uintptr(unsafe.Pointer(&m)), uintptr(m.cb)) != 0 {
				p.Mem = uint64(m.v[1]) // working set
			}
		}
		list = append(list, p)
	})
	return
}

func loggedUser() (name string) {
	each(func(_ uint32, exe string, h syscall.Handle) {
		if name != "" || h == 0 || !strings.EqualFold(exe, "explorer.exe") {
			return
		}
		var t syscall.Token
		if syscall.OpenProcessToken(h, syscall.TOKEN_QUERY, &t) != nil {
			return
		}
		defer t.Close()
		if u, err := t.GetTokenUser(); err == nil {
			if account, domain, _, err := u.User.Sid.LookupAccount(""); err == nil {
				name = domain + `\` + account
			}
		}
	})
	return
}

func metrics() (m Metrics) {
	var idle, kernel, user syscall.Filetime
	call("GetSystemTimes", uintptr(unsafe.Pointer(&idle)), uintptr(unsafe.Pointer(&kernel)), uintptr(unsafe.Pointer(&user)))
	m.CPU = map[string]uint64{"idle": ticks(idle), "total": ticks(kernel) + ticks(user)}

	var s struct {
		length, load                                                     uint32
		total, avail, pageTotal, pageAvail, virtTotal, virtAvail, extend uint64
	}
	s.length = uint32(unsafe.Sizeof(s))
	call("GlobalMemoryStatusEx", uintptr(unsafe.Pointer(&s)))
	m.Memory = map[string]uint64{"total": s.total, "available": s.avail, "commit_total": s.pageTotal, "commit_available": s.pageAvail}

	mask := call("GetLogicalDrives")
	for i := 0; i < 26; i++ {
		if mask&(1<<i) == 0 {
			continue
		}
		root := string(rune('A'+i)) + `:\`
		p, _ := syscall.UTF16PtrFromString(root)
		if call("GetDriveTypeW", uintptr(unsafe.Pointer(p))) != 3 { // fixed drives only
			continue
		}
		var free, total, all uint64
		if call("GetDiskFreeSpaceExW", uintptr(unsafe.Pointer(p)), uintptr(unsafe.Pointer(&free)), uintptr(unsafe.Pointer(&total)), uintptr(unsafe.Pointer(&all))) != 0 {
			m.Drives = append(m.Drives, Drive{root[:2], total, all})
		}
	}

	for i := 0; i < 16; i++ {
		name := fmt.Sprintf("PhysicalDrive%d", i)
		p, _ := syscall.UTF16PtrFromString(`\\.\` + name)
		h, err := syscall.CreateFile(p, 0, syscall.FILE_SHARE_READ|syscall.FILE_SHARE_WRITE, nil, syscall.OPEN_EXISTING, 0, 0)
		if err != nil {
			continue
		}
		var d struct {
			bytesRead, bytesWritten, readTime, writeTime, idleTime int64
			reads, writes, queue, split                            uint32
			queryTime                                              int64
			number                                                 uint32
			manager                                                [8]uint16
		}
		var n uint32
		// IOCTL_DISK_PERFORMANCE
		if syscall.DeviceIoControl(h, 0x70020, nil, 0, (*byte)(unsafe.Pointer(&d)), uint32(unsafe.Sizeof(d)), &n, nil) == nil {
			m.DiskIO = append(m.DiskIO, DiskIO{name, d.idleTime, d.queryTime, d.readTime, d.writeTime, uint64(d.reads), uint64(d.writes), d.queue})
		}
		syscall.CloseHandle(h)
	}
	return
}

// runs every slow_interval_seconds
func healthInfo(since time.Time) json.RawMessage {
	script := fmt.Sprintf(`[Console]::OutputEncoding=[Text.Encoding]::UTF8;$since=[DateTimeOffset]::FromUnixTimeSeconds(%d).LocalDateTime;`, since.Unix()) +
		`$e=@();foreach($f in @(@{LogName='System';Id=7,41,51,153,1001,2004,6008},@{LogName='Application';Id=1000,1002})){$f.StartTime=$since;$e+=Get-WinEvent -FilterHashtable $f -MaxEvents 50 -ErrorAction SilentlyContinue};` +
		`$w='HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\';` +
		`@{events=@($e|ForEach-Object{@{log=$_.LogName;provider=$_.ProviderName;id=$_.Id;time=$_.TimeCreated.ToString('o');message=([string]$_.Message -split [char]10)[0].Trim()}});` +
		`disks=@(Get-PhysicalDisk|ForEach-Object{@{name=$_.FriendlyName;type=[string]$_.MediaType;health=[string]$_.HealthStatus;status=[string]$_.OperationalStatus}});` +
		`pending_reboot=((Test-Path ($w+'Component Based Servicing\RebootPending')) -or (Test-Path ($w+'WindowsUpdate\Auto Update\RebootRequired')))}|ConvertTo-Json -Depth 4 -Compress`
	out := []byte(run("powershell", "-NoProfile", "-Command", script))
	if !json.Valid(out) {
		return nil
	}
	return out
}
