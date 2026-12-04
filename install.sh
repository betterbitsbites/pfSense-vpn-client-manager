#!/bin/sh
# Builds a real pkg package on pfSense and installs it.
# Run as root on pfSense:  sh install.sh
#
# Build only (e.g. for release packages on a FreeBSD system):
#   sh install.sh --build <ABI> <output file>
#   sh install.sh --build FreeBSD:16:amd64 dist/pfSense-2.9.1-pkg-VPNClientManager.pkg
set -e

BUILD_ONLY=""
if [ "$1" = "--build" ]; then
	BUILD_ONLY=1
	ABI="$2"
	OUT="$3"
	if [ -z "${ABI}" ] || [ -z "${OUT}" ]; then
		echo "Usage: sh install.sh --build <ABI> <output file>" >&2
		exit 1
	fi
fi

NAME="pfSense-pkg-VPNClientManager"
VERSION="0.6.4"
HERE=$(cd "$(dirname "$0")" && pwd)
WORK=$(mktemp -d /tmp/vcmbuild.XXXXXX)
ROOT="${WORK}/root"

mkdir -p "${ROOT}"
cp -Rp "${HERE}/files/." "${ROOT}/"
sed -i '' "s/%%PKGVERSION%%/${VERSION}/g" \
	"${ROOT}/usr/local/pkg/vpnclientmanager.xml" \
	"${ROOT}/usr/local/share/${NAME}/info.xml"
chmod 644 $(find "${ROOT}" -type f)

[ -n "${ABI}" ] || ABI=$(pkg config abi)

cat > "${WORK}/+MANIFEST" <<MANIFEST
name: "${NAME}"
version: "${VERSION}"
origin: "security/${NAME}"
comment: "Import and manage VPN client connections (WireGuard, OpenVPN)"
desc: "Imports WireGuard and OpenVPN client configurations of VPN providers in bulk and manages them: tunnel, interface, gateway with monitor IP and outbound NAT per server."
maintainer: "local@localhost"
www: "https://github.com/betterbitsbites/pfSense-vpn-client-manager"
prefix: "/usr/local"
abi: "${ABI}"
categories: [ "security" ]
licenselogic: "single"
licenses: [ "APACHE20" ]
scripts: {
  post-install: "/usr/local/bin/php -f /etc/rc.packages ${NAME} POST-INSTALL",
  pre-deinstall: "/usr/local/bin/php -f /etc/rc.packages ${NAME} DEINSTALL"
}
MANIFEST

( cd "${ROOT}" && find . -type f | sed 's|^\.||' ) > "${WORK}/plist"

OUTDIR="${HERE}"
[ -z "${BUILD_ONLY}" ] || OUTDIR="${WORK}/out"
mkdir -p "${OUTDIR}"
pkg create -M "${WORK}/+MANIFEST" -p "${WORK}/plist" -r "${ROOT}" -o "${OUTDIR}"
PKGFILE=$(ls -1t "${OUTDIR}/${NAME}-${VERSION}".* | head -1)

if [ -n "${BUILD_ONLY}" ]; then
	mkdir -p "$(dirname "${OUT}")"
	cp "${PKGFILE}" "${OUT}"
	rm -rf "${WORK}"
	echo "Built ${OUT} (${ABI})"
	exit 0
fi

if pkg info -e "${NAME}"; then
	echo "Removing the installed version ..."
	pkg delete -y "${NAME}"
fi
pkg add "${PKGFILE}"
rm -rf "${WORK}"

echo
echo "Done. Package: ${PKGFILE}"
echo "GUI: VPN > VPN Client Manager"
