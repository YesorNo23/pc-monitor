package main

import (
	"bytes"
	"encoding/json"
	"flag"
	"fmt"
	"io"
	"log"
	"net"
	"net/http"
	"net/url"
	"os"
	"os/exec"
	"path/filepath"
	"runtime"
	"strconv"
	"strings"
	"time"
)

const version = "1.3.0"

type Config struct {
	ID        string   `json:"-"`
	Version   int      `json:"-"` // version of the server settings in use
	ServerURL string   `json:"server_url"`
	APIKey    string   `json:"api_key"`
	AgentName string   `json:"agent_name"`
	Location  string   `json:"location"`
	Interval  int      `json:"interval_seconds"`
	Timeout   int      `json:"timeout_seconds"`
	SendProc  bool     `json:"send_processes"`
	MaxProc   int      `json:"max_processes"`
	Exclude   []string `json:"exclude_processes"`
	LogFile   string   `json:"log_file"`
	Slow      int      `json:"slow_interval_seconds"`
}

// raw values only: the server does all percentages, ranking and alerts
type Process struct {
	PID  int     `json:"pid"`
	Name string  `json:"name"`
	User string  `json:"user,omitempty"`
	Mem  uint64  `json:"memory_bytes"`
	CPU  float64 `json:"cpu_seconds"`
}

type Drive struct {
	Mount string `json:"mount"`
	Total uint64 `json:"total"`
	Free  uint64 `json:"free"`
}

type DiskIO struct {
	Name       string `json:"name"`
	IdleTime   int64  `json:"idle_time"`
	QueryTime  int64  `json:"query_time"`
	ReadTime   int64  `json:"read_time"`
	WriteTime  int64  `json:"write_time"`
	ReadCount  uint64 `json:"read_count"`
	WriteCount uint64 `json:"write_count"`
	Queue      uint32 `json:"queue"`
}

type Metrics struct {
	CPU    map[string]uint64 `json:"cpu"`
	Memory map[string]uint64 `json:"memory"`
	Drives []Drive           `json:"drives"`
	DiskIO []DiskIO          `json:"disk_io"`
}

type Iface struct {
	Name string   `json:"name"`
	MAC  string   `json:"mac"`
	IPs  []string `json:"ips"`
}

type System struct {
	OS     string `json:"os_version"`
	CPU    string `json:"cpu"`
	RAM    int64  `json:"ram_mb"`
	Model  string `json:"model"`
	Serial string `json:"serial"`
	Boot   int64  `json:"boot_time"`
}

type Report struct {
	AgentID       string          `json:"agent_id"`
	ConfigVersion int             `json:"config_version"`
	Settings      Settings        `json:"settings"`
	AgentName     string          `json:"agent_name"`
	AgentVersion  string          `json:"agent_version"`
	Location      string          `json:"location"`
	Hostname      string          `json:"hostname"`
	Platform      string          `json:"platform"`
	Arch          string          `json:"arch"`
	Cores         int             `json:"cpu_cores"`
	LoggedUser    string          `json:"logged_user"`
	IP            string          `json:"ip"`
	MAC           string          `json:"mac"`
	Interfaces    []Iface         `json:"interfaces"`
	System        System          `json:"system"`
	Interval      int             `json:"interval_seconds"`
	Time          string          `json:"time"`
	Processes     []Process       `json:"processes"`
	Metrics       Metrics         `json:"metrics"`
	Health        json.RawMessage `json:"health,omitempty"`
}

func run(name string, args ...string) string {
	out, err := exec.Command(name, args...).Output()
	if err != nil {
		return ""
	}
	return strings.TrimSpace(string(out))
}

func read(path string) string {
	b, _ := os.ReadFile(path)
	return string(b)
}

// value of the first "key<sep>value" line
func field(text, key, sep string) string {
	for _, line := range strings.Split(text, "\n") {
		k, v, ok := strings.Cut(line, sep)
		if ok && strings.TrimSpace(k) == key {
			return strings.Trim(strings.TrimSpace(v), `"`)
		}
	}
	return ""
}

func firstInt(s string) int64 {
	f := strings.Fields(s)
	if len(f) == 0 {
		return 0
	}
	n, _ := strconv.ParseFloat(f[0], 64)
	return int64(n)
}

