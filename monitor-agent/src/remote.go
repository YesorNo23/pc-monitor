package main

import (
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"log"
	"os"
	"path/filepath"
	"strings"
)

// Settings are the only values the server may change (never server_url or api_key).
type Settings struct {
	AgentName *string   `json:"agent_name"`
	Location  *string   `json:"location"`
	Interval  *int      `json:"interval_seconds"`
	Slow      *int      `json:"slow_interval_seconds"`
	SendProc  *bool     `json:"send_processes"`
	Exclude   *[]string `json:"exclude_processes"`
}

func (c Config) settings() Settings {
	return Settings{&c.AgentName, &c.Location, &c.Interval, &c.Slow, &c.SendProc, &c.Exclude}
}

func (c Config) withRemote(raw []byte) (Config, bool) {
	var r struct {
		Version int       `json:"config_version"`
		Config  *Settings `json:"config"`
	}
	if json.Unmarshal(raw, &r) != nil || r.Version <= 0 || r.Config == nil {
		return c, false
	}
	s := r.Config
	if s.AgentName != nil {
		c.AgentName = *s.AgentName
	}
	if s.Location != nil {
		c.Location = *s.Location
	}
	if s.Interval != nil {
		c.Interval = min(max(*s.Interval, 5), 3600)
	}
	if s.Slow != nil {
		c.Slow = min(max(*s.Slow, 60), 86400)
	}
	if s.SendProc != nil {
		c.SendProc = *s.SendProc
	}
	if s.Exclude != nil {
		c.Exclude = *s.Exclude
	}
	c.Version = r.Version
	return c, true
}

// agentID is created once and survives renames, network changes and upgrades.
func agentID(dir string) string {
	path := filepath.Join(dir, "agent_id")
	if b, err := os.ReadFile(path); err == nil && len(strings.TrimSpace(string(b))) == 32 {
		return strings.TrimSpace(string(b))
	}
	b := make([]byte, 16)
	if _, err := rand.Read(b); err != nil {
		log.Fatal(err)
	}
	id := hex.EncodeToString(b)
	if err := os.WriteFile(path, []byte(id), 0644); err != nil {
		log.Print("cannot save agent_id: ", err)
	}
	return id
}
