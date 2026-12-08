package service

import (
	"strings"
	"testing"

	"github.com/veilonow/veilonow/v3/internal/database/model"
)

// A client attached to a mixed inbound logs in with its password; without one minted
// it could never authenticate and the SOCKS inbound would refuse it.
func TestFillProtocolDefaults_MintsMixedPassword(t *testing.T) {
	client := model.Client{Email: "vn1-a1"}
	if err := (&ClientService{}).fillProtocolDefaults(&client, &model.Inbound{Protocol: model.Mixed}); err != nil {
		t.Fatalf("fillProtocolDefaults: %v", err)
	}
	if len(client.Password) != 32 {
		t.Fatalf("Password = %q, want a minted 32-character password", client.Password)
	}
}

// Mixed clients carry no UUID; checking them like VLESS refused every one with
// "empty client ID".
func TestValidateClientProtocolCredentials_Mixed(t *testing.T) {
	if err := validateClientProtocolCredentials(model.Mixed, model.Client{Email: "vn1-a1", Password: "p"}); err != nil {
		t.Fatalf("a mixed client with a password and no UUID: %v, want accepted", err)
	}
	err := validateClientProtocolCredentials(model.Mixed, model.Client{Email: "vn1-a1", ID: "11111111-2222-3333-4444-555555555555"})
	if err == nil || strings.TrimSpace(err.Error()) != "empty client ID" {
		t.Fatalf("a mixed client without a password: %v, want \"empty client ID\"", err)
	}
}
