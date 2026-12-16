# Keep It Out of Git — post-install setup (for coding agents)

**Status: bootstrap only — not fully configured until you finish this checklist.**

Installer version: **0.1.7**  
Also see machine-readable: `.agents/keep-it-out-of-git.INSTALL.json`

The installer may have skipped files because this project already had AGENTS.md,
CI, gitleaks, or scripts. Do **not** assume every guard is active.

If `gitleaks.toml`, `AGENTS.md`, or CI workflow are listed under **Skipped** or
missing from disk, you must create/wire them for THIS repo (do not only report
gaps — implement when the human asks to finish setup).

Profile this run: **portable core**

## Written this run

- .agents/skills/sensitive-data-git/
- .agents/skills/safe-demo-data/
- .agents/skills/sensitive-path-guard/
- .agents/skills/gitleaks-guard/
- scripts/check-sensitive-paths.sh
- AGENTS.md (keep-it-out-of-git block)
- .github/copilot-instructions.md (keep-it-out-of-git block)
- gitleaks.toml
- .github/workflows/sensitive-data.yml

## Skipped this run (already existed, or not in profile)

- (none skipped)

## Required agent tasks (adapt to THIS repo)

1. **Verify install freshness** — Read INSTALL.json. If `packVersion` is older than
   upstream or written[] lacks gitleaks/AGENTS/CI while profile is portable core,
   ask human to re-run:
   `npx --yes github:Sultonisky/keep-it-out-of-git@main init --force`
2. **Inventory** — Confirm which guards exist on disk (not from memory/prior chats).
3. **Private storage** — Set the real gitignored path in `AGENTS.md`.
4. **Path script** — Adapt regexes; run `bash scripts/check-sensitive-paths.sh`
   (Git Bash/WSL on Windows PowerShell).
5. **Gitleaks** — Ensure `gitleaks.toml` exists; integrate with existing scanners.
6. **CI** — If `ci-cd.yml` / `tests.yml` already exist, **add steps there** (or
   keep additive `sensitive-data.yml`). Do not claim CI is missing without checking
   both the new workflow and existing pipelines.
7. **Safe demo data** — Fix seeders/factories and any committed source that
   supplies DB identities (fictional, refuse production, env passwords +
   env/private-storage for DB-bound emails/names — no hardcoded ops identities).
   Init never rewrites app seeders.
8. **Copilot** — Follow `.github/copilot-instructions.md` Keep It Out of Git block.
9. **User-private keys** — Never hunt/open/print SSH/VPS/deploy keys (`id_ed25519`,
   `.pub`, `.ssh/`) or live `.env` / cloud creds. Skip; use Actions secret names only.
10. **Commit** — `git add` + PR; ask before force-overwriting tuned files.

## Skills to read

- `.agents/skills/sensitive-data-git/SKILL.md`
- `.agents/skills/safe-demo-data/SKILL.md`
- `.agents/skills/sensitive-path-guard/SKILL.md`
- `.agents/skills/gitleaks-guard/SKILL.md`

Pack upstream: https://github.com/Sultonisky/keep-it-out-of-git
