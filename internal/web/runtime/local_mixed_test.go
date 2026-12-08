package runtime

import (
	"context"
	"testing"

	"github.com/veilonow/veilonow/v3/internal/database/model"
)

// Xray's SOCKS handler has no user manager: a gRPC user op on a mixed inbound fails
// and restarts Xray at once, so client changes must wait for one coalesced reconcile.
func TestMixedUserOperationsRequestReconcile(t *testing.T) {
	inbound := &model.Inbound{Id: 950001, Tag: "inbound-1080", Protocol: model.Mixed, Enable: true}
	ops := map[string]func(*Local) []error{
		"add": func(l *Local) []error {
			return []error{l.AddUser(context.Background(), inbound, map[string]any{"email": "vn1-a1", "password": "p"})}
		},
		"remove": func(l *Local) []error {
			return []error{l.RemoveUser(context.Background(), inbound, "vn1-a1")}
		},
		"bulk add": func(l *Local) []error {
			return l.AddUsers(context.Background(), inbound, []UserAddOp{{User: map[string]any{"email": "vn1-a1"}}, {User: map[string]any{"email": "vn2-b2"}}})
		},
		"bulk remove": func(l *Local) []error {
			return l.RemoveUsers(context.Background(), inbound, []string{"vn1-a1", "vn2-b2"})
		},
	}
	for name, op := range ops {
		t.Run(name, func(t *testing.T) {
			reconciles := 0
			local := NewLocal(LocalDeps{RequestReconcile: func() { reconciles++ }})
			for i, err := range op(local) {
				if err != nil {
					t.Fatalf("op %d: %v, want nil (no gRPC call for a mixed inbound)", i, err)
				}
			}
			if reconciles != 1 {
				t.Fatalf("reconcile requests = %d, want 1", reconciles)
			}
		})
	}
}
