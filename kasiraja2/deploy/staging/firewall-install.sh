#!/bin/sh
set -eu
base=/opt/rejify-staging
# This installer is specific to the inspected VPS and preserves its previously inactive UFW config.
test "$(id -u)" = 0
if ufw status | grep -q '^Status: active'; then
 echo 'UFW already active; inspect existing state before rerunning installer.' >&2; exit 1
fi
stamp=$(date -u +%Y%m%dT%H%M%SZ)
backup="$base/backups/firewall-$stamp"
install -d -m 700 "$backup"
cp -a /etc/ufw "$backup/ufw"
iptables-save > "$backup/iptables.v4"
ip6tables-save > "$backup/iptables.v6"
install -m 700 "$base/current/deploy/staging/firewall-docker.sh" "$base/firewall-docker.sh"
install -m 700 "$base/current/deploy/staging/firewall-rollback.sh" "$base/firewall-rollback.sh"
systemd-run --unit=rejify-firewall-rollback --on-active=180s "$base/firewall-rollback.sh"
ufw default deny incoming
ufw default allow outgoing
ufw allow 22/tcp comment 'SSH administration'
ufw allow 80/tcp comment 'Caddy HTTP and ACME'
ufw allow 443/tcp comment 'Caddy HTTPS'
ufw allow 443/udp comment 'Caddy HTTP3'
ufw --force enable
"$base/firewall-docker.sh"
cat > /etc/systemd/system/rejify-published-firewall.service <<'UNIT'
[Unit]
Description=Restrict public Docker ports on the rejify staging host
After=docker.service ufw.service
Requires=docker.service
PartOf=docker.service
[Service]
Type=oneshot
ExecStart=/opt/rejify-staging/firewall-docker.sh
RemainAfterExit=yes
[Install]
WantedBy=multi-user.target docker.service
UNIT
systemctl daemon-reload
systemctl enable --now rejify-published-firewall.service
ufw status verbose
# The caller cancels the rollback timer only after a new SSH connection and all HTTPS probes succeed.
