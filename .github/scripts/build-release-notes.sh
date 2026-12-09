#!/usr/bin/env bash
# Builds the GitHub Release notes for a tag and writes them to a file.
#
# Usage: build-release-notes.sh <version> <tag> <output-file>
#
# The notes are GitHub's auto-generated notes (the "What's Changed" PR list, any
# "New Contributors" and the "Full Changelog" link) with the v<version> section of
# CHANGELOG.txt inserted straight after the PR list.
#
# Run from the repository root. The generate-notes call needs GH_TOKEN and
# GITHUB_REPOSITORY; set GENERATED_NOTES_FILE to read those notes from a file instead.
set -euo pipefail

version=${1:?Usage: build-release-notes.sh <version> <tag> <output-file>}
tag=${2:?Usage: build-release-notes.sh <version> <tag> <output-file>}
output=${3:?Usage: build-release-notes.sh <version> <tag> <output-file>}
changelog_file=${CHANGELOG_FILE:-CHANGELOG.txt}

section_file=$(mktemp)
trap 'rm -f "$section_file"' EXIT

# CHANGELOG.txt is mostly Markdown-compatible, so its section is used as-is apart from the tweaks below.
tr -d '\r' < "$changelog_file" | awk -v header="== v$version ==" '
  $0 == header { found = 1; next }
  found && /^== v[0-9]/ { exit }
  found { print }
' | awk '
  # Turn "Heading" underlined with dashes into a "## Heading" H2.
  /^---+[[:space:]]*$/ && have && prev ~ /[^[:space:]]/ { print "## " prev; have = 0; next }
  { if (have) print prev; prev = $0; have = 1 }
  END { if (have) print prev }
' | awk '
  # Join the hard-wrapped continuation lines of each bullet (- or *, indented up to 2 spaces) into one line.
  /^ ? ?[-*][[:space:]]/ { if (in_bullet) print bullet; bullet = $0; in_bullet = 1; next }
  in_bullet && /^[[:space:]]+[^[:space:]]/ { sub(/^[[:space:]]+/, ""); bullet = bullet " " $0; next }
  in_bullet { print bullet; in_bullet = 0 }
  { print }
  END { if (in_bullet) print bullet }
' | sed -e :a -e '/^[[:space:]]*$/{$d;N;ba' -e '}' | sed '/./,$!d' > "$section_file"

[[ -s "$section_file" ]] || { echo "$changelog_file has no entries for v$version." >&2; exit 1; }

if [[ -n "${GENERATED_NOTES_FILE:-}" ]]; then
  generated=$(cat "$GENERATED_NOTES_FILE")
else
  generated=$(gh api --method POST "repos/$GITHUB_REPOSITORY/releases/generate-notes" -f tag_name="$tag" --jq .body)
fi

# The changelog goes before whichever of "New Contributors" or "Full Changelog" comes first.
printf '%s\n' "$generated" | tr -d '\r' | cat -s | awk -v section_file="$section_file" '
  !inserted && (/^## New Contributors/ || /^\*\*Full Changelog\*\*/) {
    while ((getline line < section_file) > 0) print line
    print ""
    inserted = 1
  }
  { print }
  END {
    if (!inserted) {
      print ""
      while ((getline line < section_file) > 0) print line
    }
  }
' > "$output"
