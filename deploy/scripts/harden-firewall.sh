#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/../.."

# Inbound TCP ports this deployment needs. Keep in sync with the `ports:`
# mappings in docker-compose.yml. Anything else arriving on the public
# interface is dropped, including container ports that Docker publishes on
# its own, because published ports are DNATed past ufw's INPUT chain.
tcp_ports=(25 53 80 143 443 587 993)
udp_ports=(53)

after_rules=/etc/ufw/after.rules
marker_begin='# BEGIN cachecool-docker'
marker_end='# END cachecool-docker'

if [ "$(id -u)" -ne 0 ]; then
    printf 'Run this script as root:\n  sudo %s\n\n' "${BASH_SOURCE[0]}" >&2
    printf 'Without a password for sudo, run it through Docker instead:\n  docker run --rm --privileged --pid=host alpine sh -c %s\n' \
        "'apk add --no-cache util-linux >/dev/null 2>&1; exec nsenter -t 1 -m -u -i -n -p -- /bin/bash $(pwd)/deploy/scripts/harden-firewall.sh'" >&2
    exit 1
fi

command -v ufw >/dev/null 2>&1 || { echo "ufw is not installed (apt-get install ufw)." >&2; exit 1; }
command -v iptables >/dev/null 2>&1 || { echo "iptables is not installed." >&2; exit 1; }

# Never lock ourselves out: only enable the firewall on a host that still
# accepts key-based SSH on port 22.
if [ "$(sshd -T 2>/dev/null | awk '$1 == "passwordauthentication" { print $2 }')" != "no" ]; then
    echo "Refusing to enable the firewall while SSH password authentication is enabled." >&2
    exit 1
fi

if ! ss -tlnH 2>/dev/null | awk '{ print $4 }' | grep -qE ':22$'; then
    echo "Nothing is listening on port 22; refusing to enable the firewall." >&2
    exit 1
fi

wan_if="$(ip -4 route show default 2>/dev/null | awk '{ for (i = 1; i <= NF; i++) if ($i == "dev") { print $(i + 1); exit } }')"
if [ -z "$wan_if" ] || ! ip link show "$wan_if" >/dev/null 2>&1; then
    echo "Could not detect the public network interface." >&2
    exit 1
fi

echo "==> Public interface: ${wan_if}"

# ufw flushes only its own chains and calls iptables-restore with --noflush, so
# Docker's chains survive a reload. DOCKER-USER is not flushed by ufw, which is
# why the block below is rewritten from scratch and the chain is cleared once
# before the final reload.
#
# DOCKER-USER runs after DNAT, so --dport there is the container port, not the
# published host port. The rules match --ctorigdstport instead, which keeps the
# allow list about public ports: a mapping like "-p 8099:80" is still dropped.
if [ -f "$after_rules" ] && [ ! -f "${after_rules}.cachecool.bak" ]; then
    cp -a "$after_rules" "${after_rules}.cachecool.bak"
fi

tmp_rules="$(mktemp)"
trap 'rm -f "$tmp_rules"' EXIT

if [ -f "$after_rules" ]; then
    awk -v b="$marker_begin" -v e="$marker_end" '
        $0 == b { skip = 1; next }
        $0 == e { skip = 0; next }
        ! skip
    ' "$after_rules" > "$tmp_rules"
fi

cat >> "$tmp_rules" <<EOF
$marker_begin
*filter
:DOCKER-USER - [0:0]
-A DOCKER-USER -m conntrack --ctstate ESTABLISHED,RELATED -j RETURN
EOF

for port in "${tcp_ports[@]}"; do
    printf -- '-A DOCKER-USER -i %s -p tcp -m conntrack --ctorigdstport %s -j RETURN\n' "$wan_if" "$port" >> "$tmp_rules"
done

for port in "${udp_ports[@]}"; do
    printf -- '-A DOCKER-USER -i %s -p udp -m conntrack --ctorigdstport %s -j RETURN\n' "$wan_if" "$port" >> "$tmp_rules"
done

cat >> "$tmp_rules" <<EOF
-A DOCKER-USER -i $wan_if -j DROP
COMMIT
$marker_end
EOF

install -m 640 -o root -g root "$tmp_rules" "$after_rules"
echo "==> Wrote the Docker firewall section to ${after_rules}"

echo "==> Applying ufw rules"
ufw default deny incoming
ufw default allow outgoing
ufw limit 22/tcp comment 'SSH'

for port in "${tcp_ports[@]}"; do
    case "$port" in
        25) comment='SMTP inbound' ;;
        53) comment='DNS' ;;
        80) comment='HTTP (ACME + redirect)' ;;
        143) comment='IMAP STARTTLS' ;;
        443) comment='HTTPS' ;;
        587) comment='SMTP submission' ;;
        993) comment='IMAPS' ;;
        *) comment='' ;;
    esac
    if [ -n "$comment" ]; then
        ufw allow "${port}/tcp" comment "$comment"
    else
        ufw allow "${port}/tcp"
    fi
done

for port in "${udp_ports[@]}"; do
    ufw allow "${port}/udp" comment 'DNS'
done

echo "==> Enabling ufw"
ufw --force enable >/dev/null
iptables -F DOCKER-USER 2>/dev/null || true
ufw --force reload >/dev/null

echo "==> Verifying"
ok=1

if ! ufw status | grep -q '^Status: active'; then
    echo "ufw is not active." >&2
    ok=0
fi

if ! iptables -S ufw-user-input 2>/dev/null | grep -qE -- '-p tcp -m tcp --dport 22 -j ufw-user-limit'; then
    echo "Missing the rate-limited SSH rule for tcp/22." >&2
    ok=0
fi

for port in "${tcp_ports[@]}"; do
    if ! iptables -S ufw-user-input 2>/dev/null | grep -qE -- "-p tcp -m tcp --dport ${port} -j ACCEPT"; then
        echo "Missing the allow rule for tcp/${port}." >&2
        ok=0
    fi
done

for port in "${udp_ports[@]}"; do
    if ! iptables -S ufw-user-input 2>/dev/null | grep -qE -- "-p udp -m udp --dport ${port} -j ACCEPT"; then
        echo "Missing the allow rule for udp/${port}." >&2
        ok=0
    fi
done

if ! iptables -S DOCKER-USER 2>/dev/null | grep -qF -- "-i ${wan_if} -j DROP"; then
    echo "Missing the DOCKER-USER drop rule for ${wan_if}." >&2
    ok=0
fi

drop_rules="$(iptables -S DOCKER-USER 2>/dev/null | grep -cF -- "-i ${wan_if} -j DROP" || true)"
if [ "${drop_rules:-0}" -ne 1 ]; then
    echo "Expected exactly one DOCKER-USER drop rule, found ${drop_rules:-0}." >&2
    ok=0
fi

if [ "$ok" -ne 1 ]; then
    echo "Firewall verification failed." >&2
    exit 1
fi

echo
ufw status verbose
echo
iptables -L DOCKER-USER -n -v
