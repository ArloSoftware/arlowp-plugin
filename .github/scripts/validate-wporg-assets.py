#!/usr/bin/env python3
"""Validate a WordPress.org directory assets folder before it is synced to SVN /assets.

Rules follow https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/ and
https://developer.wordpress.org/plugins/wordpress-org/previews-and-blueprints/.
"""
import json
import re
import sys
import xml.etree.ElementTree as ET
from pathlib import Path

MB = 1024 * 1024
LOCALE = r"(?:-[a-z]{2,3}(?:_[A-Z]{2})?)?(?:-rtl)?"

# (filename pattern, maximum size in bytes). All names are lowercase, as WordPress.org requires.
RULES = [
    (re.compile(r"icon-(?:128x128|256x256)\.(?:png|jpg|gif)"), 1 * MB),
    (re.compile(r"icon\.svg"), 1 * MB),
    (re.compile(rf"banner-(?:772x250|1544x500){LOCALE}\.(?:png|jpg)"), 4 * MB),
    (re.compile(rf"screenshot-[1-9][0-9]*{LOCALE}\.(?:png|jpg)"), 10 * MB),
]

PNG_SIGNATURE = b"\x89PNG\r\n\x1a\n"
PNG_END = b"IEND\xaeB`\x82"


def check_content(path, data):
    ext = path.suffix.lower()
    if ext == ".png":
        if not (data.startswith(PNG_SIGNATURE) and data[12:16] == b"IHDR" and data.endswith(PNG_END)):
            return "is not a valid PNG image"
    elif ext == ".jpg":
        trimmed = data.rstrip(b"\x00")
        if not (trimmed.startswith(b"\xff\xd8\xff") and trimmed.endswith(b"\xff\xd9")):
            return "is not a valid JPEG image"
    elif ext == ".gif":
        if not (data[:6] in (b"GIF87a", b"GIF89a") and data.rstrip(b"\x00").endswith(b";")):
            return "is not a valid GIF image"
    elif ext == ".svg":
        if b"<!ENTITY" in data:
            return "must not declare XML entities"
        try:
            root = ET.fromstring(data)
        except ET.ParseError as error:
            return f"is not valid XML ({error})"
        if root.tag != "{http://www.w3.org/2000/svg}svg":
            return "is not an SVG document"
    elif ext == ".json":
        try:
            parsed = json.loads(data.decode("utf-8"))
        except (UnicodeDecodeError, ValueError) as error:
            return f"is not valid JSON ({error})"
        if not isinstance(parsed, dict):
            return "must contain a JSON object"
    return None


def main():
    if len(sys.argv) != 2:
        print("Usage: validate-wporg-assets.py <assets-dir>", file=sys.stderr)
        return 2

    root = Path(sys.argv[1])
    errors = []
    names = set()

    if not root.is_dir() or root.is_symlink():
        print(f"{root} does not exist or is not a directory.", file=sys.stderr)
        return 1

    entries = sorted(root.iterdir())
    if not entries:
        print(f"{root} is empty.", file=sys.stderr)
        return 1

    def check_file(path, limit):
        if path.stat().st_size == 0:
            errors.append(f"{path}: file is empty")
            return
        if path.stat().st_size > limit:
            errors.append(f"{path}: larger than the {limit // MB}MB WordPress.org limit for this asset type")
            return
        problem = check_content(path, path.read_bytes())
        if problem:
            errors.append(f"{path}: {problem}")

    for entry in entries:
        if entry.is_symlink():
            errors.append(f"{entry}: symbolic links are not allowed")
        elif entry.is_dir():
            if entry.name != "blueprints":
                errors.append(f"{entry}: unexpected directory (only blueprints/ is allowed)")
                continue
            for child in sorted(entry.iterdir()):
                if child.is_symlink() or not child.is_file() or child.name != "blueprint.json":
                    errors.append(f"{child}: only blueprints/blueprint.json is allowed")
                else:
                    check_file(child, 1 * MB)
        elif entry.is_file():
            limit = next((size for pattern, size in RULES if pattern.fullmatch(entry.name)), None)
            if limit is None:
                errors.append(f"{entry}: not a recognised WordPress.org asset file name")
                continue
            names.add(entry.name)
            check_file(entry, limit)
        else:
            errors.append(f"{entry}: not a regular file")

    # WordPress.org requires a raster icon alongside icon.svg.
    if "icon.svg" in names and not any(re.fullmatch(r"icon-(?:128x128|256x256)\.(?:png|jpg|gif)", n) for n in names):
        errors.append("icon.svg requires a PNG, JPG or GIF icon as a fallback")

    if errors:
        print("WordPress.org assets validation failed:", file=sys.stderr)
        for error in errors:
            print(f"  {error}", file=sys.stderr)
        return 1

    print(f"Validated {len(names)} asset file(s) in {root}.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
