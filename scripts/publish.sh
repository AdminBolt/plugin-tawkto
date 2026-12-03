#!/bin/bash
# Uploads a plugin archive to the plugins platform through POST /api/v1/publish, then its icon
# through POST /plugins/{id}/icon and, unless SKIP_IMAGES is set, the screenshots plugin.json
# lists through POST /plugins/{id}/images.
#
# Each entry in "screenshots" is one upload: its light picture as `image`, its dark one as
# `dark`, its caption, and the panel read from the file name (admin-, reseller-, client-), so
# the listing shows one picture per entry that follows the visitor's appearance. The first
# entry is the listing's cover. A plugin.json without "screenshots" uploads nothing.
#
#   PLATFORM_TOKEN=... scripts/publish.sh build/<id>-<version>.zip
#
# Environment:
#   PLATFORM_TOKEN    required   php artisan platform:token <email> on the platform
#   PLATFORM_URL      optional   default https://plugins.adminbolt.com
#   PRELAUNCH_TOKEN   optional   the platform's PRELAUNCH_API_TOKEN, while it is private
#   CHANGELOG         optional   stored with the version
#   SKIP_IMAGES       optional   set to skip the screenshot uploads, for a release whose
#                                listing already has them: each run adds pictures, it does
#                                not replace them
#
# Exits 0 when the platform stored the archive (201) or already had these exact bytes (200).
# An icon or screenshot that fails to upload is a warning, not a failure: the archive is already
# published, and the listing can always get a picture later from the dashboard.
set -euo pipefail

archive=${1:?usage: scripts/publish.sh <archive.zip>}

if [ ! -f "$archive" ]; then
    printf 'no such archive: %s\n' "$archive" >&2
    exit 64
fi

if [ -z "${PLATFORM_TOKEN:-}" ]; then
    printf '%s\n' 'PLATFORM_TOKEN is not set (php artisan platform:token on the platform)' >&2
    exit 64
fi

if ! command -v jq >/dev/null; then
    printf '%s\n' 'jq is needed to read the platform answer and plugin.json' >&2
    exit 64
fi

url=${PLATFORM_URL:-https://plugins.adminbolt.com}
headers=(-H "Authorization: Bearer ${PLATFORM_TOKEN}" -H "Accept: application/json")

# Until launch the platform is private; its gate reads this header so that Authorization
# stays free for the API token.
if [ -n "${PRELAUNCH_TOKEN:-}" ]; then
    headers+=(-H "X-Prelaunch-Token: ${PRELAUNCH_TOKEN}")
fi

response=$(mktemp "${TMPDIR:-/tmp}/publish_response.XXXXXX")
trap 'rm -f "$response"' EXIT HUP INT TERM

form=(-F "archive=@${archive}")
if [ -n "${CHANGELOG:-}" ]; then
    form+=(--form-string "changelog=${CHANGELOG}")
fi

status=$(curl -sS --retry 2 -o "$response" -w '%{http_code}' "${headers[@]}" "${form[@]}" \
    "${url%/}/api/v1/publish")

cat "$response"
echo

case $status in
    200|201)
        jq -r '.data | "\(.plugin) \(.version): \(.status)\(if .unchanged then " (already there, unchanged)" else "" end)\n\(.url)"' "$response"
        plugin=$(jq -r '.data.plugin' "$response")
        ;;
    *)
        message=$(jq -r '.message // empty' "$response" 2>/dev/null || true)
        printf 'The platform at %s answered HTTP %s%s\n' "$url" "$status" "${message:+: $message}" >&2
        exit 1
        ;;
esac

# The store does not read the icon out of the archive: it is an upload of its own, and a new
# one replaces the old. A plugin.json can also name a heroicon, which is not a file.
icon=$(jq -r '.icon // empty' plugin.json)
if [ -n "$icon" ] && [ -f "$icon" ]; then
    printf 'uploading %s\n' "$icon"
    icon_status=$(curl -sS --retry 2 -o "$response" -w '%{http_code}' "${headers[@]}" \
        -F "icon=@${icon}" "${url%/}/api/v1/plugins/${plugin}/icon") || icon_status=000

    if [ "$icon_status" != "201" ]; then
        printf 'warning: %s was refused (HTTP %s):\n' "$icon" "$icon_status" >&2
    fi
    cat "$response"; echo
fi

if [ -n "${SKIP_IMAGES:-}" ]; then
    exit 0
fi

first=1
jq -r '.screenshots[]? | if type == "string" then [., "", ""] else [.path, (.dark // ""), (.caption // "")] end | @tsv' plugin.json |
while IFS=$'\t' read -r image dark caption; do
    if [ ! -f "$image" ]; then
        printf 'warning: %s is listed in plugin.json but not here; skipped\n' "$image" >&2
        continue
    fi

    printf 'uploading %s%s\n' "$image" "${dark:+ (dark: $dark)}"
    args=(-F "image=@${image}" --form-string "caption=${caption:-$(basename "$image")}")

    if [ -n "$dark" ] && [ -f "$dark" ]; then
        args+=(-F "dark=@${dark}")
    fi

    # The panel it shows, from the file name: admin-overview.webp, client_01.png. The store
    # groups a listing's screenshots by it; a file without one is shown last.
    case "$(basename "$image" | tr '[:upper:]' '[:lower:]')" in
        admin[-_.]*) args+=(--form-string "panel=admin") ;;
        reseller[-_.]*) args+=(--form-string "panel=reseller") ;;
        client[-_.]*) args+=(--form-string "panel=client") ;;
    esac

    if [ "$first" = 1 ]; then
        args+=(--form-string "cover=1")
        first=0
    fi

    image_response=$(mktemp "${TMPDIR:-/tmp}/publish_image_response.XXXXXX")
    image_status=$(curl -sS --retry 2 -o "$image_response" -w '%{http_code}' "${headers[@]}" \
        "${args[@]}" "${url%/}/api/v1/plugins/${plugin}/images")

    # 200: the platform already had this picture, and updated it.
    if [ "$image_status" = "201" ] || [ "$image_status" = "200" ]; then
        cat "$image_response"; echo
    else
        printf 'warning: %s was refused (HTTP %s):\n' "$image" "$image_status" >&2
        cat "$image_response" >&2; echo >&2
    fi
    rm -f "$image_response"
done
