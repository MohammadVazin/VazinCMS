#!/usr/bin/env bash
# Standalone installer and historical managed recovery entrypoint.
set -Eeuo pipefail
umask 077

SOURCE="$(cd "$(dirname "$0")/.." && pwd -P)"
if [[ ${1:-} == --standalone ]]; then
  shift
  exec php "$SOURCE/scripts/standalone-install.php" "$@"
fi

if [[ ${1:-} == --standalone-upgrade ]]; then
  shift
  exec php "$SOURCE/scripts/standalone-upgrade.php" "$@"
fi

# Preserve previous deployments' recovery helpers and journals. Managed
# upgrades are unavailable in this standalone release, including for root.
SITE_ROOT="$(printenv INSTALL_DIR 2>/dev/null || true)"
RECOVER_ONLY=0

usage() {
  echo "Usage: $0 --standalone | --standalone-upgrade | --recover-only --site-root <exact-managed-root>" >&2
}

while (($#)); do
  case "$1" in
    --site-root)
      (($# >= 2)) || { usage; exit 2; }
      SITE_ROOT="$2"
      shift 2
      ;;
    --recover-only)
      RECOVER_ONLY=1
      shift
      ;;
    *)
      usage
      exit 2
      ;;
  esac
done

if [[ $RECOVER_ONLY -ne 1 ]]; then
  echo 'Managed upgrades are disabled. Use --standalone or --standalone-upgrade.' >&2
  exit 2
fi
[[ $EUID -eq 0 ]] || { echo 'Managed recovery requires root.' >&2; exit 1; }

case "$SITE_ROOT" in
  /var/www/vazin-sites/travel-vazin-online)
    SITE_KEY='travel-vazin-online'
    SITE_HOST='travel.vazin.online'
    ;;
  /var/www/vazin-sites/visa-vazin-online)
    SITE_KEY='visa-vazin-online'
    SITE_HOST='visa.vazin.online'
    ;;
  /var/www/vazin-sites/studio-vazin-online)
    SITE_KEY='studio-vazin-online'
    SITE_HOST='studio.vazin.online'
    ;;
  *)
    echo 'Site root is not in the exact managed-site allowlist.' >&2
    exit 2
    ;;
esac

STATE_ROOT="/var/lib/vazincms-deploy/$SITE_KEY"
HELPER="$SOURCE/deploy/atomic_release.py"
for command in python3 nginx curl flock systemctl sha256sum; do
  command -v "$command" >/dev/null || { echo "Missing dependency: $command" >&2; exit 3; }
done
[[ "$SOURCE" != "$SITE_ROOT" && "$SOURCE" != "$SITE_ROOT/"* ]] || exit 2
(cd "$SOURCE" && sha256sum -c MANIFEST.sha256 >/dev/null)
[[ -f "$STATE_ROOT/install.lock" && ! -L "$STATE_ROOT/install.lock" ]] || {
  echo 'Use the original managed release for this site.' >&2; exit 70;
}
exec 9<"$STATE_ROOT/install.lock"
flock -n 9 || { echo 'Another CMS operation is active.' >&2; exit 75; }

health() {
  local expected="$1" body='' attempt
  for attempt in $(seq 1 30); do
    body="$(curl -fsS --max-time 2 --resolve "$SITE_HOST:443:127.0.0.1" "https://$SITE_HOST/health" 2>/dev/null || true)"
    if BODY="$body" EXPECTED="$expected" python3 - <<'PY'
import json, os
try:
    value = json.loads(os.environ.get("BODY", ""))
except Exception:
    raise SystemExit(1)
raise SystemExit(0 if isinstance(value, dict) and value.get("ok") is True and value.get("service") == "VazinCMS" and value.get("version") == os.environ["EXPECTED"] else 1)
PY
    then
      return 0
    fi
    sleep 1
  done
  return 1
}

# Validate the original journal, previous version pair and exact target
# before stopping any service. Never install a replacement release helper.
status="$(python3 -I "$HELPER" status "$STATE_ROOT")"
if [[ "$status" == none ]]; then
  echo "No pending CMS deployment remains for $SITE_KEY."
  exit 0
fi
[[ "$status" == pending ]] || exit 70
versions="$(python3 -I - "$HELPER" "$STATE_ROOT" "$SITE_ROOT" <<'PY'
import json, os, runpy, stat, sys
from pathlib import Path
helper = runpy.run_path(sys.argv[1])
state, target = map(Path, sys.argv[2:])
helper['secure_chain'](state)
marker = helper['marker_path'](state)
info = os.lstat(marker)
if not stat.S_ISREG(info.st_mode) or info.st_uid != 0 or info.st_mode & 0o077:
    raise SystemExit('Unsafe deployment journal.')
record = json.loads(marker.read_text(encoding="utf-8"))
old, new = record["old"]["version"], record["new"]["version"]
helper['load_marker'](state, target, old, new)
print(old, new)
PY
)"
read -r OLD_VERSION NEW_VERSION <<<"$versions"
systemctl stop nginx
python3 -I "$HELPER" recover "$STATE_ROOT" "$SITE_ROOT" "$OLD_VERSION" "$NEW_VERSION"
nginx -t
systemctl start nginx
health "$OLD_VERSION" || {
  systemctl stop nginx
  echo 'Recovered CMS did not pass exact old-version health.' >&2
  exit 70
}
[[ "$(python3 -I "$HELPER" status "$STATE_ROOT")" == none ]] || exit 70
echo "Recovered the pending managed release for $SITE_KEY."
