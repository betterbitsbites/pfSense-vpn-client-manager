#!/bin/sh
# Checks that pkg-plist lists exactly the files under files/ (port form:
# /usr/local/ prefix removed, share/<pkg>/ as %%DATADIR%%/, other paths absolute).
HERE=$(cd "$(dirname "$0")/.." && pwd)
NAME="pfSense-pkg-VPNClientManager"
TMP=$(mktemp -d "${TMPDIR:-/tmp}/vcmplist.XXXXXX")
(cd "${HERE}/files" && find . -type f | sed 's|^\.||' | sed "s|^/usr/local/share/${NAME}/|%%DATADIR%%/|; s|^/usr/local/||" | sort) > "${TMP}/files"
(grep -v '^@' "${HERE}/pkg-plist" 2>/dev/null | grep -v '^[[:space:]]*$' | sort) > "${TMP}/plist"
if ! cmp -s "${TMP}/files" "${TMP}/plist"; then
	echo "pkg-plist differs from files/ (< files, > pkg-plist):"
	diff "${TMP}/files" "${TMP}/plist"
	rm -rf "${TMP}"
	exit 1
fi
rm -rf "${TMP}"
echo "plist ok"
