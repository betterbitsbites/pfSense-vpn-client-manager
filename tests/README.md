# Tests

```
tests/run.sh               # lint, pkg-plist check, all tests in tests/php
ONLY=settings tests/run.sh # only tests whose file name contains "settings"
tests/serve.sh             # GUI pages with stubs on http://127.0.0.1:8765/
VCM_LANG=de_DE tests/serve.sh
```

`tests/setup.sh` copies the package into `tests/.work` and rewrites the system
paths (`/usr/local/pkg/`, `/var/run/`, `/var/db/`). `tests/stubs/guiconfig.inc`
stands in for pfSense: a small config (interfaces WAN, LAN, IOT, GUEST) and the
config helpers. `write_config()` prints `WRITE_CONFIG: <message>`.

A test whose second line is `// env: NAME=value` runs with that variable set.