func systemInfo() (s System) {
	switch runtime.GOOS {
	case "windows":
		script := `[Console]::OutputEncoding=[Text.Encoding]::UTF8;` +
			`$o=Get-CimInstance Win32_OperatingSystem;$c=Get-CimInstance Win32_ComputerSystem;` +
			`$p=Get-CimInstance Win32_Processor|Select-Object -First 1;$b=Get-CimInstance Win32_BIOS;` +
			`@{os_version=$o.Caption+' '+$o.Version;cpu=$p.Name;ram_mb=[int64][math]::Floor($c.TotalPhysicalMemory/1MB);` +
			`model=$c.Model;serial=$b.SerialNumber;boot_time=([DateTimeOffset]$o.LastBootUpTime).ToUnixTimeSeconds()}|ConvertTo-Json -Compress`
		json.Unmarshal([]byte(run("powershell", "-NoProfile", "-Command", script)), &s)
	case "darwin":
		s.OS = run("sw_vers", "-productName") + " " + run("sw_vers", "-productVersion")
		s.CPU = run("sysctl", "-n", "machdep.cpu.brand_string")
		s.RAM = firstInt(run("sysctl", "-n", "hw.memsize")) / 1048576
		s.Model = run("sysctl", "-n", "hw.model")
		s.Serial = strings.Trim(field(run("ioreg", "-rd1", "-c", "IOPlatformExpertDevice"), `"IOPlatformSerialNumber"`, "="), `" `)
		boot := field(run("sysctl", "-n", "kern.boottime"), "{ sec", "=")
		sec, _, _ := strings.Cut(boot, ",")
		s.Boot, _ = strconv.ParseInt(sec, 10, 64)
	default:
		s.OS = field(read("/etc/os-release"), "PRETTY_NAME", "=")
		s.CPU = field(read("/proc/cpuinfo"), "model name", ":")
		s.RAM = firstInt(field(read("/proc/meminfo"), "MemTotal", ":")) / 1024
		s.Model = strings.TrimSpace(read("/sys/class/dmi/id/product_name"))
		s.Serial = strings.TrimSpace(read("/sys/class/dmi/id/product_serial"))
		if up := firstInt(read("/proc/uptime")); up > 0 {
			s.Boot = time.Now().Unix() - up
		}
	}
	return
}

func network(server string) (ip, mac string, list []Iface) {
	// the local address used to reach the server (UDP dial sends no packet)
	if u, err := url.Parse(server); err == nil {
		port := u.Port()
		if port == "" {
			port = "80"
		}
		if c, err := net.Dial("udp", net.JoinHostPort(u.Hostname(), port)); err == nil {
			ip = c.LocalAddr().(*net.UDPAddr).IP.String()
			c.Close()
		}
	}
	all, _ := net.Interfaces()
	for _, i := range all {
		if i.Flags&net.FlagUp == 0 || i.Flags&net.FlagLoopback != 0 || len(i.HardwareAddr) == 0 {
			continue
		}
		item := Iface{Name: i.Name, MAC: i.HardwareAddr.String()}
		addrs, _ := i.Addrs()
		for _, a := range addrs {
			if n, ok := a.(*net.IPNet); ok && n.IP.To4() != nil {
				item.IPs = append(item.IPs, n.IP.String())
				if n.IP.String() == ip {
					mac = item.MAC
				}
			}
		}
		if len(item.IPs) > 0 {
			list = append(list, item)
		}
	}
	if mac == "" && len(list) > 0 {
		ip, mac = list[0].IPs[0], list[0].MAC
	}
	return
}

func collect(c Config, sys System) Report {
	host, _ := os.Hostname()
	name := c.AgentName
	if name == "" {
		name = host
	}
	r := Report{AgentID: c.ID, ConfigVersion: c.Version, Settings: c.settings(), AgentName: name, AgentVersion: version, Location: c.Location, Hostname: host,
		Platform: runtime.GOOS, Arch: runtime.GOARCH, Cores: runtime.NumCPU(), LoggedUser: loggedUser(), Metrics: metrics(),
		System: sys, Interval: c.Interval, Time: time.Now().Format(time.RFC3339), Processes: []Process{}}
	r.IP, r.MAC, r.Interfaces = network(c.ServerURL)
	if c.SendProc {
		skip := map[string]bool{}
		for _, n := range c.Exclude {
			skip[strings.ToLower(n)] = true
		}
		for _, p := range processes() {
			if c.MaxProc > 0 && len(r.Processes) >= c.MaxProc {
				break
			}
			if !skip[strings.ToLower(p.Name)] {
				r.Processes = append(r.Processes, p)
			}
		}
	}
	return r
}

