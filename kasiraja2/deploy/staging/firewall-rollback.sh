#!/bin/sh
set -eu
# Previous verified state was UFW inactive and no REJIFY-PUBLISHED chain.
for tool in iptables ip6tables; do
 while "$tool" -C DOCKER-USER -i eth0 -j REJIFY-PUBLISHED 2>/dev/null; do
  "$tool" -D DOCKER-USER -i eth0 -j REJIFY-PUBLISHED
 done
 "$tool" -F REJIFY-PUBLISHED 2>/dev/null || true
 "$tool" -X REJIFY-PUBLISHED 2>/dev/null || true
done
ufw --force disable
systemctl disable rejify-published-firewall.service 2>/dev/null || true
