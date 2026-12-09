# FigureEdu

Multi-tenant school management (SaaS) for Nigerian private nursery, primary and
secondary schools, built by Figuraid. One Laravel app and one MySQL database
serve every school; each school gets its own branded portal on
`{slug}.<platform domain>` or its own custom domain.

The product requirements are in the PRD (School ERP PRD, Dec 2026). The build
follows its milestones in order; this README gains a section per milestone.

## Stack

Laravel 12 (PHP 8.3) · MySQL 8 / MariaDB 10.6+ (SQLite for local dev and tests) ·
Blade + Livewire 3 + Alpine.js + Tailwind (compiled at build time) · Breeze
session auth · spatie/laravel-permission (roles per school) ·
spatie/laravel-activitylog (audit trail). Database queue driven by cron, so it
runs on cPanel shared hosting.

## Local setup

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Schools are resolved from the request host, so point the platform domain and
its subdomains at your machine, e.g. in `/etc/hosts`:

```
127.0.0.1 figureedu.test admin.figureedu.test demo.figureedu.test
```

Then open:

| URL | Who | Seeded login (password `password123`) |
|---|---|---|
| http://admin.figureedu.test:8000 | Figuraid back office | admin@figuraid.test |
| http://demo.figureedu.test:8000 | Demo Academy Abuja | proprietor@demo.test, principal@demo.test, bursar@demo.test, admin@demo.test |
| http://figureedu.test:8000 | Public platform page | — |

Create a real back-office user with `php artisan figureedu:make-admin you@figuraid.com "Your Name"`.

Run the tests with `php artisan test`.

## Milestone 1: Foundation

**Tenancy**

- `schools`, `school_domains` (custom domains) and `school_modules` (per-school
  feature switches). Plans and modules are in `config/figureedu.php`; creating a
  school switches on its plan's modules, and add-ons are switched on by hand.
- `App\Support\Tenancy\CurrentSchool` holds the school for the request (or a
  job: `CurrentSchool::run($school, fn () => ...)`). It also sets the
  spatie/permission team id, so roles are per school.
- `App\Http\Middleware\ResolveTenant` runs first in the `web` group and works
  out the school from the host: `admin.<domain>` is the back office, the bare
  domain is the public page, `{slug}.<domain>` or a `school_domains` entry is a
  school, and anything else is a 404.
- Tenant-owned models use `App\Models\Concerns\BelongsToSchool`: a global scope
  filters every query to the current school, new records are stamped with its
  `school_id`, `school_id` cannot be mass-assigned, and a record can never be
  created for or moved to another school. In a web request with no school, the
  scope returns no rows.
- Route middleware: `tenant` (school routes; 404 off a school host, 503 when
  suspended, read-only when the platform bill is overdue), `platform` (back
  office), `module:<key>` (404 when the module is off).
- URLs use ULIDs (`HasPublicUlid`), never sequential ids.

**Auth and roles**

- Breeze session auth with no public sign-up and no self-deletion. Sign-in is
  scoped to the host: a school host signs in only that school's users; the
  back-office host signs in only platform admins. The same email can have a
  separate login in each school (a parent with children in two schools).
- 15-minute lockout after 5 failed attempts; 10-character minimum passwords
  (checked against breached-password lists in production); 30-minute sessions;
  encrypted session payload. Password links always open on the user's school host.
- Default school roles: proprietor, principal, bursar, admin officer, class
  teacher, subject teacher, storekeeper, parent, student. Permissions per role
  are in `App\Services\RolePermissions` and grow with each milestone.

**Audit**

- spatie/laravel-activitylog with `App\Models\Activity`: each entry records
  `school_id`, IP address and user agent, and cannot be changed or deleted by
  the app. Schools and users log their changes; the school audit log is at
  `/audit-log` for roles with `audit.view`.

**Back office** (`admin.<domain>`)

- School list and search; create a school (provisions modules, roles and the
  proprietor login, and emails the proprietor a set-password invite); edit
  plan, branding, status and modules; add and remove custom domains.

**Security headers**: CSP (outside local dev), X-Frame-Options,
X-Content-Type-Options, Referrer-Policy, Permissions-Policy, and HSTS on HTTPS.

**Tests**: `tests/Feature/Tenancy` proves a school A user gets a 404 on any
school B record, by URL, by host and by session, and covers host resolution
and login scoping. `tests/Feature/Admin` covers the back office.

**Not yet built** (later milestones in the PRD): two-factor sign-in for
proprietor, bursar and platform admins, new-device alerts, and other-device
sign-out; parent one-time-code login; platform admin impersonation (with
reason and logging); CSP nonces in place of `'unsafe-inline'`.
