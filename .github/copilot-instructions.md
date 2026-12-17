# Repository-specific safety rules

- Keep real asset registers, employee data, credentials, API tokens, exports, database dumps, backups, logs, and generated documents out of Git.
- Treat `storage/app/private/` as private; `storage/app/private/.gitignore` is its only allowed tracked file.
- Use fictional deterministic fixtures and reserved example domains. Never copy production records into tests or seeders.
- Before staging, review `git status --short` and `git diff --cached --name-only`; do not stage all files blindly.
- Run `bash scripts/check-sensitive-paths.sh` and preserve the required Gitleaks check in `.github/workflows/ci.yml`.
- Never print a detected secret in a report or allowlist. Rotate exposed credentials and follow [the data-safety policy](../docs/data-safety.md).

<!-- keep-it-out-of-git:start -->
## Keep It Out of Git (required follow-up)

Bootstrap may be incomplete if this repo already had AGENTS/CI/gitleaks.

1. Read `.agents/keep-it-out-of-git.POST_INSTALL.md` and
   `.agents/keep-it-out-of-git.INSTALL.json` first.
2. Do not assume every guard file was written — check INSTALL.json written vs skipped.
3. Complete project-specific setup: private storage path, path-script regexes,
   gitleaks, CI wiring into *existing* workflows if present, safe-demo-data for
   seeders and any source that hardcodes DB-bound emails/names.
4. Skills live under `.agents/skills/` (sensitive-data-git, safe-demo-data,
   sensitive-path-guard, gitleaks-guard). Read those SKILL.md files when relevant.
5. Ask before overwriting human-tuned AGENTS/CI/gitleaks.
6. **User-private keys:** never search/open/print `id_ed25519`, `.pub`, `.ssh/`,
   live `.env`, or cloud cred JSON. Deploy auth stays in GitHub Actions secrets.
<!-- keep-it-out-of-git:end -->

