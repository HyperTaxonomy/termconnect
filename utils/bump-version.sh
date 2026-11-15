#!/usr/bin/env bash
# Set a new plugin version everywhere it is recorded, for a release.
#
# Usage: bash utils/bump-version.sh X.Y.Z
#
# Updates the plugin header (Version:), TCONN_VERSION and readme.txt (Stable tag:), adds an
# empty `= X.Y.Z =` changelog entry to fill in, and regenerates the translation template.
# Semantic versioning: patch for fixes, minor for new features, major for breaking changes.

set -e

PLUGIN_SLUG="termconnect"
VERSION_CONSTANT="TCONN_VERSION"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
NEW="$1"

if [[ ! "$NEW" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "Usage: bash utils/bump-version.sh X.Y.Z" >&2
    exit 1
fi

cd "$ROOT"
if python3 -c '' 2>/dev/null; then PYTHON=python3; else PYTHON=python; fi

"$PYTHON" - "$PLUGIN_SLUG" "$VERSION_CONSTANT" "$NEW" <<'PY'
import re, sys

slug, constant, new = sys.argv[1:4]

def read(path):
    with open(path, newline='', encoding='utf-8') as f:
        return f.read()

def write(path, text):
    with open(path, 'wb') as f:
        f.write(text.encode('utf-8'))

def sub_once(pattern, repl, text, what):
    text, count = re.subn(pattern, repl, text, count=1, flags=re.M)
    if count != 1:
        sys.exit(f'Could not find {what}.')
    return text

main = read(f'{slug}.php')
old = re.search(r'^ \* Version:\s*(\S+)', main, re.M)
if not old:
    sys.exit('Could not find the plugin header Version.')
old = old.group(1)
as_tuple = lambda v: tuple(int(x) for x in v.split('.'))
if as_tuple(new) <= as_tuple(old):
    sys.exit(f'{new} is not higher than the current version {old}.')

main = sub_once(r'^( \* Version:\s*)\S+', r'\g<1>' + new, main, 'the plugin header Version')
main = sub_once(r"^(define\( '" + re.escape(constant) + r"', ')[^']*(' \);)", r'\g<1>' + new + r'\g<2>', main, constant)
write(f'{slug}.php', main)

readme = read('readme.txt')
readme = sub_once(r'^(Stable tag:\s*)\S+', r'\g<1>' + new, readme, 'Stable tag in readme.txt')
if not re.search(r'^= ' + re.escape(new) + r' =$', readme, re.M):
    readme = sub_once(r'^(== Changelog ==\n\n)', r'\g<1>= ' + new + ' =\n* \n\n', readme, '== Changelog == in readme.txt')
write('readme.txt', readme)

print(f'{old} -> {new}')
PY

bash utils/make-pot.sh

cat <<MSG

Next:
- Fill in the "= ${NEW} =" changelog entry in readme.txt, and add an Upgrade Notice entry
  if site owners need to act.
- New code takes "@since ${NEW}".
- Commit, tag v${NEW}, push the commit and the tag, and publish a GitHub release for the
  tag: the release workflow deploys it and attaches the zip.
MSG
