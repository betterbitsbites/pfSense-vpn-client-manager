#!/bin/bash
# Serves the GUI pages with stubs on http://127.0.0.1:8765/vpn_vcm_overview.php
# Changes are kept in tests/.work/run/config.json. German: VCM_LANG=de_DE tests/serve.sh
set -e
T=$(cd "$(dirname "$0")" && pwd)
"$T/setup.sh" >/dev/null
W=$T/.work
export VCM_W="$W" CFG="$W/run/config.json" CFG_OUT="$W/run/config.json"
echo "http://127.0.0.1:8765/vpn_vcm_overview.php"
exec php -S 127.0.0.1:8765 -t "$W"
