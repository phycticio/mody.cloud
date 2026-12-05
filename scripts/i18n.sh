#!/usr/bin/env bash

# Mody's own words in Spanish and Catalan (tickets/spanish-by-default.md,
# parts 5 and 6). For every Mody plugin (or the ones named), in the local
# stack's app container:
#
#   1. languages/mody_cloud.pot: every text the plugin wraps in __() and its
#      friends (PHP, and the JavaScript that uses wp.i18n), from WP-CLI's
#      `wp i18n make-pot`. Mody Dashboard's also holds the analytics board's
#      and the analyst's texts (src/analytics-*.js, bundled into app/dist).
#   2. languages/mody_cloud-<locale>.po, the translations' source: made from
#      the POT the first time, then updated with `wp i18n update-po` (new
#      texts come in empty, texts gone from the code go).
#   3. languages/mody_cloud-<locale>.l10n.php, what WordPress reads
#      (`wp i18n make-php`), and mody_cloud-<locale>-<handle>.json for the
#      scripts listed in SCRIPTS below (`wp i18n make-json`, then named after
#      the script's handle, which TextDomain::script() asks WordPress for).
#
#   ./scripts/i18n.sh                    # every Mody plugin
#   ./scripts/i18n.sh mody-seo mody-agent
#
# Translate by filling the .po files' msgstr (Claude's translations, for a
# native read), then run this again and scripts/mody-translations-test.php.
# Texts the model reads (abilities' descriptions, prompts) stay English
# (rule 8): leave their msgstr empty.

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

CONTAINER="mody_cloud_app"
LOCALES=(es_ES ca)
PLURAL_FORMS="nplurals=2; plural=n != 1;"
HOST_DIR="app/web/mu-plugins"
APP_DIR="/var/www/html/web/mu-plugins"
WORK="/tmp/mody-i18n-$$" # One per run: several runs may overlap.

# plugin|source as the POT lists it|script handle
SCRIPTS=(
  "mody-seo|assets/seo-panel.js|mody-seo-panel"
  "mody-embeds|assets/mixcloud-channel-block.js|mody-mixcloud-channel-editor"
  "mody-embeds|assets/beatport-variation.js|mody-beatport-variation"
  "mody-languages|assets/language-switcher-block.js|mody-language-switcher-editor"
  "mody-languages|assets/admin-language.js|mody-admin-language"
  "mody-members|assets/register-block.js|mody-register-block"
  "mody-dashboard|src/analytics-board.js|mody-analytics-board"
  "mody-dashboard|src/analytics-chat.js|mody-analytics-board"
)

wp_cli() {
  docker exec -u www-data "$CONTAINER" wp --path=/var/www/html/wp --skip-plugins --skip-themes "$@"
}

docker ps --format '{{.Names}}' | grep -qx "$CONTAINER" || { ./bin/log "ERROR" "${CONTAINER} is not running: docker compose up -d"; exit 1; }