func send(c Config, r Report) ([]byte, error) {
	body, _ := json.Marshal(r)
	req, err := http.NewRequest("POST", c.ServerURL, bytes.NewReader(body))
	if err != nil {
		return nil, err
	}
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("Accept", "application/json")
	req.Header.Set("Authorization", "Bearer "+c.APIKey)
	client := &http.Client{Timeout: time.Duration(c.Timeout) * time.Second,
		CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}
	res, err := client.Do(req)
	if err != nil {
		return nil, err
	}
	defer res.Body.Close()
	if res.StatusCode >= 300 {
		return nil, fmt.Errorf("server returned %s", res.Status)
	}
	return io.ReadAll(io.LimitReader(res.Body, 64<<10))
}

func main() {
	exe, _ := os.Executable()
	dir := filepath.Dir(exe)
	path := flag.String("config", filepath.Join(dir, "config.json"), "config file")
	once := flag.Bool("once", false, "print one report and exit (no send)")
	configure := flag.Bool("configure", false, "write config and exit")
	setURL := flag.String("url", "", "server_url (with -configure)")
	setKey := flag.String("api-key", "", "api_key (with -configure)")
	setLoc := flag.String("location", "", "location (with -configure)")
	flag.Parse()

	c := Config{Interval: 30, Timeout: 10, SendProc: true, Slow: 900}
	raw, err := os.ReadFile(*path)
	if *configure && os.IsNotExist(err) {
		raw, err, c.LogFile = []byte("{}"), nil, "agent.log"
	}
	if err != nil {
		log.Fatal(err)
	}
	if err := json.Unmarshal(bytes.TrimPrefix(raw, []byte("\xef\xbb\xbf")), &c); err != nil {
		log.Fatal("config: ", err)
	}
	if *configure { // empty flags keep the existing value
		for dst, v := range map[*string]string{&c.ServerURL: *setURL, &c.APIKey: *setKey, &c.Location: *setLoc} {
			if v != "" {
				*dst = v
			}
		}
		if c.ServerURL == "" || c.APIKey == "" {
			log.Fatal("url and api-key are required")
		}
		out, _ := json.MarshalIndent(c, "", "  ")
		if err := os.WriteFile(*path, out, 0600); err != nil {
			log.Fatal(err)
		}
		return
	}
	c.Interval, c.Timeout = max(c.Interval, 5), max(c.Timeout, 1)

	data := filepath.Dir(*path)
	c.ID = agentID(data)
	base := c // local settings; server settings are layered on top
	remoteFile := filepath.Join(data, "remote.json")
	if saved, err := os.ReadFile(remoteFile); err == nil {
		if next, ok := base.withRemote(saved); ok {
			c = next
		}
	}
	sys := systemInfo()
	if *once {
		r := collect(c, sys)
		r.Health = healthInfo(time.Now().Add(-24 * time.Hour))
		out, _ := json.MarshalIndent(r, "", "  ")
		fmt.Println(string(out))
		return
	}
	if c.LogFile != "" {
		p := c.LogFile
		if !filepath.IsAbs(p) {
			p = filepath.Join(dir, p)
		}
		mode := os.O_CREATE | os.O_WRONLY | os.O_APPEND
		if i, err := os.Stat(p); err == nil && i.Size() > 5<<20 {
			mode = os.O_CREATE | os.O_WRONLY | os.O_TRUNC
		}
		if f, err := os.OpenFile(p, mode, 0600); err == nil {
			log.SetOutput(f)
		}
	}
	log.Printf("agent %s started, server %s", version, c.ServerURL)
	last := "-"
	var health json.RawMessage
	var checked time.Time
	since := time.Now().Add(-24 * time.Hour)
	for {
		if sys.OS == "" {
			sys = systemInfo()
		}
		status := "ok"
		// slow checks: kept until delivered so no event is lost
		if health == nil && time.Since(checked) >= time.Duration(max(c.Slow, 60))*time.Second {
			checked = time.Now()
			if health = healthInfo(since); health != nil {
				since = checked
			}
		}
		r := collect(c, sys)
		r.Health = health
		if body, err := send(c, r); err != nil {
			status = err.Error()
		} else {
			health = nil
			if next, ok := base.withRemote(body); ok && next.Version != c.Version {
				if err := os.WriteFile(remoteFile, body, 0600); err != nil {
					log.Print("save remote config: ", err)
				}
				c = next
				log.Print("applied config version ", c.Version)
			}
		}
		if status != last { // log only changes
			log.Print("send: ", status)
			last = status
		}
		time.Sleep(time.Duration(c.Interval) * time.Second)
	}
}
