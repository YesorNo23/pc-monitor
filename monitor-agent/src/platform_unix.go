//go:build !windows

package main

import (
	"encoding/json"
	"os"
	"os/user"
	"path/filepath"
	"runtime"
	"strconv"
	"strings"
	"syscall"
	"time"
)

func num(s string) uint64 { n, _ := strconv.ParseUint(s, 10, 64); return n }

func loggedUser() string {
	if runtime.GOOS == "darwin" {
		return run("stat", "-f", "%Su", "/dev/console")
	}
	if f := strings.Fields(run("who")); len(f) > 0 {
		return f[0]
	}
	return ""
}

func processes() (list []Process) {
	if runtime.GOOS == "darwin" {
		for _, line := range strings.Split(run("ps", "-axo", "pid=,user=,rss=,time=,comm="), "\n") {
			f := strings.Fields(line)
			if len(f) < 5 {
				continue
			}
			sec := 0.0
			for _, part := range strings.Split(f[3], ":") {
				v, _ := strconv.ParseFloat(part, 64)
				sec = sec*60 + v
			}
			list = append(list, Process{int(num(f[0])), filepath.Base(strings.Join(f[4:], " ")), f[1], num(f[2]) * 1024, sec})
		}
		return
	}
	dirs, _ := os.ReadDir("/proc")
	users := map[string]string{}
	for _, d := range dirs {
		pid, err := strconv.Atoi(d.Name())
		if err != nil {
			continue
		}
		st := read("/proc/" + d.Name() + "/status")
		kb := firstInt(field(st, "VmRSS", ":"))
		if kb == 0 {
			continue
		}
		uid := strconv.FormatInt(firstInt(field(st, "Uid", ":")), 10)
		if _, ok := users[uid]; !ok {
			users[uid] = uid
			if u, err := user.LookupId(uid); err == nil {
				users[uid] = u.Username
			}
		}
		p := Process{PID: pid, Name: field(st, "Name", ":"), User: users[uid], Mem: uint64(kb) * 1024}
		stat := read("/proc/" + d.Name() + "/stat")
		if f := strings.Fields(stat[strings.LastIndex(stat, ")")+1:]); len(f) > 12 {
			p.CPU = float64(num(f[11])+num(f[12])) / 100
		}
		list = append(list, p)
	}
	return
}

func addDrive(m *Metrics, mount string) {
	var s syscall.Statfs_t
	if syscall.Statfs(mount, &s) == nil {
		b := uint64(s.Bsize)
		m.Drives = append(m.Drives, Drive{mount, uint64(s.Blocks) * b, uint64(s.Bavail) * b})
	}
}

func metrics() (m Metrics) {
	m.Memory = map[string]uint64{}
	if runtime.GOOS == "darwin" {
		m.Memory["total"] = num(run("sysctl", "-n", "hw.memsize"))
		vm := run("vm_stat")
		for key, label := range map[string]string{"pages_free": "Pages free", "pages_inactive": "Pages inactive"} {
			m.Memory[key] = num(strings.TrimSuffix(field(vm, label, ":"), "."))
		}
		m.Memory["page_size"] = uint64(os.Getpagesize())
		addDrive(&m, "/")
		return
	}
	info := read("/proc/meminfo")
	for key, label := range map[string]string{"total": "MemTotal", "available": "MemAvailable", "swap_total": "SwapTotal", "swap_free": "SwapFree"} {
		m.Memory[key] = uint64(firstInt(field(info, label, ":"))) * 1024
	}
	line, _, _ := strings.Cut(read("/proc/stat"), "\n")
	if f := strings.Fields(line); len(f) > 8 {
		var total uint64
		for _, v := range f[1:9] {
			total += num(v)
		}
		m.CPU = map[string]uint64{"idle": num(f[4]) + num(f[5]), "total": total}
	}
	seen := map[string]bool{}
	for _, l := range strings.Split(read("/proc/mounts"), "\n") {
		f := strings.Fields(l)
		if len(f) > 2 && strings.HasPrefix(f[0], "/dev/") && f[2] != "squashfs" && !seen[f[0]] {
			seen[f[0]] = true
			addDrive(&m, f[1])
		}
	}
	now := time.Now().UnixNano() / 100
	for _, l := range strings.Split(read("/proc/diskstats"), "\n") {
		f := strings.Fields(l)
		if len(f) < 14 {
			continue
		}
		if _, err := os.Stat("/sys/block/" + f[2] + "/device"); err != nil {
			continue // physical disks only
		}
		m.DiskIO = append(m.DiskIO, DiskIO{f[2], now - int64(num(f[12]))*10000, now,
			int64(num(f[6])) * 10000, int64(num(f[10])) * 10000, num(f[3]), num(f[7]), uint32(num(f[11]))})
	}
	return
}

func healthInfo(time.Time) json.RawMessage { return nil }
