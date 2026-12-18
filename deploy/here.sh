#!/usr/bin/env bash
# Installs AMANA from a git clone on the server itself. Run it as your own user (ec2-user), without sudo.
#
#   bash deploy/here.sh setup      prepare the server (once, and after a change in deploy/server or config.env)
#   bash deploy/here.sh            build this version and switch the site to it
#   bash deploy/here.sh rollback   go back to the previous version
#
# The work is done by deploy.mjs. That needs Node, so this gets a copy for itself when there is no recent one. It is kept
# apart in your home folder: the Node of another program on this server does not change.
set -euo pipefail

die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

ROOT=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
PRIVATE_NODE=$HOME/.amana-node

[[ $EUID -ne 0 ]] || die "Run it without sudo. It asks for sudo itself where that is needed."
[[ $ROOT != /var/www/amana && $ROOT != /var/www/amana/* ]] ||
    die "/var/www/amana is where the installed site goes. Move the clone: sudo mv $ROOT /var/www/wholesale"
other=$(find "$ROOT" -not -user "$(id -un)" -print -quit)
[[ -z $other ]] || die "Not all files here are yours (for example $other). Run: sudo chown -R $(id -un): $ROOT"
[[ -f $ROOT/deploy/config.env ]] || die "Make the settings file first: cp deploy/config.example.env deploy/config.env && nano deploy/config.env"

# Vite needs Node 22.12 or newer.
has_node() {
    command -v npm >/dev/null &&
        node -e 'const [a, b] = process.versions.node.split(".").map(Number); process.exit(a > 22 || (a === 22 && b >= 12) ? 0 : 1)' 2>/dev/null
}

if ! has_node; then
    export PATH=$PRIVATE_NODE/bin:$PATH
    if ! has_node; then
        case $(uname -m) in
            x86_64) arch=x64 ;;
            aarch64) arch=arm64 ;;
            *) die "There is no Node for $(uname -m)." ;;
        esac
        echo "==> Getting a private copy of Node (in $PRIVATE_NODE)"
        source=https://nodejs.org/dist/latest-v24.x
        download=$(mktemp -d)
        trap 'rm -rf "$download"' EXIT
        curl -fsSL "$source/SHASUMS256.txt" | grep "linux-$arch.tar.gz\$" >"$download/sum"
        file=$(awk '{print $2}' "$download/sum")
        curl -fsSL "$source/$file" -o "$download/$file"
        (cd "$download" && sha256sum --check --quiet sum) || die "The download of Node is damaged. Try again."
        mkdir -p "$PRIVATE_NODE"
        tar -xzf "$download/$file" -C "$PRIVATE_NODE" --strip-components=1
        has_node || die "Node does not start on this server."
    fi
fi

cd "$ROOT"
AMANA_HERE=1 node deploy/deploy.mjs "$@"
