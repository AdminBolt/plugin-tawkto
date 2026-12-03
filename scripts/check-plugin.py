#!/usr/bin/env python3
"""Checks that this plugin is shippable.

Run in CI on the source tree and again on the unpacked zip, so a plugin that
would install broken is never published. Every file plugin.json points at has
to be there, and the pictures have to be ones the panel can show.

With --built the tree is an unpacked archive, which is what a panel runs as it
is, so it also has to carry its vendor/ and must not carry the development
packages.

Usage: scripts/check-plugin.py [plugin-root] [--built] [--version X.Y.Z]
"""

import json
import pathlib
import sys

IMAGE_SUFFIXES = {".png", ".jpg", ".jpeg", ".webp", ".avif", ".gif"}

# What the panel writes at install time. An archive carrying one would ship
# somebody's credentials, or overwrite the ones the panel is about to write.
NEVER_SHIPPED = ("runtime.json", ".env", "var")


def fail(problems: list[str]) -> None:
    for problem in problems:
        print("plugin: " + problem, file=sys.stderr)
    sys.exit(1)


def main() -> None:
    args = [a for a in sys.argv[1:] if not a.startswith("--")]
    root = pathlib.Path(args[0] if args else ".").resolve()
    built = "--built" in sys.argv

    expected_version = None
    for i, a in enumerate(sys.argv):
        if a == "--version" and i + 1 < len(sys.argv):
            expected_version = sys.argv[i + 1]

    problems: list[str] = []

    manifest_path = root / "plugin.json"
    if not manifest_path.is_file():
        fail(["plugin.json is missing"])

    try:
        manifest = json.loads(manifest_path.read_text())
    except json.JSONDecodeError as e:
        fail([f"plugin.json is not valid JSON: {e}"])

    for key in ("id", "name", "version"):
        if not isinstance(manifest.get(key), str) or not manifest[key]:
            problems.append(f'plugin.json needs a "{key}"')

    if expected_version and manifest.get("version") != expected_version:
        problems.append(
            f'plugin.json says version {manifest.get("version")!r}, '
            f"expected {expected_version!r}"
        )

    def must_exist(relative: str, what: str) -> pathlib.Path | None:
        path = (root / relative).resolve()
        if root not in path.parents:
            problems.append(f"{what} {relative!r} points outside the plugin")
            return None
        if not path.is_file():
            problems.append(f"{what} {relative!r} is not in the tree")
            return None
        return path

    def must_be_image(relative: str, what: str) -> None:
        path = must_exist(relative, what)
        if path is not None and path.suffix.lower() not in IMAGE_SUFFIXES:
            problems.append(f"{what} {relative!r} is not a png, jpg, webp, avif or gif")

    entrypoint = (manifest.get("runtime") or {}).get("entrypoint")
    if not entrypoint:
        problems.append('plugin.json has no "runtime.entrypoint"')
    else:
        must_exist(entrypoint, "the entrypoint")

    for name, step in (manifest.get("provision") or {}).items():
        must_exist(step.get("script", ""), f"the {name} script")

    # The programs the commands run, approved by the hash of these exact files,
    # and the pages drawn from a bundle of their own.
    for name, program in (manifest.get("programs") or {}).items():
        must_exist(program.get("path", ""), f"the {name} program")

    for page in manifest.get("pages") or []:
        if page.get("render") == "iframe":
            must_exist("ui/dist/index.html", f"the {page.get('slug')} page's bundle")

    icon = manifest.get("icon", "")
    if not icon.startswith("heroicon-"):
        must_be_image(icon, "the icon")

    for shot in manifest.get("screenshots") or []:
        if isinstance(shot, str):
            must_be_image(shot, "the screenshot")
        else:
            must_be_image(shot.get("path", ""), "the screenshot")
            if shot.get("dark"):
                must_be_image(shot["dark"], "the dark screenshot")

    if built:
        for name in NEVER_SHIPPED:
            if (root / name).exists():
                problems.append(f"{name} is in the archive; the panel writes it at install time")

        if not (root / "vendor" / "autoload.php").is_file():
            problems.append("vendor/autoload.php is missing; the panel never runs composer")

        if (root / "vendor" / "phpunit").exists():
            problems.append("vendor/ has the development packages in it")

    if problems:
        fail(problems)

    print(f"plugin: {manifest['id']} {manifest['version']} is shippable")


if __name__ == "__main__":
    main()