PLUGINS=("$@")
if [ ${#PLUGINS[@]} -eq 0 ]; then
  for DIR in "$HOST_DIR"/mody-*/; do
    NAME="$(basename "$DIR")"
    [ "$NAME" = "mody-mail" ] && continue # No screen and no words.
    PLUGINS+=("$NAME")
  done
fi

# The analytics bundles' sources live outside app/, which the container does not see.
docker exec "$CONTAINER" sh -c "rm -rf $WORK && mkdir -p $WORK/analytics/src && chmod -R 777 $WORK"
docker cp src/analytics-board.js "$CONTAINER:$WORK/analytics/src/analytics-board.js" >/dev/null
docker cp src/analytics-chat.js "$CONTAINER:$WORK/analytics/src/analytics-chat.js" >/dev/null
docker exec "$CONTAINER" chmod -R a+r "$WORK"
trap 'docker exec "$CONTAINER" rm -rf "$WORK"' EXIT

for PLUGIN in "${PLUGINS[@]}"; do
  [ -f "$HOST_DIR/$PLUGIN/$PLUGIN.php" ] || { ./bin/log "ERROR" "No plugin ${PLUGIN}."; exit 1; }
  IN="$APP_DIR/$PLUGIN"
  mkdir -p "$HOST_DIR/$PLUGIN/languages"

  # 1. The POT. The dates stay fixed, so an unchanged plugin leaves no diff.
  HEADERS='{"POT-Creation-Date":"","PO-Revision-Date":"","Report-Msgid-Bugs-To":"","Last-Translator":"","Language-Team":""}'
  MERGE=()
  if [ "$PLUGIN" = "mody-dashboard" ]; then
    wp_cli i18n make-pot "$WORK/analytics" "$WORK/analytics.pot" --domain=mody_cloud --skip-audit --quiet
    MERGE=(--merge="$WORK/analytics.pot")
  fi
  wp_cli i18n make-pot "$IN" "$IN/languages/mody_cloud.pot" --domain=mody_cloud --skip-audit --quiet \
    --exclude=vendor,node_modules,export-kit,languages --headers="$HEADERS" "${MERGE[@]}"

  # 2. The .po files.
  for LOCALE in "${LOCALES[@]}"; do
    PO="$HOST_DIR/$PLUGIN/languages/mody_cloud-$LOCALE.po"
    if [ ! -f "$PO" ]; then
      python3 - "$HOST_DIR/$PLUGIN/languages/mody_cloud.pot" "$PO" "$LOCALE" "$PLURAL_FORMS" <<'PY'
import sys
pot, po, locale, plural = sys.argv[1:5]
text = open(pot, encoding="utf-8").read()
header_end = text.index("\n\n")
header = text[:header_end]
header = header.replace('"Language: \\n"', '"Language: %s\\n"' % locale) if '"Language: \\n"' in header else header + '\n"Language: %s\\n"' % locale
if "Plural-Forms:" not in header:
    header += '\n"Plural-Forms: %s\\n"' % plural
open(po, "w", encoding="utf-8").write(header + text[header_end:])
PY
    else
      wp_cli i18n update-po "$IN/languages/mody_cloud.pot" "$IN/languages/mody_cloud-$LOCALE.po" --quiet
    fi
  done

  # 3. What WordPress reads.
  wp_cli i18n make-php "$IN/languages" --quiet
  JSON_OUT="$IN/languages/.json"
  NEEDS_JSON=""
  for ENTRY in "${SCRIPTS[@]}"; do
    [ "${ENTRY%%|*}" = "$PLUGIN" ] && NEEDS_JSON=1
  done
  if [ -n "$NEEDS_JSON" ]; then
    wp_cli i18n make-json "$IN/languages" "$JSON_OUT" --no-purge --quiet
    python3 - "$HOST_DIR/$PLUGIN/languages" "$PLUGIN" "${SCRIPTS[@]}" <<'PY'
import glob, json, os, shutil, sys
folder, plugin, entries = sys.argv[1], sys.argv[2], sys.argv[3:]
handles = {}
for entry in entries:
    owner, source, handle = entry.split("|")
    if owner == plugin:
        handles[source] = handle
merged = {}
for path in glob.glob(os.path.join(folder, ".json", "*.json")):
    data = json.load(open(path, encoding="utf-8"))
    handle = handles.get(data.get("source", ""))
    if not handle:
        continue
    locale = data["locale_data"]["messages"][""]["lang"]
    key = (locale, handle)
    if key in merged:
        merged[key]["locale_data"]["messages"].update(data["locale_data"]["messages"])
    else:
        data["source"] = handle
        merged[key] = data
for old in glob.glob(os.path.join(folder, "mody_cloud-*-*.json")):
    os.remove(old)
for (locale, handle), data in merged.items():
    with open(os.path.join(folder, f"mody_cloud-{locale}-{handle}.json"), "w", encoding="utf-8") as out:
        json.dump(data, out, ensure_ascii=False, separators=(",", ":"))
shutil.rmtree(os.path.join(folder, ".json"), ignore_errors=True)
PY
  fi
  ./bin/log "INFO" "${PLUGIN}: $(grep -c '^msgid "' "$HOST_DIR/$PLUGIN/languages/mody_cloud.pot" | awk '{print $1 - 1}') texts."
done
