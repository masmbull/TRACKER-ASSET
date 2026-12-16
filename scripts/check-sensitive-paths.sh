#!/usr/bin/env bash
# Fail if git-tracked paths look like real people data, secrets, or local backups.
# Copy into a target repo as scripts/check-sensitive-paths.sh and adapt regexes.
# Patterns are predictive across domains (not HR-only). Extend from AGENTS.md.
set -euo pipefail

root="$(git rev-parse --show-toplevel 2>/dev/null || pwd)"
cd "$root"

blocked_regexes=(
  # Env / backups / DB
  '(^|/)\.env($|\.)'
  '(^|/)bak/'
  '\.bak$'
  '\.(sql|dump|backup)$'

  # People / ops tabular dumps under tracked data trees
  '(^|/)data/.*\.(xlsx|xls|xlsm|ods|csv|tsv)$'
  '(^|/)(exports|imports|uploads)/.*\.(xlsx|xls|xlsm|ods|csv|tsv|zip)$'

  # Credential / key material filenames
  'service[-_]?account.*\.json$'
  'credentials\.json$'
  '(^|/).*credentials.*\.(json|ini|yml|yaml)$'
  '\.(pem|p12|pfx)$'
  # SSH / VPS / deploy keys — private AND public stay out of git
  # (use GitHub Actions secrets / local SSH agent; never commit "just the .pub").
  # Optional groups are written as (\.pub)? rather than (|\.pub): GNU grep
  # accepts the empty alternative, but the regex engine behind Git Bash on
  # Windows rejects it ("empty (sub)expression") and the pattern then matches
  # nothing at all - the guard looked green while enforcing none of these.
  '(^|/)\.ssh/'
  '(^|/)id_(rsa|ed25519|ecdsa|dsa)(\.pub)?$'
  '(^|/).*_(rsa|ed25519|ecdsa|dsa)(\.pub)?$'
  '(^|/)(deploy|vps|server|github|ci|actions?)[_-]?.*(key|ssh)(\.pub)?$'
  '(^|/).*ed25519.*\.(key|pem|pub)$'
  '(^|/)\.kube/config$'
  'kubeconfig'
  '\.tfstate(\.backup)?$'

  # Private app storage (Laravel + generic)
  '(^|/).*storage/app/private/'
  '(^|/)(storage|var|\.data)/private/'
  '(^|/).*/(credentials|secrets)/'
  '(^|/)uploads/private/'

  # Ops / debug artifacts that often contain tokens or PII
  '(^|/)deploy[-_]?logs?/'
  '(^|/)ci-logs?/'
  '\.har$'
  'heapdump'
  '(^|/)core\.[0-9]+$'

  # This repo's runtime data and build leftovers (.gitignore mirrors these):
  # imports, generated documents and attachments are operational data.
  '(^|/)storage/app/(imports|documents|attachments)/'
  '(^|/)IT Assets\.xlsx$'
  '\.(sqlite|sqlite3|db|sql\.gz|kdbx|log)$'
  '\.key$'
  # The RustDesk setup script carried the self-hosted server key and the
  # default password, and public/downloads/ is served by the web server.
  '(^|/)public/downloads/.*rustdesk'
)

allowed_regexes=(
  '(^|/)\.env\.example$'
  # Tracked sentinel that keeps the private directory in git (see
  # docs/data-safety.md) - everything else under it is blocked above.
  '(^|/)storage/app/private/\.gitignore$'
  # Existing source-code snapshot, not an operational-data backup; the only
  # .bak path exempted by the guard (docs/data-safety.md).
  '(^|/)agent/TrackerAgent/InstallerWindow\.xaml\.cs\.bak$'
  # '(^|/)data/reference_stub\.json$'
  # '(^|/)data/geo_regions\.(json|js)$'
  # '(^|/)tests/Fixtures/.*_(sample|invalid)\.(csv|json)$'
)

is_allowed() {
  local path="$1"
  local re
  for re in "${allowed_regexes[@]}"; do
    if [[ "$path" =~ $re ]]; then
      return 0
    fi
  done
  return 1
}

fail=0
while IFS= read -r path; do
  [[ -z "$path" ]] && continue
  if is_allowed "$path"; then
    continue
  fi
  for re in "${blocked_regexes[@]}"; do
    if [[ "$path" =~ $re ]]; then
      echo "BLOCKED tracked path: $path  (matched /$re/)"
      fail=1
      break
    fi
  done
done < <(git ls-files -z | tr '\0' '\n')

if [[ "$fail" -ne 0 ]]; then
  echo
  echo "Sensitive-path check failed. Keep real people data, credentials, and bak/ out of git."
  echo "Prefer gitignored private storage (see AGENTS.md for this repo's path)."
  exit 1
fi

echo "Sensitive-path check passed."
