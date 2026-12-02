#!/bin/bash
# Lint and tests. Exit code != 0 on the first failure.
# A test whose second line is "// env: NAME=value" runs with that variable set.
set -e
T=$(cd "$(dirname "$0")" && pwd)
R=$T/..
if [ -d "$R/files" ]; then
	while IFS= read -r f; do php -l "$f" >/dev/null; done < <(find "$R/files" -name "*.php" -o -name "*.inc")
fi
echo "lint ok"
if [ -x "$R/tools/plist_check.sh" ]; then "$R/tools/plist_check.sh"; fi
"$T/setup.sh" >/dev/null
for t in "$T"/php/[!_]*_test.php; do
	[ -n "$ONLY" ] && [[ "$t" != *"$ONLY"* ]] && continue
	echo "== $(basename "$t")"
	envline=$(sed -n '2s#^// env: ##p' "$t")
	out=$(cd "$T/.work" && env VCM_W="$T/.work" $envline php "$t" 2>&1) || true
	echo "$out"
	if ! echo "$out" | grep -q '^ok ' || echo "$out" | grep -qE "PHP (Fatal|Warning|Notice|Deprecated|Parse)|Fatal error|Warning:|Notice:|Deprecated:|Parse error|^FAIL"; then
		echo "FAILED: $t"; exit 1
	fi
done
echo "all tests passed"
