# Examples

## Good vs bad seed rows

| Bad | Good |
|---|---|
| Name/email copied from staging | `Sample User One` / `sample.user.one@example.com` |
| Prod password in seeder source | Password from local env / env-backed config |
| Real staff email hardcoded in committed source | `env('BOOTSTRAP_ADMIN_EMAIL')` — value only in local/VPS `.env` |
| Hardcoded ops user list in git | JSON/list from env or gitignored private file; code only reads it |
| Demo seeder runs on production deploy | `isProduction()` → throw; orchestrator skips demo |
| `User::create` from tracked `customers_prod.csv` | Import command + gitignored private file |
| Factory uses “real looking” national IDs from a dump | Documented fake pattern / Faker |

## Case A — Laravel demo people

**Good**

```php
// Env-backed value only (config may wrap env; never paste the secret)
'demo_user_password' => env('SEED_DEMO_USER_PASSWORD'),
```

```php
// Inside DemoUsersSeeder::run(); User and Hash are imported.
if (app()->isProduction()) {
    throw new RuntimeException('Demo seeder must not run in production.');
}

$password = config('demo.demo_user_password');
if (! is_string($password) || strlen($password) < 12) {
    throw new RuntimeException('Set SEED_DEMO_USER_PASSWORD in the local environment (minimum 12 characters).');
}

foreach ([
    ['email' => 'sample.user.one@example.com', 'name' => 'Sample User One'],
    ['email' => 'sample.user.two@example.com', 'name' => 'Sample User Two'],
] as $attributes) {
    User::query()->firstOrCreate(
        ['email' => $attributes['email']],
        $attributes + ['password' => Hash::make($password)],
    );
}
```

Put `SEED_DEMO_USER_PASSWORD` in the local `.env` file; never add a password
literal or fallback to the seeder. `firstOrCreate` keys each row by its stable,
fictional email and leaves existing rows untouched on rerun. Keep the explicit
guard in the seeder, and call it from `DatabaseSeeder` only outside production:

```php
if (config('app.env') !== 'production') {
    $this->call(DemoUsersSeeder::class);
}
```

**Bad**

```php
// No guard; rows pasted from a spreadsheet export
User::insert(json_decode(file_get_contents(base_path('data/users.json')), true));
```

## Case B — bootstrap / ops accounts (documented exception)

**Good**

- Email/name may be **configured via env or private storage** (still prefer
  non-personal `admin@example.com` / `Sample…` placeholders in `.env.example`)
- Password **only** from env (e.g. `SEED_BOOTSTRAP_PASSWORD`, min length enforced)
- Skip create if user already exists
- If the identity is also used at runtime (allowlists, protected accounts), keep
  the same env/private source — still no committed real literal

**Bad**

```php
// Any committed file — both are wrong
'password' => 'CompanyProdPassword2024!',
'email' => 'alex.from.ops@company.com',
'users' => [
    ['name' => 'Alex Ops', 'email' => 'alex.from.ops@company.com', 'role' => 'admin'],
],
```

Path checks and gitleaks usually will **not** flag those emails. Agents must
reject them in review the same way as a hardcoded password.

## Case B2 — any committed source that feeds DB identities

Hardcoded people data is unsafe whether it lives in a seeder, a config file,
constants, YAML, a “settings” JSON, or a helper script. If the value becomes a
DB row or identifies a real account, treat it as a PII/credential surface.

**Good**

```php
'admin_email' => env('BOOTSTRAP_ADMIN_EMAIL'),
'extra_users' => json_decode(env('BOOTSTRAP_EXTRA_USERS', '[]'), true) ?: [],
```

`.env.example` documents keys with fictional values; real people live only in
local/VPS `.env` (or private storage).

**Bad**

Assume “only seeders/tests need anonymizing” and leave real emails in other
committed files because “password already comes from env.”

## Case C — E2E user

**Good**

- Allowed only when `env === local` (or equivalent)
- Email/password from env; if unset → skip with a message

**Bad**

- E2E user seeded on staging/production with a shared password in git

## Case D — Nest Prisma

**Good**

```ts
if (process.env.NODE_ENV === "production") {
  throw new Error("Demo seed must not run in production.");
}
await prisma.user.upsert({ where: { email: "sample.user.one@example.com" }, ... });
```

**Bad**

Default `prisma migrate deploy` in prod also runs a seed that inserts real-looking staff.

## Case E — fixture file

**Good:** `tests/fixtures/orders_sample.json` with `Sample Customer One`  
**Bad:** `tests/fixtures/orders_last_week.json` exported from prod

## Decision flow

```text
Need data in the repo for demos/tests?
  ├─ Real people or live secrets? → NO — private storage + import command
  └─ Fictional?
        ├─ Add Sample/Test or Faker rows
        ├─ Guard: refuse production
        ├─ Secrets + DB-bound identities from env / private storage
        │     (never real literals in committed source)
        └─ Commit seeder/fixture — this is the safe path

Reviewing a PR that supplies people to the DB (any file)?
  └─ Scan for hardcoded emails/names/passwords that become DB rows
        even if path/gitleaks is green
```
