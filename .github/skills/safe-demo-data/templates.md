# Templates

## AGENTS.md section

```markdown
## Safe demo data (seeders / factories / fixtures)

Demo data **may** live in git only when it is fictional and guarded.

### Rules

- Use `Sample…` / `Test…` or Faker only — never production people rows
- Demo seeders must refuse `production` (throw or skip)
- Orchestrate demo seeds only in non-production environments
- Bootstrap passwords/PINs **and** DB-bound identities (emails/names that become
  DB rows or identify real accounts) come from env / private storage — never
  hardcode live or ops values in committed source
- Prefer idempotent seeds (`firstOrCreate` / upsert / skip-if-exists)
- Real ops imports use gitignored private storage + an explicit import command
  — do not commit live CSV/JSON into seeders
- Review **any** committed file that supplies DB identities as carefully as
  seeders/tests; path/gitleaks often miss plain emails

### This repo

- Private storage path: `<FILL — same as sensitive-data policy>`
- Demo seed entrypoint: `<FILL e.g. DatabaseSeeder / prisma/seed.ts>`
- Bootstrap password env var (if any): `<FILL e.g. SEED_BOOTSTRAP_PASSWORD>`
- Bootstrap identity env vars (if any): `<FILL e.g. BOOTSTRAP_ADMIN_EMAIL>`
```

## Laravel sketch (demo seeder)

Map local-only password **and** any DB-bound bootstrap identities through
env (optionally via a thin config wrapper); do not put real values in source
control:

```php
// Thin config wrapper — values come only from env
return [
    'demo_user_password' => env('SEED_DEMO_USER_PASSWORD'),
    'bootstrap_admin_name' => env('BOOTSTRAP_ADMIN_NAME', 'Sample Admin'),
    'bootstrap_admin_email' => env('BOOTSTRAP_ADMIN_EMAIL'),
];
```

Set secrets and any real ops identities in the local/VPS `.env` file. Document
placeholders in `.env.example` with `@example.com` only. Do not commit `.env`
or provide a real source-code fallback. The seeder fails clearly if required
secrets are missing or too short.

```php
<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo seeder must not run in production.');
        }

        $password = config('demo.demo_user_password');

        if (! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException('Set SEED_DEMO_USER_PASSWORD in the local environment (minimum 12 characters).');
        }

        $rows = [
            [
                'email' => 'sample.user.one@example.com',
                'name' => 'Sample User One',
            ],
            [
                'email' => 'sample.user.two@example.com',
                'name' => 'Sample User Two',
            ],
        ];

        foreach ($rows as $attributes) {
            User::query()->firstOrCreate(
                ['email' => $attributes['email']],
                $attributes + ['password' => Hash::make($password)],
            );
        }
    }
}
```

`firstOrCreate` uses each fictional email as a stable key, so reruns do not
overwrite existing user changes. Keep the seeder's production guard even when
orchestration is guarded:

```php
// DatabaseSeeder::run()
if (config('app.env') !== 'production') {
    $this->call(DemoUsersSeeder::class);
}
```

## Nest / Prisma sketch

```ts
import { PrismaClient } from "@prisma/client";

const prisma = new PrismaClient();

async function main() {
  if (process.env.NODE_ENV === "production") {
    throw new Error("Demo seed must not run in production.");
  }

  await prisma.user.upsert({
    where: { email: "sample.user.one@example.com" },
    update: {},
    create: {
      email: "sample.user.one@example.com",
      name: "Sample User One",
    },
  });
}

main()
  .finally(async () => {
    await prisma.$disconnect();
  });
```

Expose as `npm run seed:demo`, not as the default production migrate hook.

## PR checklist snippet

```markdown
### Safe demo data

- [ ] New seeders/factories/fixtures use `Sample…` / `Test…` / Faker only
- [ ] Demo seeders refuse production (explicit guard)
- [ ] No hardcoded live passwords/API keys (env/private storage only)
- [ ] No real/ops emails or names hardcoded where they become DB rows — env/private storage only
- [ ] Real dumps stay gitignored; imports are separate commands
```

## Copilot / other agents

Reuse the AGENTS.md section above in `.github/copilot-instructions.md` or any
instruction file. Pair with the sensitive-data policy so agents know both
“keep out” and “safe to commit.”
