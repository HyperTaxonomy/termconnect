#!/usr/bin/env bash
# Build language packs from the translations in languages/, as WordPress.org would,
# for testing them on a local site.
#
# The plugin doesn't ship translations: WordPress installs them from translate.wordpress.org
# as language packs, into wp-content/languages/plugins/. This writes the same files from
# each languages/as-the-crow-flies-<locale>.po: the .mo for PHP strings and one JSON per
# editor script, named by the MD5 of the script's path as WordPress expects.
#
# Usage: bash utils/build-language-pack.sh <wp-content/languages/plugins directory>
# Requires GNU gettext (msgfmt) and Python.

set -e

PLUGIN_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLUGIN_NAME="termconnect"
DEST="${1:?Usage: bash utils/build-language-pack.sh <wp-content/languages/plugins directory>}"

mkdir -p "$DEST"
for po in "$PLUGIN_ROOT"/languages/"$PLUGIN_NAME"-*.po; do
    [ -e "$po" ] || continue
    base="$(basename "$po" .po)"        # e.g. termconnect-ru_RU
    locale="${base#"${PLUGIN_NAME}"-}"  # e.g. ru_RU
    msgfmt --check -o "$DEST/$base.mo" "$po"
    rm -f "${DEST:?}/${base:?}"-*.json
    python "$PLUGIN_ROOT/utils/make-json.py" "$PLUGIN_ROOT" "$PLUGIN_NAME" "$locale" "$DEST"
    echo "Built $locale in $DEST"
done
