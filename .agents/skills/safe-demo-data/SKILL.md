---
name: safe-demo-data
description: >-
  Write seeders, factories, and fixtures that are safe to commit: fictional
  Sample/Test identities, environment guards so demo data never runs in
  production, DB-bound identities and secrets from env/private storage (not
  hardcoded in committed source), idempotent seeds. Use when creating or
  reviewing seeders, factories, fixtures, DatabaseSeeder, demo/bootstrap data,
  or when the user asks how to keep demo data in git safely. Complements
  sensitive-data-git (what must stay out of git).
---

# Safe Demo Data (in git)

Keep It Out of Git is not “never commit any data.” It is:

1. **Never** commit real people data or live secrets
2. **Do** commit fictional seeders / factories / fixtures so demos stay
   reproducible — with hard guards

This skill covers (2). For (1), dumps, private storage, and catalogs see
[`sensitive-data-git`](../sensitive-data-git/SKILL.md).

## Non-negotiables

1. **Fictional identities only** — `Sample…` / `Test…` or Faker/`fake()`
2. **Environment guards** — demo seeders must refuse `production` (throw or no-op)
3. **Secrets and DB-bound identities from env / private storage** — never
   hardcode live passwords **or** real emails/names/usernames that become
   persisted rows or identify real accounts. That applies in **any** committed
   surface (seeders, factories, fixtures, config, constants, YAML/JSON helpers,
   scripts) — not only the files labeled “seed.” Wire env / private storage and
   read it at runtime. Path guards and gitleaks often miss plain emails — review
   those diffs by hand
4. **Idempotent where practical** — safe to re-run (`firstOrCreate` / upsert / skip)
5. **Real ops data ≠ seeder** — imports of live dumps stay in private storage +
   explicit import commands, not committed seed arrays
6. **Scan the diff** before commit for real names, emails, IDs, phones, live keys
   — anywhere identities are supplied for the DB, not only classic seeder/test
   paths

## What may live in git

| OK to commit | Not OK |
|---|---|
| `Sample User One`, `user.test@example.com` | Production/staging people rows |
| Obvious fake PINs only in **non-prod** demos | Production passwords/PINs in source |
| Password/PIN values read from `.env` / config | Secrets pasted into source literals |
| Ops/bootstrap identities via env or private storage | Real staff emails/names hardcoded in committed source |
| Tiny anonymized `*_sample.json` fixtures | Live CRM/HR/SQL dumps |
| Reference masters without PII | “Sanitized” dumps that still identify people |

## Naming conventions

```text
Sample User One
Sample Customer Two
Test Reviewer Alpha
SAMPLE-SITE-A
TSTUSER001
TST-TENANT-01
DEV-ORG-01
user.test@example.com
```

Reviewers should recognize fiction at a glance. Prefer `TST…` / `DEV…` codes
unless the test asserts a real product code-prefix generator.

## Environment guard patterns

### Portable rule

```text
if environment is production:
  refuse demo / people seeders (throw or skip with clear message)
bootstrap accounts (if any):
  documented exception + secrets and real identities from env / private storage,
  never from committed literals
local-only helpers (E2E users, etc.):
  allow only in local (or equivalent)
```

### Laravel preset (first-class)

```php
// Inside a demo seeder
if (app()->isProduction()) {
    throw new RuntimeException('Demo seeder must not run in production.');
}

// DatabaseSeeder orchestration
if (config('app.env') !== 'production') {
    $this->call(DemoPeopleSeeder::class);
}

if (config('app.env') === 'local') {
    $this->call(E2eUserSeeder::class);
}
```

Bootstrap passwords **and** DB-bound identities (emails/names that land in the
DB) come from env — not string literals in committed source:

```php
$password = env('SEED_BOOTSTRAP_PASSWORD'); // or config that only wraps env()
$email = env('BOOTSTRAP_ADMIN_EMAIL');      // no real default in git

if (! is_string($password) || strlen($password) < 12) {
    throw new RuntimeException('Set SEED_BOOTSTRAP_PASSWORD before seeding.');
}
```

**Bad (common miss):** hardcoding ops emails/names in committed source because
“it’s not a password” or “it’s only config/constants”:

```php
// BAD — becomes a tracked DB identity (any file shape)
'email' => 'alex.from.ops@company.com',
'users' => [
    ['name' => 'Alex Ops', 'email' => 'alex.from.ops@company.com'],
],
```

Put real people values in local/VPS `.env` (or a gitignored private file) and
read them at runtime. Document env keys in `.env.example` with `@example.com`
placeholders only. If an identity is also used at runtime (account protection,
allowlists), keep it env-/private-backed the same way — still never a committed
real literal.

### Nest / Prisma / Node

- Guard with `process.env.NODE_ENV === 'production'` → throw/skip
- Put seed scripts behind `npm run seed:demo` (not default prod migrate)
- Read passwords **and** any non-fictional bootstrap identities from env;
  use `Sample…` rows in seed TS/JSON that are meant to stay fictional

### Django

- Demo data in a management command guarded by `not settings.DEBUG` / explicit
  `--allow-prod` that defaults off
- Prefer factories in tests; keep `Sample…` in fixtures YAML/JSON
- Real bootstrap identities: env or private settings, not committed defaults

## Factories vs seeders vs fixtures

| Kind | Role | Git rule |
|---|---|---|
| **Factory** | Build fake rows in tests | Always fictional / Faker |
| **Seeder** | Bootstrap or demo DB | Fictional + env guard |
| **Fixture file** | Static sample for tests/docs | `*_sample` / clearly fake |
| **Import command** | Load real ops data locally | Input file gitignored; command OK in git |

Do not “seed from a tracked prod CSV.” Point imports at private storage.

## Agent checklist

When writing or reviewing anything that supplies people rows or bootstrap
accounts to the DB:

- [ ] No real names, emails, phones, government IDs, or live API keys
- [ ] No real/ops emails or names hardcoded in committed source — only env /
      private-storage loaders; `.env.example` uses fictional placeholders
- [ ] Demo seeder has an explicit production refuse
- [ ] Orchestrator does not call demo seeders in production
- [ ] Passwords/PINs **and** DB-bound identities come from env/private storage
      (or obvious fakes in non-prod only)
- [ ] Idempotent enough for re-run
- [ ] Real dumps stay out of git (private storage + import command)
- [ ] Diff scan is not limited to seeders/tests — any file that feeds DB
      identities counts (path/gitleaks will not catch ordinary emails)

## Sibling skills

- [`sensitive-data-git`](../sensitive-data-git/SKILL.md) — what must stay out; catalog
- [`sensitive-path-guard`](../sensitive-path-guard/SKILL.md) — block dump paths
- [`gitleaks-guard`](../gitleaks-guard/SKILL.md) — secret content scan

## Install

Paste the AGENTS section from [templates.md](templates.md). See
[examples.md](examples.md) for good vs bad seeders across stacks.
