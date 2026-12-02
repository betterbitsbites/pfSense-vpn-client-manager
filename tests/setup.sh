#!/bin/bash
# Builds tests/.work: copies of the package with system paths pointing to stubs.
# Run again after every code change (tests/run.sh does it).
set -e
T=$(cd "$(dirname "$0")" && pwd)
F=$T/../files
W=$T/.work
rm -rf "$W"
mkdir -p "$W/run" "$W/db"
cp "$T"/stubs/* "$W/"
R="s#/usr/local/pkg/#$W/#g; s#/var/run/#$W/run/#g; s#/var/db/#$W/db/#g"
if [ -d "$F/usr/local/pkg" ]; then
	for f in "$F"/usr/local/pkg/*; do
		case "$f" in
			*.inc|*.php) sed "$R" "$f" > "$W/$(basename "$f")" ;;
			*) cp "$f" "$W/" ;;
		esac
	done
fi
if [ -d "$F/usr/local/www" ]; then
	for f in "$F"/usr/local/www/*.php; do sed "$R" "$f" > "$W/$(basename "$f")"; done
fi
echo "Test copies built in $W"
