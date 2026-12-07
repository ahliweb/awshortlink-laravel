#!/usr/bin/env bash
# Prints Cloudflare's published edge ranges as a comma-separated list for TRUSTED_PROXIES.
# Run on a trusted machine, review the output, then put it in the server .env:
#   TRUSTED_PROXIES="$(./scripts/cloudflare-ips.sh)"
# Re-run occasionally: Cloudflare changes its ranges rarely but not never.
set -euo pipefail
{ curl -fsS https://www.cloudflare.com/ips-v4; echo; curl -fsS https://www.cloudflare.com/ips-v6; } | grep -E '^[0-9a-fA-F:.]+(/[0-9]+)?$' | paste -sd, -
