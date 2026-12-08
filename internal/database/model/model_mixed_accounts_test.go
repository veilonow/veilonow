package model

import (
	"reflect"
	"testing"
)

func mixedAccounts(t *testing.T, settings map[string]any) []map[string]any {
	t.Helper()
	raw, ok := settings["accounts"].([]any)
	if !ok {
		t.Fatalf("accounts = %#v, want a list", settings["accounts"])
	}
	out := make([]map[string]any, 0, len(raw))
	for _, a := range raw {
		out = append(out, a.(map[string]any))
	}
	return out
}

func TestGenXrayInboundConfigMixedClientsBecomeAccounts(t *testing.T) {
	ib := &Inbound{
		Protocol: Mixed,
		Port:     1080,
		Tag:      "socks-in",
		Settings: `{"auth": "noauth", "udp": true, "accounts": [{"user": "admin", "pass": "a1"}, {"user": "alice", "pass": "stale"}],
			"clients": [
				{"email": "alice", "enable": true, "password": "p-alice"},
				{"email": "bob", "enable": false, "password": "p-bob"},
				{"email": "carol", "enable": true, "password": ""},
				{"email": "dave", "password": "p-dave"}
			]}`,
	}

	parsed := wgSettingsParsed(t, string(ib.GenXrayInboundConfig().Settings))

	if _, has := parsed["clients"]; has {
		t.Error("GenXrayInboundConfig left clients in a mixed inbound; the core only reads accounts")
	}
	if parsed["auth"] != "password" {
		t.Errorf("auth = %v, want password: a client-backed SOCKS inbound must never accept anonymous users", parsed["auth"])
	}
	if parsed["udp"] != true {
		t.Errorf("udp = %v, want the inbound's own setting kept", parsed["udp"])
	}
	want := []map[string]any{
		{"user": "admin", "pass": "a1"},
		{"user": "alice", "pass": "p-alice"},
		{"user": "dave", "pass": "p-dave"},
	}
	if got := mixedAccounts(t, parsed); !reflect.DeepEqual(got, want) {
		t.Errorf("accounts = %v, want %v (disabled and password-less clients dropped, client wins over a same-named account)", got, want)
	}
}

func TestGenXrayInboundConfigMixedWithoutClientsUnchanged(t *testing.T) {
	settings := `{"auth": "noauth", "udp": false}`
	ib := &Inbound{Protocol: Mixed, Port: 1080, Tag: "socks-in", Settings: settings}

	if got := string(ib.GenXrayInboundConfig().Settings); got != settings {
		t.Errorf("settings = %s, want the admin's own SOCKS inbound untouched: %s", got, settings)
	}
}

func TestGenXrayInboundConfigMixedEmptyClientListLocksInbound(t *testing.T) {
	ib := &Inbound{Protocol: Mixed, Port: 1080, Tag: "socks-in", Settings: `{"auth": "noauth", "clients": []}`}

	parsed := wgSettingsParsed(t, string(ib.GenXrayInboundConfig().Settings))

	if parsed["auth"] != "password" {
		t.Errorf("auth = %v, want password: removing the last client must not open the proxy to everyone", parsed["auth"])
	}
	if got := mixedAccounts(t, parsed); len(got) != 0 {
		t.Errorf("accounts = %v, want none", got)
	}
}
