#!/bin/sh
# Builds the archive the plugins platform takes: <output-directory>/<id>-<version>.zip, with
# plugin.json at its root and only what a panel needs beside it.
#
# The panel unpacks the archive and runs it as it is; it never runs composer or Node. So the
# archive carries its own vendor/, installed here without the development packages, and the
# built page bundle (ui/dist) when the plugin has one.
#
# When composer.json takes the SDK from a path (a checkout beside the plugin, as in CI), it
# comes from SDK_PATH or that path and is copied into vendor/, not linked.
#
# The archive is byte-for-byte reproducible: fixed timestamps and permissions, a sorted file
# list, and no extra zip attributes. The platform accepts the same bytes for a version it
# already has as a no-op and refuses different bytes under that version, so a re-run job
# passes and a change shipped without a version bump fails.
#
# Usage: scripts/make-zip.sh [output-directory]   (default: build)
set -eu
umask 022

# What ships, when it is there: the manifest and its icon, the readme and licence, the code
# and its composer file, configuration, provisioning scripts and the built page bundle.
# Tests, scripts, docs, the UI's sources and CI stay behind.
SHIP='plugin.json icon.png README.md LICENSE composer.json config provision public src screenshots ui/dist'
REQUIRED='plugin.json composer.json src'

project=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
output_directory=${1:-$project/build}

manifest_value() {
    python3 -c 'import json, sys; print(json.load(open(sys.argv[1]))[sys.argv[2]])' \
        "$project/plugin.json" "$1"
}

id=$(manifest_value id)
version=$(manifest_value version)

case $id in
    *[!a-z0-9-]*|'') printf '%s\n' 'invalid id in plugin.json' >&2; exit 64 ;;
esac
case $version in
    *[!0-9A-Za-z.-]*|'') printf '%s\n' 'invalid version in plugin.json' >&2; exit 64 ;;
esac

temporary=$(mktemp -d "${TMPDIR:-/tmp}/plugin_zip.XXXXXX")
trap 'rm -rf "$temporary"' EXIT HUP INT TERM
stage=$temporary/stage
mkdir "$stage"

for path in $REQUIRED; do
    if [ ! -e "$project/$path" ]; then
        printf 'missing %s\n' "$path" >&2
        exit 1
    fi
done

for path in $SHIP; do
    [ -e "$project/$path" ] || continue
    mkdir -p "$stage/$(dirname "$path")"
    cp -R "$project/$path" "$stage/$path"
done

# The SDK from a path repository, when composer.json names one.
sdk_url=$(python3 - "$project/composer.json" <<'PY'
import json, sys
repos = json.load(open(sys.argv[1])).get("repositories") or []
if isinstance(repos, dict):
    repos = list(repos.values())
print(next((r.get("url", "") for r in repos if r.get("type") == "path"), ""))
PY
)

if [ -n "$sdk_url" ]; then
    sdk=${SDK_PATH:-$project/$sdk_url}
    if [ ! -f "$sdk/composer.json" ]; then
        printf 'no SDK checkout at %s (set SDK_PATH)\n' "$sdk" >&2
        exit 1
    fi
    sdk=$(CDPATH='' cd -- "$sdk" && pwd)

    python3 - "$stage/composer.json" "$sdk" <<'PY'
import json, sys
path, sdk = sys.argv[1], sys.argv[2]
data = json.load(open(path))
data["repositories"] = [{"type": "path", "url": sdk, "options": {"symlink": False, "versions": {"adminbolt/plugin-sdk": "1.99.0"}}}]
data["require"]["adminbolt/plugin-sdk"] = "*"
data.pop("require-dev", None)
data.pop("autoload-dev", None)
json.dump(data, open(path, "w"), indent=4)
PY
fi

# Installed in the stage rather than copied from the project, so a developer's vendor/ with
# phpunit in it never ships. Outside a git checkout composer cannot guess the root version,
# and what it would guess instead ends up in vendor/composer/installed.php.
(cd "$stage" && COMPOSER_ROOT_VERSION=$version composer install \
    --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress --quiet >&2)
rm -f "$stage/composer.lock"

find "$stage" \( -name .DS_Store -o -name '._*' \) -exec rm -f {} +
find "$stage" -type d -exec chmod 0755 {} +
find "$stage" -type f -exec chmod 0644 {} +
archive_timestamp=${BOLT_ARCHIVE_TIMESTAMP:-202601010000.00}
case $archive_timestamp in
    *[!0-9.]*|'') printf '%s\n' 'invalid archive timestamp' >&2; exit 64 ;;
esac
TZ=UTC find "$stage" -exec touch -h -t "$archive_timestamp" {} +

mkdir -p "$output_directory"
archive="$(CDPATH='' cd -- "$output_directory" && pwd)/$id-$version.zip"
rm -f "$archive"

# -X leaves out owner ids and extended timestamps, -D leaves out directory entries; zip
# writes local time, so it runs in UTC like the touch above.
(cd "$stage" && find . -type f | sed 's|^\./||' | LC_ALL=C sort |
    TZ=UTC zip -X -D -9 -q "$archive" -@)

printf '%s\n' "$archive"
