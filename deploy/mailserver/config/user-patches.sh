#!/bin/bash
set -euo pipefail

# docker-mailserver writes generated DKIM tables and keys under
# /tmp/docker-mailserver/opendkim, but OpenDKIM reads /etc/opendkim.
# Sync them during setup so DKIM signing survives container restarts and
# recreates. The setup hook runs before the daemons start.
if [ -f /tmp/docker-mailserver/opendkim/KeyTable ]; then
    mkdir -p /etc/opendkim/keys
    cp -a /tmp/docker-mailserver/opendkim/KeyTable /etc/opendkim/
    cp -a /tmp/docker-mailserver/opendkim/SigningTable /etc/opendkim/
    cp -a /tmp/docker-mailserver/opendkim/TrustedHosts /etc/opendkim/
    cp -a /tmp/docker-mailserver/opendkim/keys/. /etc/opendkim/keys/
    chown -R opendkim:opendkim /etc/opendkim
    chmod -R 0700 /etc/opendkim/keys
fi
