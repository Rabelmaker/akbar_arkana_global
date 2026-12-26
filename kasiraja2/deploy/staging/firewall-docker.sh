#!/bin/sh
set -eu
# Only this dedicated chain is managed. Existing Docker and application rules stay intact.
for tool in iptables ip6tables; do
 "$tool" -S DOCKER-USER >/dev/null 2>&1 || continue
 "$tool" -N REJIFY-PUBLISHED 2>/dev/null || true
 "$tool" -F REJIFY-PUBLISHED
 "$tool" -A REJIFY-PUBLISHED -m conntrack --ctstate ESTABLISHED,RELATED -j RETURN
 "$tool" -A REJIFY-PUBLISHED -p tcp -m conntrack --ctorigdstport 80 -j RETURN
 "$tool" -A REJIFY-PUBLISHED -p tcp -m conntrack --ctorigdstport 443 -j RETURN
 "$tool" -A REJIFY-PUBLISHED -p udp -m conntrack --ctorigdstport 443 -j RETURN
 "$tool" -A REJIFY-PUBLISHED -j DROP
 "$tool" -C DOCKER-USER -i eth0 -j REJIFY-PUBLISHED 2>/dev/null || "$tool" -I DOCKER-USER 1 -i eth0 -j REJIFY-PUBLISHED
done
