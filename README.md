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
| http://demo.figureedu.test:8000 | Demo Academy Abuja | proprietor@demo.test, principal@demo.test, bursar@demo.test, admin@demo.test; teachers are `firstname.lastname@demo.test`, e.g. obinna.eze@demo.test |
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

## Milestone 2: Setup and people

**Setup wizard** (`/setup`, roles with `setup.manage`)

- A getting-started checklist, plus one click to create the standard Nigerian
  structure (`App\Services\StandardStructure`): session and three terms,
  sections Creche–SSS, classes and arms, subjects per class (with SSS
  electives), WAEC A1–F9 grading for SSS and A–F below, and CA 40 / exam 60.
- Screens to change each part: term dates and the current term; grading
  scales and bands (must cover 0–100 with no overlaps); CA/exam columns per
  section (must add up to 100); classes, arms, class teachers and subject
  teachers per arm; subjects per class; logo, colours and school rules.
- School rules (proprietor only), stored in `schools.settings` with defaults
  in `config/figureedu.php`: admission number prefix, positions on report
  cards (default on), who publishes results (default principal and
  proprietor), and what owing parents see (default full results).

**People**

- Students: admit, edit, move class, withdraw/transfer out and reinstate
  (never deleted), photo, ID card PDF. Admission numbers are
  `PREFIX/YEAR/0001`. NIN, NLIN and medical notes are encrypted at rest and
  only shown to roles with `students.sensitive`. Each session's class is an
  enrolment row, so class history is kept.
- Parents/guardians are matched by phone number (stored as +234…), so
  siblings share one parent record; link and unlink parents per student.
- Staff: profile, TRCN number, qualifications, optional login with roles
  (an email invite to set a password; only a proprietor can grant
  proprietor), subject and class assignments, and exit, which disables the
  login and signs the person out on their next request.
- Excel/CSV import for students and staff with downloadable templates.
  Every row is checked first; if any row fails, nothing is saved and the
  problems are listed by row number.

**Demo data**: `php artisan migrate:fresh --seed` creates Demo Academy Abuja
with 450 students from Creche to SSS 3, 47 staff, and parents shared between
siblings.

**Tests**: `tests/Feature/Setup`, `tests/Feature/People`, and
`tests/Feature/Tenancy/IsolationSweepTest`, which finds every tenant model
and every school route that takes a record and proves school A gets a 404
on school B's record. A new route parameter fails that test until a
resolver for it is added.

`php artisan figureedu:sync-roles` applies role permission changes to
existing schools after an upgrade.

## Departments and roles

- Departments are records (`/departments`): name, short code, type
  (management, academic, finance, administration, support), a head and
  their staff. Every new school starts with Management, Finance,
  Administration, Sciences, Languages, Humanities, Early Years and Primary,
  Student Welfare, and Facilities and Support; schools can add their own.
  The staff list filters by department, the staff form picks one, and the
  staff import matches departments by name or code.
- The Finance department has its own roles alongside the bursar:
  - **Finance manager**: everything in fees, approves other people's
    payments, sees staff bank details and the audit log.
  - **Accountant**: sets fees and discounts, raises invoices, records
    payments; cannot approve them.
  - **Cashier**: records payments at the bursary window; cannot change fees
    or approve.
- `/roles` shows every role, what each one can do in plain words, and who
  holds it. Run `php artisan figureedu:sync-roles` after upgrading: it adds
  the new roles and the default departments to existing schools.

## Milestone 3: Results

**Score entry** (`/results`)

- Each teacher sees their subject-and-class pairs with how many scores are
  in. The score grid has one column per CA/exam component; each cell saves
  on change and is checked against the column's maximum. Changes queue on
  the device first (localStorage) and are sent to `/results/sync`, which
  applies each change once by its client id, so a flaky connection never
  loses or double-applies a score. Milestone 5 moves this queue to IndexedDB
  for full offline use.
- Only the teacher assigned to a subject in an arm can enter it; the
  principal and proprietor (`results.override`) can enter any. Every change
  to an existing score is kept in `score_audits`.
- Class teachers rate affective and psychomotor traits (5 to 1), record days
  present and absent, and write a comment, with a suggestion based on the
  student's average.

**Broadsheet, approval and publication**

- Per arm and term: subject totals and grades, average, position, Excel
  export, and principal's comments (with suggestions). Positions use
  competition ranking (1, 2, 2, 4); a subject with no scores is left out of
  the average.
- Draft → approved (principal) → published (roles in the school's
  `result_publishers` setting). Publishing locks the scores. After that,
  only `results.override` can change a score, a reason is required, the
  change is logged with the old and new value, and the results recompute.

**Report cards**

- One student's card as a PDF, or a whole arm queued as one PDF
  (`GenerateReportCards` on the database queue), downloaded through a
  10-minute signed link. Files are stored under `storage/app/private`,
  never in `public`.
- Each published card has a QR code that opens `/verify/{code}` on the
  school's own address, which confirms the student, class, term and
  average.

**Demo data** now includes scores for every JSS and SSS arm this term,
computed but not approved. Every demo staff login uses `password123`.

**Tests**: `tests/Feature/Results`, including "a subject teacher cannot
edit another teacher's subject" and "published scores cannot change without
a logged reason".

## Milestone 4: Fees and payments

All money is stored as whole kobo (`App\Support\Money` formats it).

**Setup** (`/fees/items`, `/fees/structure`, `fees.manage`: proprietor and bursar)

- Fee items with an order (a part payment clears lower numbers first) and
  an optional flag (bus, lunch: billed only to students who take them).
- Fee structure: an amount per class per item per term, entered in naira,
  with "copy from another term".
- Discounts: percentage or fixed, on one item or all compulsory items,
  given to students from their fees page.

**Invoices** (`/fees/invoices`)

- "Generate invoices" raises one invoice per active student for a term
  (`INV/YEAR/00001`), skipping students who already have one. An unpaid
  balance from earlier invoices becomes a "Balance brought forward" line,
  paid before anything else, and the old invoice is marked "carried".
  Credit from overpayments is used straight away.
- Instalment plans (they must add up to the balance), PDF invoice, and
  voiding an unpaid invoice (logged in full in the audit log).

**Payments**

- Pay link: a signed link per invoice that parents open without logging in.
  They can pay all or part of the balance through Paystack; the return page
  checks with Paystack before showing success.
- Dedicated accounts: a Paystack virtual bank account per student; transfers
  to it are recorded automatically.
- Webhook: `POST https://{platform domain}/webhooks/paystack`. The HMAC
  SHA-512 signature is checked, every event is stored once in
  `webhook_events`, and confirming a payment is idempotent on its
  reference, so a repeated webhook never creates a second payment.
- Allocation (`PaymentAllocator`) pays the oldest open lines first: oldest
  term, then item order. Anything left over is kept as credit.
- Manual payments (cash, transfer, POS, bank deposit) with a photo or PDF
  of the teller. The payment waits for a second person (`payments.approve`,
  not the recorder) if the recorder cannot approve, or if the amount is at
  or over the school's `manual_payment_approval_threshold_kobo` (default
  ₦50,000). Receipts are `RCP/YEAR/00001` PDFs.
- Debtors list per class with overdue instalments and Excel export.
- `fee_clearance_rule` (`FeeClearance`): what a parent who owes may see of
  published results: `full` (default), `partial` or `none`. The parent
  portal (Milestone 5) applies it; report cards show the outstanding
  balance.

**Configuration**: set `PAYSTACK_PUBLIC_KEY`, `PAYSTACK_SECRET_KEY` and
optionally `PAYSTACK_DEDICATED_BANK`. Each school's Paystack subaccount
code goes in its `paystack_subaccount` setting so funds settle to the
school. Add the webhook URL in the Paystack dashboard.

**Demo data**: fee items and this term's structure for every class,
invoices for all students, and online payments for most of them.

**Tests**: `tests/Feature/Fees`, including "the same webhook twice creates
one payment" and "allocation pays the oldest lines first".

## Milestone 5: Parents, attendance and messaging

**Parent portal** (`/parent`, on the school's own address, mobile first)

- Sign in with a phone number and a 6-digit SMS code; no password. The
  number must belong to a guardian of a current student. The reply is the
  same whether or not the number is on file. Codes are hashed, last 10
  minutes and allow 5 tries; at most 3 are sent per number per 15 minutes.
  The first sign-in creates the parent's login and links every guardian
  record with that phone, so one login covers siblings.
- Each child: fee balance with the pay link, receipts, published results
  (subject to `fee_clearance_rule`: `partial` shows the average and
  position but no report card), report card PDF, attendance and
  assignments. A parent can only ever open their own children (404
  otherwise).

**Attendance** (`/attendance`)

- The class teacher (or anyone with `attendance.manage`) takes a daily
  register: present, absent, late or excused. Past days can be corrected;
  future days cannot.
- Parents of children marked absent or late today get one alert
  (`absence_alerts` setting).
- Works offline: marks are kept in the browser (IndexedDB) and sent when
  the connection returns, each batch once (sync receipts). The score grid
  uses the same queue. A service worker keeps the register and grid pages
  available offline.

**Messaging** (`/messages`)

- WhatsApp first, SMS as the fallback (`messaging_channel` per school).
  Drivers are set by `WHATSAPP_DRIVER` (`log` or `cloud`, the WhatsApp
  Cloud API) and `SMS_DRIVER` (`log` or `termii`). `log`, the default,
  only writes to the log.
- Quiet hours (`quiet_hours` setting, default 21:00 to 07:00 Lagos time):
  nothing but sign-in codes goes out; messages wait until the end.
- Numbers that reply STOP are skipped (except sign-in codes); the school
  can remove an opt-out on request.
- Automatic messages: absence alerts, a receipt on every payment, a notice
  when results are published, a note when homework is set, and fee
  reminders (`figureedu:fee-reminders`, scheduled daily at 10:00, every
  `fee_reminder_interval_days` days per family, with the pay link).
- Broadcasts to all parents, a class, an arm, parents who owe, or staff, with a count
  before sending; each phone gets one copy. Schools can change the wording
  of every automatic message (`/messages/templates`).

**Staff work**

- Assignments: teachers set homework only for the class and subject they
  teach, with an optional file; parents can be notified.
- Staff attendance: clock in and out from the dashboard (late after 15
  minutes past the school's start time), and a daily sheet for the admin
  (`staff_attendance.manage`).
- Leave: staff apply; the head of their department or anyone with
  `leave.approve` decides, never on their own request.
- Lesson notes: submitted weekly per class and subject, reviewed
  (`lesson_notes.review`), returned with a note, resubmitted, approved.

**Demo data**: three weeks of registers and staff sign-ins, homework,
lesson notes in each state, leave requests, a PTA broadcast and recent
receipts. Parents can sign in with any guardian phone; with the `log`
driver the code is in `storage/logs/laravel.log` and in the Messages page.

**Tests**: `tests/Feature/Engagement`.

## Milestone 6: Dashboard and go-live

**Proprietor dashboard** (`/dashboard`, `dashboard` module)

- Fees collected against expected this term with the collection rate,
  payments today, payments waiting for approval, and the top five debtors
  (`fees.view`).
- Attendance today (registers taken, absences) and for the term; students
  by class; how many classes have published results.
- Staff today: clocked in, on leave, late this week, leave and lesson notes
  waiting for a decision.
- Each block shows only to roles with the matching permission; teachers see
  their clock-in and their own work.
- **Getting started** checklist for the proprietor and admin (logo,
  classes, staff logins, subject teachers, students, fees, invoices,
  parents), shown until every step is done.

**Term close and promotion** (`/session`, `session.manage`: proprietor and
principal)

- Checklist for the current term: each class's result status, missing
  scores (expected = students × compulsory subjects × assessment columns)
  and what is owed (carried onto next term's invoices).
- Closing needs every class published, or "close anyway" with a reason. The
  checklist is written to the audit log. Within a session the next term
  becomes current.
- After the last term: promotion by each student's average across the
  session against `promotion_pass_mark` (default 40). At or above it they
  move up, below it they repeat, and the final class graduates (status
  `graduated`, kept as alumni). Any row can be overridden; applying is per
  class or all at once, and is safe to repeat. Every decision is stored in
  `promotions`.
- "Start the next session" makes its first term current once everyone has
  a decision.

**Support** (`/support`, `support.use`)

- The school's private room with Figuraid: requests with a category,
  priority and screenshot, threaded replies, "mark as solved". "Cannot log
  in" and "payments not posting" are always urgent and send an SMS to
  `SUPPORT_ONCALL_PHONE` at any hour.
- Back office (`admin.{domain}/support`): every school's tickets, urgent
  first, overdue ones highlighted (30 minutes urgent, 4 hours otherwise),
  time to first reply and to solve. The visit log records each monthly
  visit; the proprietor signs it off from the support page.

**Guided tours** (Driver.js)

- Proprietor, staff, bursar, teacher (score grid and register) and parent
  tours start the first time each role opens the page, and from the `?`
  help menu at any time. English or Pidgin (chosen in the help menu).
- Steps are stored in `product_tours`. Figuraid edits them in the back
  office (`/tours`) without a release, and can make a tour run again for
  everyone. `user_tour_progress` records completions and skips per user.

**FigureEdu billing**

- Back office (`/billing`): term invoices to schools (active students ×
  plan price, less the founding discount, `FOUNDING_DISCOUNT_PERCENT`,
  default 20%), once per period. Transfers are recorded by hand; invoices
  can be voided.
- Schools see their invoices at `/billing` and pay by Paystack (the webhook
  confirms it). `figureedu:platform-billing` (daily) reminds proprietors by
  SMS from 3 days before the due date, weekly, and puts a school in
  read-only mode 30 days after the due date. Billing, support and sign-out
  still work in read-only mode. Paying restores access straight away.

**Operations**

- `figureedu:backup` (nightly, 02:00): database dump (mysqldump, or the
  SQLite file) and a zip of uploads to the `backups` disk. Backups older
  than `BACKUP_KEEP_DAYS` (14) are deleted. Set `BACKUP_DRIVER` to
  off-server storage.
- `figureedu:paystack-reconcile` (daily): re-checks started Paystack
  payments in case a webhook was missed.
- [cPanel deployment guide](docs/deployment-cpanel.md): document root,
  wildcard subdomains, SSL, `.env`, cron for the scheduler and queue,
  backups and the restore drill, updates, and a per-school go-live
  checklist.

**Demo data**: a paid FigureEdu invoice, a solved support request and a
visit waiting for the proprietor's sign-off. Platform admin:
`admin@figuraid.test`.

**Tests**: `tests/Feature/GoLive`.

## Milestone 7: AI school assistant

Plus and Complete plans (`ai_assistant` module). The assistant answers
parents on WhatsApp and in the parent portal ("Chat with the school"),
using only the school's own data and knowledge base.

**What it can do**

- Answer from the **knowledge base** (`/assistant/knowledge`,
  `assistant.manage`): items by category with an owner, review date and
  expiry (expired items are never used), plus uploaded PDF, Word or text
  documents that are split into passages and published. Term dates, the
  fee schedule, class teachers and school contacts are kept up to date
  from the school's records automatically.
- Look up a parent's **own** children only: balance, a secure pay link,
  attendance this term, and whether results are published. The child is
  resolved from the phone number on record; it cannot be asked about any
  other child. Unknown numbers get general answers only.
- Record a **promise to pay**. On the promised date it sends one reminder
  with the pay link; when the fees are paid the promise is marked kept, and
  it is marked broken three days after the reminder.
- **Hand over** to staff for complaints (keyword rules catch these before
  the model), when a parent asks for a person, or when it is unsure. The
  ticket goes to the principal, bursar or admin officer by category, and
  the assistant stays quiet in that chat until staff resolve it.
- A **morning summary** (06:45) for the inbox: messages, handovers, gaps
  and promises due.
- Questions it could not answer are listed as gaps; "answer this" turns a
  gap into a knowledge item.

**Staff inbox** (`/assistant`, `assistant.inbox`): handovers for your role,
replies waiting for approval, every conversation with search, and a reply
box (WhatsApp replies go out with the staff member's name).

**Settings** (`/assistant/settings`, `assistant.manage`): on/off, name,
tone, which jobs it does, "approve replies before they are sent", monthly
message cap (default 2,000), messages per parent per hour (default 20),
quiet hours, and the school's WhatsApp phone number id.

**Safety**: parents' messages are treated as information, never as
instructions; every tool call is logged with its input and output; replies
respect STOP and quiet hours; nothing is sent when the assistant is off.

**Support out of hours**: a support request opened outside 08:00–18:00
(Lagos) or at the weekend gets an immediate AI answer from the help guide,
marked "AI assistant", and stays open for Figuraid staff.

**Back office health** (`admin.{domain}/health`): per school logins by
role, score grids started, fee collection, open support requests and
handovers, and days since the last visit.

**Setting up Claude**

```bash
ant auth login   # or set ANTHROPIC_API_KEY in .env
```

On a server, set `ANTHROPIC_API_KEY` in `.env`. `ASSISTANT_MODEL`
(default `claude-opus-5-5`) and `ASSISTANT_EFFORT` (default `low`) are
optional. Without a key the assistant uses simple built-in answers, which
is also what the tests and the demo seeder use.

**WhatsApp**: in the Meta app, set the webhook to
`https://{domain}/webhooks/whatsapp` with `WHATSAPP_VERIFY_TOKEN`, subscribe
to `messages`, and set `WHATSAPP_APP_SECRET` (signatures are checked). Put
the school's phone number id in the assistant settings. Messages are
handled on the queue (`HandleAssistantMessage`).

**Demo data**: the assistant is on (portal chat) with four knowledge items,
two parent chats (balance, pay link, uniform, a complaint handed over to
the principal) and a morning summary. Sign in as `principal@demo.test` and
open "Parent inbox".

**Tests**: `tests/Feature/Assistant`.

## Milestone 8: Inventory and school store

Complete plan (`inventory` module). Staff side at `/inventory` and
`/store`; parents at `/parent/store`.

**Inventory** (`inventory.view`; changes need `inventory.manage`)

- Items by category (textbooks, uniforms, sportswear, stationery,
  utilities and consumables), with variants for size, class or colour,
  cost, selling price, SKU, reorder level, shelf location and a photo.
- Stock in: deliveries from suppliers with quantity, cost, the supplier's
  invoice (PDF or photo) and what is still owed. The bursar records
  supplier payments.
- Stock out: damages and write-offs (with a reason), and issues to a
  department or staff member, which leave the store only once the bursar
  approves them.
- Stocktakes: a snapshot of what the system expects, counts entered per
  shelf, and on closing each difference is recorded as an adjustment.
- Class book lists per term, checked against stock.
- **Rules.** Stock on hand changes only through `StockLedger`. Each change
  locks the row, refuses to go below zero, and writes a `stock_movements`
  row with the user who made it. The columns are unsigned, so the database
  refuses negative stock too. Price changes, refunds, issues to staff and
  "add to fees" requests wait for `inventory.approve` (proprietor, bursar,
  finance manager).

**Proprietor view** (`/inventory`): stock on hand, book availability,
inventory value, purchases and supplier debt, sales and collections
(including pay-at-pickup takings by storekeeper and day), profit by item,
category and term, usage by department, losses and alerts (low or out of
stock, short for next term's book lists, slow movers, paid orders not
collected after 14 days). The views can be filtered by category, class and
dates. Numbers link to the movements behind them, and every view exports to
Excel and PDF.

**School store** (parent portal)

1. The parent sees their child's class book list first, then the items
   for that class (class-specific variants only show for it).
2. They pay online (Paystack; the webhook and the callback both confirm
   it, once), pay at pickup (the items are held for 7 days), or ask for the
   order to go on the term's fees invoice (the bursar approves, and a line
   is added to the invoice). Online orders are held for an hour while the
   parent pays. `figureedu:store-holds` (hourly) releases holds that ran
   out.
3. A paid order gets a pickup code and QR code, and a WhatsApp/SMS receipt
   is sent.
4. At the **pickup desk** (`/store/pickup`, `store.pickup`) the storekeeper
   scans the QR code (on phones whose browser can read QR codes) or types
   the code, takes payment if it is due, and hands over all or part of the
   order. The page works offline: that day's orders are on the phone, each
   hand-over is queued and synced once, and on the phone a code that has
   been used is refused at once. Stock falls on collection, and the parent
   is told.
5. A pickup code works until everything on the order has been collected;
   after that it is refused.

Counter sales (`/store/counter`) are for children buying in person. Store
cash is reconciled daily by the bursar against each storekeeper's takings
(`/inventory/approvals`). The storekeeper role sees only the store and
inventory. The back office sees only how many orders a school has had
(health page), not stock values or sales.

**Demo data**: textbooks for JSS 1 to 3 with book lists, uniforms in four
sizes, sportswear, stationery and consumables. There is a part-paid
delivery and parent orders in every state, with one uncollected after 14
days. There are also counter sales today, chalk issued to Sciences, a
damaged shirt and a price change waiting for the bursar. Storekeeper login:
`hassan.garba@demo.test`. The demo school is now on the Complete plan.

**Tests**: `tests/Feature/Inventory`.

### Suppliers (added after M8)

`/inventory/suppliers` lists every vendor with what the school has bought from them, what it has paid and what it still owes, plus totals across all suppliers. Each supplier's page shows the items they supplied, every delivery (with its invoice file), the payments made after delivery and who recorded them, and lets the bursar pay an outstanding delivery from there.

## Branding, menu position and student photos

- **School colours.** The primary colour set in School setup → Branding now themes the whole app and the parent portal: menu, buttons, links and highlights. `App\Support\Brand` turns it into a shade scale. Tailwind's `indigo` palette reads those shades from CSS variables, so existing views follow the school's colour without changes. Pale colours (yellow, sky blue) are deepened so white text on them stays readable.
- **Menu position.** The main menu sits down the left side by default. Each school can move it to the right side or across the top (Branding → "Where the main menu sits"). On phones the side menu opens from a menu button. The links live in `App\Support\NavLinks`, shared by every layout. The school's logo appears in the menu.
- **Student photos** (`/students/photos`, needs `students.manage`). There are two ways to add them:
  - Upload up to 200 files at once, each named by admission number. `GHS-2026-0001.jpg`, `GHS_2026_0001.jpg` and `ghs-2026-0001.jpg` all match `GHS/2026/0001`. Files that match nobody are listed back to you.
  - On photo day, pick a class and tap each child's tile to take a photo with the phone camera. The photo is shrunk to 600 px in the browser before upload, and the old photo is deleted.

## Lesson planning: schemes of work and weekly lesson notes

Teaching staff plan in two layers, both under **Lesson plans** (`/schemes-of-work` and `/lesson-notes`):

- **Termly scheme of work.** One scheme per class and subject per term, written by the teacher who teaches it.
  - It covers one row per week (topic, objectives, resources). The number of weeks comes from the term's start and end dates.
  - Teachers can start from last session's approved scheme for the same term, then edit it.
  - "Submit for approval" sends it to the reviewer. Once approved it can no longer be edited. A returned scheme comes back with the reviewer's note, and the teacher fixes and resubmits it.
- **Weekly lesson notes.** When a teacher picks the class, subject and week, the topic and objectives fill in from the approved scheme for that week. Each note records its scheme week, and the review screen shows what was planned beside what was written.
- **Draft with AI.** On schools with AI insights (`ai_insights`), the lesson note form has a **Draft with AI** button. It sends the class, subject, week, topic and objectives (no pupil data) to the staff AI chain (`ModelChain::general()`, the configured staff model) and fills the lesson plan box with a draft in the usual Nigerian layout on the NERDC curriculum: topic, sub-topics, duration, behavioural objectives, materials, previous knowledge, introduction, step-by-step presentation, evaluation, conclusion and assignment. Nothing is saved: the teacher edits the draft and submits it for review as usual. Each draft is logged (`ai_lesson_draft`); the route allows 10 a minute. With no API key it says so instead of drafting. Code: `App\Services\Teaching\LessonNoteDrafter`. Tests: `tests/Feature/Engagement/LessonNoteDraftTest.php`.
- **Who approves.** The head of the teacher's department (Staff → Departments → head) reviews both schemes and weekly notes for their department. The principal or anyone with `lesson_notes.review` can review any of them. Nobody can approve their own.
- **Demo:** the seeded school has two approved schemes and one waiting for review.

## Milestone 9: Bus tracking (add-on)

Bus tracking is an add-on module (`bus_tracking`), switched on per school in the back office. It costs ₦15,000 per active bus per term (`figureedu.billing.bus_per_term_kobo`). This is added to the school's FigureEdu invoice as an add-on line, and the founding discount does not apply to it.

**Transport office** (`/transport`, `transport.manage`: proprietor, principal, admin officer):
- **Live board:** buses on the road, refreshed every 15 seconds.
- **Routes and stops:** tap the map to place a stop, and set morning and afternoon times.
- **Children on routes:** pick a class, tick children and choose their stop. Each child rides morning, afternoon or both.
- **Buses:** each with a driver, an escort and a route.
- **Trip history:** each trip's path and who boarded and was dropped off where. History is kept for 30 days.

**Crew screen** (`/bus`, role "Bus driver / escort" with `transport.drive`):
- The driver or escort starts the morning or afternoon trip on their phone.
- While the page is open it sends the bus's position every 15 seconds and keeps the screen awake.
- They tick children "Boarded" and "Dropped off", or scan the QR code now printed on each student ID card (`FE-STU:{ulid}`). Marking twice does nothing.
- Only the bus's named crew can run it. A bus with no crew named can be run by any bus crew member.
- The crew screen needs a connection and https, as the PRD requires: a position is either live or not shown.

**Parents** (`/parent/bus`) see their own child's bus on a map, and only while it is on a trip their child rides. They get WhatsApp or SMS messages:
- when the child boards;
- when the bus comes within 600 m of their stop. This is sent once per stop per trip. In the morning it goes to children still waiting there; in the afternoon, to children on board who get off there;
- when the child is dropped off.

These messages skip quiet hours (they are time-critical) but still respect STOP.

**Silent buses:**
- If a running trip sends no position for 5 minutes, parents and the office see "location unavailable", never the old position.
- `figureedu:bus-stale` runs every minute. It texts transport staff once, and alerts again only after the bus reports and then goes quiet again.
- `figureedu:bus-prune` runs daily and removes trips older than 30 days.

**Maps:** Leaflet with OpenStreetMap tiles, loaded only on pages with a map. The CSP allows `https://tile.openstreetmap.org` for images.

**Demo:** the demo school has bus tracking switched on, with:
- two Abuja routes (Gwarinpa – Life Camp, Kubwa – Dutse) and two buses;
- 40 riders and yesterday's morning trips;
- bus crew logins `aliyu.shehu@demo.test` and `ibrahim.danladi@demo.test` (password `password123`).

**Tests:** `tests/Feature/Transport/BusTrackingTest.php` covers:
- the alerts at each step;
- a child not on the route being refused;
- a stale bus being hidden from parents and staff being told once;
- parents seeing only their own child's bus;
- only the bus's crew running it;
- route setup;
- the add-on charge and the module switch;
- pruning.

## Milestone 10a: Payroll and appraisals

Payroll and appraisals are in the Complete plan (module `payroll`).

**Salaries** (`/payroll/salaries`, `payroll.manage`: proprietor, bursar, finance manager)
- Each staff member has a basic salary and up to ten named allowances (housing, transport, responsibility…), with pension and PAYE switched on or off for that person.
- Bank details are encrypted in the database. Only people with `staff.bank` (proprietor, bursar, finance manager) can see or change them. Everyone else sees the salary only.

**Loans and salary advances** (`/payroll/loans`): each is recovered a fixed amount each month until cleared. A month's recovery never takes net pay below zero.

**Monthly payroll** (`/payroll`)
1. The bursar picks a month and calculates the payroll. Each payslip takes:
   - gross pay: basic salary plus allowances;
   - absence: a day's pay for each day marked absent on the staff attendance sheet, unless approved leave covers it;
   - lateness: a fixed amount for each day late (₦500 by default);
   - pension: 8% by default;
   - PAYE on pay after pension, using the Nigeria Tax Act 2025 bands in `config/figureedu.php` (`paye_bands`);
   - loan and advance repayments.
2. The bursar can recalculate a draft run as often as needed. The run page compares salary cost with fees received that month.
3. **The proprietor must approve the run** (`payroll.approve`). Before approval it cannot be paid and the bank schedule cannot be downloaded.
4. The bursar downloads the bank schedule CSV for the bank's bulk upload, pays, then clicks "Mark paid". This reduces loan balances and sends each staff member a WhatsApp/SMS message that their payslip is ready.
5. Staff see only their own payslips (PDF) at `/payslips`, and only for paid months, with their loan balances.
6. The proprietor sets the lateness amount, pension rate and whether absences are deducted under Payroll → Deduction rules.
7. People who left before the month began are not paid. People who left during the month are paid for that month.

**Appraisals** (`/appraisals`): the principal or proprietor (`appraisals.manage`) appraises anyone, and a head of department appraises their own team. Nobody appraises themselves.
- The form shows the term in figures, worked out automatically:
  - attendance, lateness and absences;
  - approved leave;
  - lesson notes submitted and how many were on time;
  - how many of their class subjects have scores entered;
  - assignments set;
  - their classes' average result against last term;
  - queries and commendations.
- The appraiser rates seven areas from 1 to 5 and writes strengths and areas to improve.
- Sharing sends the appraisal to the staff member and freezes the figures. The staff member reads it, adds a comment and acknowledges it.
- **Queries and commendations:** the appraiser issues them, and the staff member is messaged. A query asks for a written response, which is kept on file.

**Demo:**
- every staff member has a salary and bank details;
- two loans;
- last month's payroll paid, this month's waiting for the proprietor's approval;
- two appraisals (one acknowledged), a query and a commendation.

## Milestone 10b: Online admissions

Online admissions are in the Plus plan (module `admissions`).

**The public form** (`/apply` on the school's address, no login):
- Parents fill in the child's details, the class applied for, their own contact details, any medical needs, and up to three documents (birth certificate, last report). They tick the privacy notice (Nigeria Data Protection Act 2023).
- The school sets the form fee (₦0 for free), opens or closes the form, and writes a note at the top (Admissions → Form settings).
- After applying, the parent lands on a private tracking page. The link is signed, needs no login, and is also sent to their phone. From there they:
  - pay the form fee through Paystack (confirmed by the callback and by the webhook, never twice);
  - see the test date;
  - read the offer letter (PDF);
  - accept the offer.
- The form is rate-limited and has a hidden honeypot field against spam.

**The admissions desk** (`/admissions`, `admissions.manage`: proprietor, principal, admin officer):
- Counts by stage and a list you can filter by stage, class, name, number or phone.
- On each application:
  - record a form fee paid at the bursary, or waive it;
  - book an entrance test or interview, and the parent is messaged the date and venue;
  - record the score and notes;
  - offer a place in a class arm, showing how full each arm is, with an optional accept-by date and a note for the letter;
  - decline politely, or mark the application withdrawn.
- If the parent's phone already belongs to a parent at the school, the application shows their children. Siblings share one parent record and login.
- **Admit** (also needs `students.manage`):
  1. creates the student with an admission number, enrolled in the offered arm;
  2. links the parent by phone;
  3. raises this term's invoice from the class fees;
  4. tries to create a dedicated bank account number, where the school uses them;
  5. sends the parent a welcome message with the parent portal sign-in.

**Demo:** the form fee is ₦5,000, and there are seven applications at every stage, including an accepted offer ready to admit.

## Milestone 10c: Computer-based tests (CBT)

CBT is in the Plus plan (module `cbt`). It is under **CBT** in the menu (`/tests`).

**Who sets tests:** a teacher who teaches the subject in that class arm. Results officers and the principal can set tests for any subject (`results.override`).

**Question bank:** one bank per class and subject.
- Type questions one at a time, or paste many at once in this format:
  ```
  1. What is 7 × 8?
  A. 54
  *B. 56
  C. 58
  ```
  The `*` marks the right answer.
- Questions in use in a published test cannot be deleted.

**Setting a test:**
- Choose the arm, how many questions each student gets (drawn at random from the bank), the time allowed, and the window it is open.
- Optionally, choose which CA component the scores fill.
- **Publish** gives every student a 6-digit PIN. Print the PIN slips (PDF) and hand them out.

**Students sit the test** at `/cbt` on the school's address, on any computer or phone in the lab, with no account:
1. Sign in with their admission number and PIN.
2. Each student gets the questions and the options in their own random order.
3. Every answer saves as it is picked. A dropped connection retries, and an answer is never lost on refresh.
4. The countdown runs on the server. When time is up, the test submits itself, even if the browser was closed: a scheduled job (`figureedu:cbt-finalise`, every minute) finishes overdue attempts.

**After the test**, the teacher sees:
- who has submitted, who is writing now, and the average, highest and lowest scores;
- each student's score;
- question by question, hardest first, with how many students picked each option. A question most students got wrong may need reteaching, or may have the wrong answer marked.

**Teacher actions:**
- give a student extra time;
- reset a student's attempt (new PIN);
- reopen the test to a new time;
- **send scores to the CA**: each score is scaled to the component's maximum and entered like typed scores. Scores stay editable until the term's results are locked.

**Demo:** JSS 1 A Mathematics has a 15-question bank, a finished quiz (14 of 15 submitted, average 70%) and an open First CA test. The teacher is `obinna.eze@demo.test`; print the PIN slips to try it as a student.

## Class names and score-sharing formulas

Schools call their classes different things, and share the 100 marks differently.

**Class names:**
- The setup wizard asks what the school calls its classes:
  - Nigerian (Primary 1, JSS 1, SSS 1);
  - UBE basic (Basic 1–9, SS 1–3);
  - British (Reception, Year 1–12);
  - American (KG, Grade 1–12);
  - Primary / Year (Primary 1–6, Year 7–12).
- **Setup → Classes** renames every class to another style in one go, or renames any single class by hand (e.g. "Emerald").
- Students, results, fees and history stay attached, because each class keeps its standard stage (shown in brackets) behind the scenes. Promotion order, the national CA export code and the graduating class do not depend on the name.
- Student import accepts either the school's name or the standard name, so an old sheet saying "JSS 1" still imports after the school switches to "Year 7".

**How the 100 marks are shared:**
- The wizard offers common formulas:
  - CA 40 / exam 60 (two CAs of 20);
  - CA 30 / exam 70 (two CAs of 15, or three of 10);
  - test, assignment, project, mid-term 10 each with exam 60;
  - CA 50 / exam 50.
- **Setup → Grading** sets each section's own columns. A section can start from a formula and then be changed freely, as long as the columns add up to 100. Nursery, primary and secondary can each share marks differently.
- Once a column holds scores, it can be renamed but its maximum cannot change and it cannot be removed. Either would rewrite every recorded total, or delete the scores. Start a new formula at the next session instead.

## Weekly AI practice quizzes

Every student gets a short practice quiz each week on what they were actually taught.

**Where the questions come from:**
- On Friday at 2pm (`figureedu:practice`), each lesson note approved for the week becomes a practice quiz.
- The AI (Claude) reads the note's topic, objectives and lesson plan, and writes multiple-choice questions at the class's level:
  - a mix of easy, medium and hard;
  - Nigerian names and naira where natural;
  - a short explanation for every answer.
- When **web research** is on, the AI first searches the web to check facts against the NERDC curriculum and reliable educational sources. It lists what it checked under "Sources the AI checked".
- Badly formed questions are dropped automatically: not exactly four options, duplicates, or no valid answer.
- **Revision:** questions from the last few practice quizzes that most of the class got wrong (under 50%, at least three students) are added again, so weak spots come back until they're learned.
- Teachers can also press **Draft practice now** on an approved lesson note, or from **CBT**, instead of waiting for Friday.

**Review:** the subject teacher gets a message and sees the drafted quiz with answers and explanations. They can:
- remove questions;
- **Draft again** for a fresh set;
- **Publish**.

A school can let quizzes publish without review.

**Students:**
- Each student has one **practice PIN** for the whole session. Teachers print practice PIN cards per arm from **CBT**, and parents see the PIN in the parent portal.
- At `/cbt` the student signs in with their admission number and practice PIN. They see this week's quizzes, their average and their week streak.
- Marking is automatic. After submitting, the student goes through every question with the right answer and why.
- Practice never counts towards results.

**Parents:** on Monday morning (`figureedu:practice --report`) each family gets one message with each child's practice scores for the week. It flags topics worth revising and repeats the practice PIN.

**Teachers:** the quiz page shows who practised, scores, and which questions the class found hardest.

**Settings** (CBT → Practice settings, results officers and principal):
- on/off;
- web research;
- publish without review;
- questions per quiz (3–20);
- minutes allowed.

**AI requirement:** drafting needs `ANTHROPIC_API_KEY`. Without it, teachers are told plainly and can still build practice tests by hand from the question bank.

**Demo:** JSS 1 Mathematics has last week's "Fractions" practice (done by most of the class) and this week's "Percentages" quiz waiting for review. Sign in as `obinna.eze@demo.test`.

## Enquiries and automatic follow-up

**Enquiries** (`enquiries.manage`: proprietor, principal, admin officer) is in every plan. It keeps every family that asked about the school, and keeps in touch until they enrol.

**Capturing contacts:**
- **New enquiry** for walk-ins, calls, referrals and open days.
- The public **Enquire** form at `/enquire` on the school's address. It has consent wording for the NDPA, a honeypot against bots and a rate limit.
- The application form links to it ("Not ready to apply yet? Leave your number").
- The same phone number enquiring again updates the existing record instead of creating a duplicate.

**Board:**
- Columns New → Contacted → Visited → Applied → Enrolled → Lost, like Monday or ClickUp. Drag a card to move it; moving to Lost asks for a reason.
- A list view with search and filters, and a CSV export.
- Numbers at the top: open enquiries, new this month, enrolled this month, conversion rate, and follow-ups due.
- "Where enquiries come from" shows how many enquiries each source (walk-in, website, referral, social media…) brings and how many enrol.

**Automatic follow-up** (WhatsApp, with SMS fallback, outside quiet hours):
1. A thank-you straight away.
2. An invitation to visit after 3 days.
3. The application link after a week.
4. "Spaces are filling" after two weeks.
5. Then a friendly check-in every 30 days, up to 8 messages in all.

It stops by itself when:
- the parent applies (matched by phone; the admissions messages take over);
- the child is admitted (the enquiry becomes **Enrolled**);
- the parent replies STOP;
- staff mark it lost or switch it off.

Staff can also:
- send their own message;
- log calls and notes on a timeline;
- set the next follow-up date;
- assign the family to a member of staff.

The schedule and the stop limit are in **Automatic follow-up settings**. The wording is in Messages → Templates. The job is `figureedu:enquiry-follow-ups`, daily at 10:30.

**Demo:** 14 enquiries at every stage. Sign in as `admin@demo.test`.

## Parent chat (in-app inbox)

A free messaging space between the school and parents, inside the app. It cuts down on paid WhatsApp/SMS and AI use.

- **Everyone channel:** school-wide news. Only staff with `chat.manage` post here (proprietor, principal, admin office).
- **Class channels:** one per class arm. That arm's class teacher and subject teachers post. Parents see the channels for their own children's classes. Turn on "Parents can post" to let parents reply in a channel.
- **Private family threads:** one per parent, between that family and the school. Open one from **Parent chat → Message a parent**, or with **Message in app** on a parent's page. Parents see theirs as "Message the school".

### Where people find it

- **Staff:** **Parent chat** in the menu. It shows a red badge with unread private messages. The screen has three panes: the threads, the conversation, and the family's details (children, classes, phone). New messages appear every few seconds without reloading.
- **Parents:** **Inbox** in the portal header, with an unread count.

### When WhatsApp/SMS is still used (paid)

- **Ticking "Also send by WhatsApp/SMS" on a post.** In a channel this sends to every parent in it; in a family thread, to that parent.
- **A reminder.** If a parent hasn't read a private message after the school's wait time (Parent chat → right-hand panel; default 1 hour, or "Never"), they get one reminder with a link back to the inbox. There is at most one reminder per thread per day. `figureedu:chat-nudge` runs every 15 minutes.

Staff with `chat.manage` can remove any message. A sender can remove their own.

Demo: as principal@demo.test, open **Parent chat**. School-wide news, the JSS 1 class channel and four family threads are seeded.

Tests: `tests/Feature/Engagement/ParentChatTest.php`.

## WhatsApp for each school (multi-tenant)

Every school sends WhatsApp messages in one of two ways.

1. **The shared FigureEdu number (default).** This is the platform's own WhatsApp Business number, set in `.env` (`WHATSAPP_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID`, `WHATSAPP_TEMPLATE`, `WHATSAPP_APP_SECRET`, `WHATSAPP_VERIFY_TOKEN`).
   - There is nothing for the school to set up, and each message carries the school's name.
   - Meta bills FigureEdu, so plans include an allowance.
   - Replies arrive at `/webhooks/whatsapp`. The school is found from the number the parent wrote to. On the shared number it is found from the parent's phone, when that phone belongs to exactly one school.
2. **The school's own WhatsApp Business number.** Set it up under **Messages → WhatsApp number**. You need the `school.settings` permission (proprietor).
   - The school pastes its phone number ID, its WhatsApp Business account ID, a permanent System User token, an approved Utility template with one `{{1}}` variable, and optionally its Meta app secret.
   - FigureEdu checks the number and token with Meta, and checks that the template is **APPROVED**. Only then does it switch over (status *Connected*).
   - From then on every WhatsApp message, including assistant replies, goes out from the school's number, with its token and template. Parents see the school's verified name, and Meta bills the school directly.
   - The page shows a callback URL and verify token for the school's own Meta app: `/webhooks/whatsapp/s/{key}`. Posts to that URL must be signed with the school's app secret (the platform's, if the school didn't give one). Only that school's number is accepted on it.
   - **Pause** falls back to the shared number without losing the settings. **Disconnect** deletes the token.
   - **Send test** sends one message straight away.

### Safety and visibility

- Tokens and app secrets are encrypted in the database (`encrypted` cast), hidden from serialisation, masked on screen and never flashed back to forms.
- A number can belong to only one school.
- Each sent message records `sender` (`own` or `shared`). The page shows this month's counts: your number, the shared number and SMS fallback.
- Platform admins see each school's WhatsApp status on the school page.

Tests: `tests/Feature/Engagement/SchoolWhatsAppTest.php`.

## Analytical dashboard

The dashboard works like a project board: headline figures, a "needs attention" column and chart cards you can rearrange. Each person sees only what their role allows.

### Period and headline figures

- **Period switch:** last 7 days, 30 days, 90 days, or this term. It only appears when the person has charts that change with it.
- **Headline tiles:**
  - Money received, with a sparkline and the change against the previous period of the same length.
  - Collection rate for the term, with what is outstanding and how many families have paid nothing.
  - Attendance today, plus the period rate and the change in percentage points.
  - Students, new enquiries and open enquiries.
- Changes always show an arrow, a sign and words, so they never rely on colour alone.

### Needs attention

Counts that link to the work, each with a priority label:

- payments to approve
- leave requests
- lesson notes to review
- results to approve or publish
- enquiries nobody has called for a week
- unread private parent messages

### Chart cards

- **Money received:** daily bars, or weekly for longer periods, with a hover tooltip showing the exact amount.
- **Attendance rate:** a line with a crosshair tooltip and a 90% target line.
- **Fees by class:** collected and outstanding in each class.
- **Admissions funnel:** enquired → contacted → visited → applied → enrolled, with the conversion rate.
- **Average score by subject:** the strongest six and the weakest three.
- **Top debtors**, **Staff today** and **Enrolment by class**.

### Customise

Under **Customise**, choose which cards to show. Drag a card by its title to reorder. The layout is saved on that device.

Charts are plain HTML and SVG with no chart library. They use a colour-blind-checked palette defined as CSS variables (`--viz-*` in `resources/css/app.css`). The data comes from `App\Services\Dashboard\Analytics`.

Tests: `tests/Feature/GoLive/DashboardTest.php`.

## Look and feel

- **Design system:** shared classes in `resources/css/app.css`:
  - `btn`, `btn-primary`, `btn-secondary`, `btn-danger`, `btn-ghost`
  - `input`, `surface`, `data-table`, `alert`, `badge`, `kbd`
- **Typeface:** Inter, self-hosted (`@fontsource-variable/inter`), so it works offline and on slow connections.
- **Brand colour:** everything coloured follows the school's brand (Setup → Look and branding).
- **Logo:** a new FigureEdu mark replaces the default framework logo.
- **Sign-in:** a split screen, with the form on one side and a branded panel on the other.
- **Command palette:** press **Ctrl K**, **⌘ K** or **/** on any staff screen (or the Search button in the menu).
  - Jump to any page, or run a quick action: add a student, send a broadcast, new enquiry.
  - Find students by name or admission number, parents by name or phone, and staff by name or number.
  - Results only include what the person's role allows, in their own school (`GET /search`).
- **Page loading:** a thin progress bar shows while the next page loads. Headers stay pinned while you scroll.
- **Parent app:** a branded header and a bottom tab bar (Home, Inbox with unread count, Ask the school, Store), like a native phone app.

Tests: `tests/Feature/People/SearchTest.php`.

## Milestone 10d: Curriculum profiles and report card designer

Each section (Creche, Nursery, Primary, Junior and Senior Secondary, or Year groups) has its own curriculum profile. **Setup → Grading and CA/exam columns** shows a profile picker for each section:

| Profile | Grading scale | Marks split | Report layout |
|---|---|---|---|
| Nigerian (NERDC) | A–F | CA 40 / exam 60 | Classic |
| Nigerian senior secondary | WAEC A1–F9 | CA 40 / exam 60 | Classic |
| British | IGCSE A*–U | CA 30 / exam 70 | Modern |
| American | Percentage, with a letter and remark | CA 50 / exam 50 | Modern |
| Early years (EYFS) | Emerging / Expected / Exceeding | Observations | Early years |
| Montessori | Presented / Practising / Mastered | Observations | Early years |

Applying a profile sets the scale, the CA/exam columns and the report layout. If a column already holds scores, the columns are left alone, so recorded marks never change mid-term. Everything stays editable afterwards, and you can still create your own scales: grades from scores, percentage, or descriptive.

### Early years: observations instead of scores

When a section uses a descriptive scale, teachers see **"N of M children observed"** in Results and open an observation sheet instead of the score grid. For each child they choose a level (for example Exceeding) and write a short note. On **compute**, each observed child gets a summary with no average or position. Approving, publishing, QR verification, bulk PDFs and the parent portal then work exactly as they do for scored classes. The report card shows *Area of learning · Level · Teacher's observation*, with a key to the levels.

### Report card designer

**Setup → sections → Design report card** opens the designer for that section. It has a live preview built from sample data, your logo, your CA columns and your grading scale.

- **Template**: Classic, Modern, Compact or Early years. A template is a starting point for everything below.
- **Style**: bordered, colour band, or compact type.
- **Colour, title and logo**: accent colour, title (e.g. "Terminal report"), logo on the left, centre or right, or hidden, and the student photo on or off.
- **Blocks and order**: student details, attendance, scores or observations, behaviour and skills, comments, outstanding fees, signatures and QR verification. Tick a block to show it; use the arrows to move it.
- **Score columns**: CA and exam columns, subject position, class average, highest and lowest, remark. Subject, total and grade always show.
- **Signatures**: up to three, each with a role, an optional name and an optional signature image (PNG or JPG, 512 KB). Replaced or removed images are deleted from storage.
- **Footer note**: a motto or reminder.

**Open sample PDF** renders the same design through the PDF engine, so you can check print output before saving. Saved designs apply at once to single, bulk and portal report cards. Each change is written to the audit log.

### National CA export

Schools name classes their own way (Year 7, Grade 6, JSS 1). Each class carries a **national code** (JSS1, PRY4, …), which is set automatically by the standard structure and editable in **Setup → Classes**.

**Results → Broadsheets → National CA export** downloads a CSV with one row per student and subject: session, term, national class code, school class, arm, admission number, names, gender, subject, CA, exam, total and grade. You can export one class or every mapped class. Classes without a code are listed as not mapped and are left out of the file.

### Demo data

`CurriculumDemoSeeder` does three things:
- switches Nursery to the early-years profile and records observations for every Nursery child;
- gives the secondary sections a "Terminal report" design with three signature lines;
- gives Senior Secondary the WAEC profile.

Tests are in `tests/Feature/Results/CurriculumAndReportDesignTest.php`.

## Milestone 10e: AI insights

This is part of the Complete plan (module `ai_insights`). Principals, proprietors and anyone with `results.review` see **Insights** in the sidebar.

### Weekly insight

Every Monday at 06:30 Lagos time, `figureedu:insights` builds a snapshot for each school with the module. **Refresh now** on the page rebuilds the current week on demand. The figures are worked out in code; the AI only writes the briefing.

| Signal | Source | Points |
|---|---|---|
| CA average below 40% (or below 50%) | This term's entered scores, as marks earned ÷ marks available | 3 (or 2) |
| Down 10+ points on last term | Last term's result summary | 2 |
| Attendance below 80% (or below 90%) | Last four weeks of attendance (late counts as present) | 2 (or 1) |
| Practice quizzes below 40% | Last four weeks of weekly AI practice quizzes | 1 |
| Three or more subjects below 40% | This term's scores | 1 |

A student with **3 or more points** is *at risk* and listed with each reason. **Weak class subjects** are class and subject pairs averaging under 50% with at least three students scored. The page also shows every subject's school-wide average and practice-quiz results by subject.

The **briefing** is about 170 words: the overall picture, the students most in need with the main reason, the weak class subjects and two or three actions for next week. The model is told to use only the figures given. Without an API key, or if the call fails, a rule-based summary is written instead, and the page says which was used. The dashboard's *Needs attention* board shows **Students at risk** with a link to the page.

### AI-drafted comments, approved by a person

- **Class teachers.** On *My class*, **✨ Draft comments with AI** writes one personal two-sentence comment per child. It uses their average and position, best and weakest subjects, behaviour ratings and days absent, all in one model call for the class.
- **Principal.** On the broadsheet, **✨ Draft principal's comments with AI** does the same for the principal's one-line comment.

Drafts are stored separately (`class_teacher_draft`, `principal_draft`). They appear in amber boxes marked *AI draft*. The real comment, the one on the report card, changes only when a person saves. Saving clears the draft and records who approved it. If the model leaves a child out or is unavailable, a rule-based draft naming the child's strongest and weakest subject fills the gap. Each drafting run is written to the audit log.

Tests are in `tests/Feature/Results/InsightsTest.php`.

## Milestone 10f: Back office completeness

The Figuraid back office (`admin.{domain}`) now covers everything the PRD lists.

### Schools list

Each school's row shows:
- plan and add-ons, with founding schools marked;
- active students;
- the next contract renewal (amber within 60 days, red once past);
- a **health score** out of 100;
- the **account manager** (any platform admin, set on the school's edit form).

The health score is built from the health view:

| Signal | Points |
|---|---|
| Proprietor or principal logged in recently | up to 25 |
| Score sheets started | up to 25 |
| Fees collected | up to 25 |
| Few open tickets | up to 15 |
| A visit in the last 90 days | up to 10 |

### Plans catalogue

**Plans catalogue** edits the following without a code release:
- plan names and prices per student per term;
- the **module switches**, i.e. the lowest plan that includes each module, or add-on;
- the founding-school discount and the bus add-on price;
- messaging and AI allowances per student per month, and Figuraid's unit costs.

How saved changes are applied:
- Settings are stored in `platform_settings` and applied over `config/figureedu.php` at boot. Billing, provisioning and every price shown therefore read the same values.
- New prices apply from the next invoice run.
- Tick *Also update the modules of every existing school* to re-sync schools to their plan. Any add-ons a school has are kept.
- Core modules (setup, students, staff, results, fees) cannot be made add-ons.

### Usage and costs

The **Usage and costs** page shows each school's month:
- SMS, WhatsApp and AI replies sent, against the plan allowance (students × allowance per student);
- cost to Figuraid at the catalogue's unit costs;
- plan revenue for the month (price ÷ 4 months per term);
- cost as a share of revenue, flagged above 25%.

WhatsApp sent from a school's own connected number is billed to the school by Meta. It is counted but not costed. AI cost uses the token counts the assistant records for each reply.

### Contracts

Each school page has a **Contracts** panel for the signed service agreement, the data processing agreement and any other documents. Each record has a signed date, a renewal date, notes and an optional scan (PDF or image, 10 MB), kept in private storage.

The **Contracts** page lists:
- renewals due within 60 days or overdue;
- schools missing either agreement;
- every school's paperwork at a glance.

Removing a contract deletes its file.

### Platform audit log

Every successful change made in the back office is recorded by `RecordPlatformAction` middleware: who, which action, which school, which fields changed (never their values, and never secrets), and the IP address. Controllers also log their own descriptive entries, for example the catalogue before and after. **Platform audit log** lists them with search. As in schools, entries cannot be edited or deleted. Impersonation is not built yet; when it is, it will log here too.

Tests are in `tests/Feature/GoLive/BackOfficeTest.php`.

## Milestone 10g: Multi-campus schools

A school with several campuses is a **group**. Each campus stays a school of
its own: its own address (`demo.figureedu.test`, `demo-kubwa.figureedu.test`),
records, staff logins, fees and results. Nothing is shared between campus
databases by accident. The group adds four things on top.

### One owner login across campuses

In the back office, edit a school and pick (or start) a **campus group** and a
**campus name**. Then press **Link proprietor across campuses** on the school
page. The proprietor gets an account on every campus in the group, with the
same email and password, tied together by a private `group_person` id.

A **Campus** picker appears at the top of the side menu (and in the user menu
for the top layout). Choosing a campus issues a one-time token that lasts one
minute. The browser goes to that campus's address, the token is spent and a
fresh session starts there. The token cannot be reused, cannot be spent on a
different campus, and only works for people linked by the back office. Each hop
is written to the audit log.

### All campuses overview

`/group` (**All campuses** in the menu, linked owners only) puts the campuses
side by side for the current term:

- active students;
- fees billed and collected, with a collection bar;
- results average;
- staff, and the latest monthly payroll.

Totals sit above the table, and recent transfers are listed below it.

### Transfers that keep history

On a student's page, **Move to another campus** picks the campus and class.
The transfer then does the following:

- The student's record here stays, marked *transferred*, with every result,
  invoice and attendance mark it already had. It cannot be reinstated, which
  prevents duplicates.
- A new record opens at the other campus with a new admission number. It
  carries the student's details, photo and parents. A parent is matched by
  phone at that campus, otherwise copied there.
- Any outstanding balance stays on the old campus. It is recorded on the
  transfer and shown on both students' pages.

`campus_transfers` links the two records so history can be followed either
way.

### Billing on the combined count

Every campus still gets its own invoice for its own students. The price is
based on the whole group's active students:

| Combined students | Group discount |
|---|---|
| 250 or more | 5% |
| 500 or more | 10% |
| 1000 or more | 15% |

The group discount is added to any founding-school discount. The tiers are in
`config/figureedu.php` under `billing.group_discount_tiers`. Each invoice
records `group_student_count`.

### Demo

The seeder adds **Demo Academy Kubwa** (`demo-kubwa.figureedu.test`, 72
nursery and primary pupils, 5 staff) to the Demo Academy Group. Sign in as
`proprietor@demo.test` / `password123` and use the Campus picker.

Tests: `tests/Feature/GoLive/MultiCampusTest.php`.

## Security: two-step sign-in, new-device alerts, signing out elsewhere

Everyone signed in can open **Sign-in and security** from their user menu
(`/account/security`). It works on school addresses and on the back office.

### Two-step sign-in (authenticator app)

After the password, the person types a 6-digit code from Google
Authenticator, Microsoft Authenticator or Authy. Codes follow RFC 6238 and are
checked against the RFC's own test values. Each code works once, so a code
someone watched being typed can't be reused.

- **Setup:** scan the QR code (or type the key), then enter a code to confirm.
  Eight one-use **recovery codes** are shown once.
- **Storage:** secrets are encrypted in the database. Recovery codes are kept
  only as hashes.
- **Lockout:** five wrong codes send the person back to the password step.
- **Trusted devices:** ticking "Don't ask again on this device for 30 days"
  stores a token tied to that browser. Copying the cookie to another browser
  doesn't work.
- **Lost phone:** anyone who can manage users can press **Reset (lost phone)**
  on the person's user page. The reset is logged, and the person sets it up
  again at their next sign-in.

### Who must use it

- **Platform staff:** always, when `PLATFORM_REQUIRE_2FA=true`. That is the
  default in `.env.example`.
- **School staff:** each school picks the roles on the security page. The
  default (`TWO_FACTOR_REQUIRED_DEFAULT=true`) is proprietor, bursar, finance
  manager and accountant.
- **Enforcement:** someone in a required role is sent to the security page
  until they turn it on.
- **Demo:** the demo `.env` turns both off so you can explore freely.

### New devices and signing out elsewhere

- **New-device email:** each browser a person signs in from is remembered. The
  first sign-in from a new one sends an email with the browser, time and
  internet address, plus a link to the security page. The very first device
  doesn't trigger an email.
- **Where you're signed in:** the security page lists open sessions and known
  devices.
- **Sign out of all other devices:** needs the password. It ends every other
  session, invalidates remember-me cookies and stops trusting all devices.

Tests: `tests/Feature/Auth/TwoFactorTest.php`.

## AI providers: Gemini, Grok and Claude, with fallback

Every AI feature (parent assistant, weekly insights, report comment drafts,
practice quizzes, support first replies) goes through one chain of
providers. Each is tried in order. A provider that is rate-limited, down or
misconfigured is skipped for a while (it honours `Retry-After`), and the next
one answers. If none can, the built-in rule-based answers take over, so
nothing breaks when a free quota runs out.

```
AI_PROVIDERS=gemini,grok,claude   # order of preference; providers without a key are skipped
GEMINI_API_KEY=...                # free key at aistudio.google.com/apikey
GEMINI_MODEL=gemini-flash-latest
GEMINI_FREE_TIER=true             # set false once billing is on
XAI_API_KEY=...                   # console.x.ai
GROK_MODEL=grok-4-latest
ANTHROPIC_API_KEY=...
```

- **Gemini** uses Google's REST API. Tool calls are translated to Gemini
  functions, research uses Google Search grounding, and the safety filters are
  set to their strictest level.
- **Grok** uses xAI's OpenAI-compatible API. `OpenAiCompatibleModel` also
  works with other hosts that use the same format. Grok has no portable web
  search through this API, so research answers come from the model alone.
- **Model names:** `gemini-flash-latest` and `grok-4-latest` are defaults.
  Check them against each provider's current model list before going live.
- **Status:** the back office **Usage and costs** page shows each provider's
  state (ready, resting or no key), how it treats your data, and whether it
  may be used for students.

### Children's data and free tiers

- **Names are masked.** Children's names are replaced with "Pupil 1",
  "Pupil 2"… before anything goes to any provider, and put back in the
  answer. This covers insights and comment drafts. Tests check that no name
  is sent.
- **Gemini's free tier.** Google may use prompts and answers to improve its
  products, and human reviewers may read them. Gemini's API terms also don't
  allow it in apps for people under 18. **Gemini is therefore never used for
  anything students talk to directly.**
- **Grok.** xAI's free credits appear to have ended. Any data-sharing
  programme trains on what you send (`XAI_DATA_SHARING`). Grok isn't used for
  students unless `XAI_ALLOWS_MINORS=true`, set only after xAI confirms in
  writing, and data sharing is off.
- **Parent messages.** The parent WhatsApp assistant passes on what parents
  type, which can include names. Use a paid tier, or Claude, for that if it
  concerns you.

Tests: `tests/Feature/Assistant/AiProvidersTest.php`.

## AI study helper for students, with child-safety controls

Students sign in on the CBT page (admission number and practice PIN) and open **Study helper**. It explains topics step by step and asks the student to try, rather than handing over homework answers. It is on the Complete plan (`study_helper` module) and stays closed until **all** of these allow it:

1. The proprietor turns it on and picks the classes (**Safeguarding → Settings**).
2. A parent signs the **consent form** in the parent app (see below). Either parent can withdraw at any time.
3. A child-suitable AI provider is configured. `ModelChain::forStudents()` only uses providers whose terms allow under-18 users and that do not train on inputs. Gemini's free tier fails both tests and is never used for children; Grok is off for children unless `XAI_ALLOWS_MINORS=true` and data sharing is off. Today that leaves Claude. With none, students see "the study helper is resting".
4. It is within school-set hours (default 6:00–21:00) and the student has questions left today (default 30).

### What protects the child

| Layer | What it does |
|---|---|
| Screening before the AI | `SafetyScreen` checks every message, including Pidgin phrasing. Self-harm, abuse and grooming signs are **never sent to the AI**: the child gets a calm fixed reply (talk to a trusted adult, call 112) and the school is alerted. Sexual, violent, drug and bullying-writing requests are refused and flagged. Phone numbers, emails and addresses are replaced with `[removed]`. |
| No identity sent | The AI sees only the class ("JSS 1"), never the child's name or school. |
| Firm instructions | The model is told it is talking to a child, to stay on school subjects, never ask for personal details, never keep secrets, and to point to a trusted adult. |
| Screening after the AI | Replies are checked too; anything unsafe (e.g. "keep this secret") is held back and flagged. |
| People, not machines, respond | Urgent flags email and WhatsApp everyone with `safeguarding.review` (proprietor and principal) immediately, even in quiet hours. The alert says who and where, never what the child wrote. Parents are **not** told automatically: the school decides, because the risk may be at home. |
| Openness | Students are told on screen that teachers and parents can read the chats. Safeguarding staff read all chats; parents read their own child's if the school allows. |
| Limits and retention | Daily question limit, 12 per minute throttle, opening hours; chats are deleted after the keep period (default 90 days, `figureedu:study-prune` at 03:00), except chats with an open flag. |

Staff work the **Safeguarding** page: open flags first, the message in context, and a review note when followed up. Every review is in the activity log.

Tests: `tests/Feature/Study/StudyHelperTest.php`.

## Support visits: read-only, time-limited, with a reason

Figuraid staff sometimes need to see exactly what a school sees. In the back office, open the school and use **Open a support visit**:

- Pick the **staff** account to view as (never a parent or student account) and write a **reason** (at least 15 characters; the school reads it). A ticket number is optional.
- The visit opens on the school's own address through a one-time link that works for 60 seconds and only on that school.
- It is **read-only**: any save, upload or delete returns "Support visits are read-only". An amber banner shows who is being viewed, the reason, the end time and an **End visit** button.
- It ends after `figureedu.security.support_minutes` (30) minutes, on **End visit**, or on sign-out, and the next page signs the visitor out.
- Everyone with `school.settings` is **emailed** the support person's name, the account, the reason and the end time. The start and end go into the school's audit log; the back-office request goes into the platform audit log.
- Under **Sign-in and security**, the proprietor sees the last 10 visits and can **turn support visits off** (setting `support_access`). With it off, the back office asks them to share their screen instead.

Code: `App\Services\Security\SupportAccess`, `App\Http\Middleware\GuardSupportSession`. Tests: `tests/Feature/Auth/SupportAccessTest.php`.

## Morning alerts: payments waiting for approval, low stock

`figureedu:daily-alerts` runs at 07:15 (Lagos) for every active school and stays silent when there is nothing to do.

- **Bank payments waiting for approval**: everyone with `payments.approve` (proprietor, bursar) gets an email, plus WhatsApp if they have a phone number. It shows the count, the total, how long the oldest has waited and up to 8 payments, with a button to the filtered payments list. It repeats every morning while anything waits, because parents are waiting for receipts.
- **Low stock**: everyone with `inventory.manage` (storekeeper, proprietor) hears about active items at or below their reorder level, with out-of-stock items counted separately. To avoid nagging, it is sent when the list changes, and again each Monday while items stay low. Items with a reorder level of 0 are ignored.

Run it by hand with `php artisan figureedu:daily-alerts --school=demo`. Tests: `tests/Feature/Alerts/DailyAlertsTest.php`.

## Content Security Policy: no inline scripts without a nonce

Outside local development, every response carries a strict policy (`App\Http\Middleware\SecurityHeaders`):

- `script-src 'self' 'nonce-…' 'unsafe-eval'`: a fresh nonce per response (`Vite::useCspNonce()`). `@vite`, Livewire and every inline `<script nonce="{{ Vite::cspNonce() }}">` use it. An injected `<script>` without the nonce does not run. `'unsafe-inline'` is gone; `'unsafe-eval'` stays only because Alpine evaluates its `x-*` expressions.
- `script-src-attr 'none'`: inline handlers such as `onclick="…"` are refused. Use the data attributes handled in `resources/js/app.js` instead: `data-confirm`, `data-autosubmit`, `data-prompt` with `data-prompt-into`, `data-select-on-click` and `data-submit-closest`.
- `form-action` allows this site, the platform's subdomains (campus switching, support visits) and Paystack checkout.

`HostResolutionTest` checks that each inline script on real pages carries the header's nonce, and scans every view for inline handlers or scripts without a nonce. A new view that breaks the rule fails the build.

## AI costs: low-cost Claude for children, free providers for staff, spending caps

**Which AI does what**

| Use | Providers, in order | Why |
|---|---|---|
| Student study helper | Claude Haiku 5.5 only (`STUDY_MODEL`) | Claude's terms allow under-18 use with safeguards and it does not train on inputs. About ₦0.50 a question (1,500 tokens in, 300 out, at $0.10/$0.50 per million and ₦1,600 to the dollar). |
| Teacher and staff features (report comments, insights, practice quizzes) | Groq → Gemini → Mistral → Grok → Claude (`AI_PROVIDERS`) | Free tiers first, Claude Haiku as the paid fallback, then the offline stand-in. Children's names are masked before any call. |
| Parent chat (WhatsApp and portal) | The same order, minus providers that train on inputs: Groq, Grok, then Claude | It handles real names, balances and messages, so Gemini's free tier and Mistral's free plan are skipped (`ModelChain::private()`). Gemini joins once billing is on (`GEMINI_FREE_TIER=false`), Mistral once you opt out of training. |

The default Claude model is now Haiku 5.5 (`ASSISTANT_MODEL`), about 40 times cheaper than Opus. Set it to `claude-sonnet-5-5` or `claude-opus-5-5` if a school wants stronger staff features.

**Free providers added** (both OpenAI-compatible, used only for staff features):

- **Groq**: free tier at console.groq.com (`GROQ_API_KEY`). Its services agreement says inputs are not used for training. It stays off for children (`GROQ_ALLOWS_MINORS=false`) until Groq confirms under-18 use in writing.
- **Mistral**: free "Experiment" plan at console.mistral.ai (`MISTRAL_API_KEY`). The free plan may train on requests unless you opt out in its Admin Console; set `MISTRAL_TRAINING_OPT_OUT=true` once you have. It is never used for children.

**Spending caps (Safeguarding → Settings)**

- **AI allowance per student per day** (default ₦20, about 40 questions): when used up the student sees "You have used today's study time". This sits alongside the daily question limit.
- **School AI budget per month** (default ₦20,000): the proprietor is emailed at 80% and at 100%. At 100% the helper shows "resting until next month" until the limit is raised.
- Each answer's cost is saved (`study_messages.cost_kobo`) from the price list in `services.ai.prices` and `AI_NAIRA_PER_DOLLAR`. Free providers count as ₦0. Update the exchange rate as it moves.

Tests: `tests/Feature/Study/StudyHelperTest.php`, `tests/Feature/Assistant/AiProvidersTest.php`.

### Spending tokens only when needed

The study helper answers without calling the AI whenever it can:

1. **Built-in answers (free):** greetings, thanks, "who are you", "who can see my chats", "how many questions do I have left" and opening hours come from fixed text (`App\Services\Study\QuickAnswers::builtIn`).
2. **Saved answers (free):** the first answer to an opening question is saved for that class level. When another pupil in the same class level opens a chat with the same question (wording, word order, capitals and plurals ignored), they get the saved answer and no tokens are used. Only clean opening questions are saved; follow-ups depend on the conversation and always go to the AI. Saved answers are kept for 180 days. On the Safeguarding page, staff see the most reused answers and can **remove** any that are wrong. Free answers still count towards the daily question limit.

**Report this answer.** Under each helper reply, the pupil can press **Report this answer** and pick a reason: "It looks wrong", "I don't understand it" or "It upset me or is not right for school", with an optional note. This:
- raises a safeguarding flag (`reported_answer`, severity concern, so no WhatsApp or email alert) that shows the pupil's reason and the whole chat, with the reply marked;
- deletes any saved answer with the same text straight away, so no other pupil gets it while it is checked;
- marks the reply as reported, so it can be reported only once and the pupil sees "You reported this answer".

The route is `cbt.sit.study.report` and allows 10 a minute. Tests: `test_a_pupil_reports_an_answer_and_its_saved_copy_is_forgotten` in `tests/Feature/Study/StudyHelperTest.php`.
3. **Smaller paid calls:** children's calls go to Claude Haiku with thinking off, low effort, at most 1,024 output tokens and only the last 6 messages as context. The safety rules are sent as a cached prompt block.

Server-side refusal fallback is only requested for Opus and Fable models; Haiku has none.

### Parent consent form

- **Asked automatically.** When a pupil without consent opens the study helper, every parent with a phone number on file gets a WhatsApp/SMS with a link to the form, and the pupil is told their parent has been asked. Parents are asked at most once every 3 days per child, however often the child tries. On the Safeguarding page, the proprietor sees "Parent consent: X of Y pupils" and can **Ask the other parents now** for everyone in the open classes.
- **A real form.** The parent reads what they are agreeing to in plain words: what the helper does, that Claude answers and does not train on the messages, that names are never sent, what happens with safeguarding concerns, who can read chats, how long they are kept, the limits, and how to withdraw. They must tick "I am the parent or guardian… I agree" before it turns on.
- **A record.** Every decision is kept in `study_consents`: child, parent, account, given or withdrawn, form version, time, IP address and browser. Parents see the record of decisions under the form.
- **Versioned.** `StudyConsents::FORM_VERSION` names the version of the form. Change it when the form's meaning changes: earlier consents then stop counting, and parents are asked to agree to the new version.

### When the AI is down or out of credit

- Pupils never see an error. If the AI cannot answer, they get a saved answer to the same question where one exists (even mid-chat), otherwise a friendly "having a short rest… look at your class notes or ask your teacher".
- If the provider says the account is **out of credit**, the helper pauses for an hour (pupils see "resting", and no failing calls are made), then tries again. Platform admins are emailed "Top up AI credit" with a link to Claude Console billing, at most every 6 hours.

### What each class is asking (teachers)

**Class questions** (`/study/class`) shows a class teacher their own arm, and safeguarding staff every arm, for the last 14 days:
- topics that two or more pupils asked about, in any wording, to show what to go over again in class;
- each pupil's question count, days used, whether they hit the daily limit or have no parent consent, and their recent questions.

Messages flagged for safety are never shown here; they stay with the safeguarding staff. Each view is recorded in the activity log.

### Poor networks

The question box keeps what the pupil types on the device (`data-offline-draft`), so a dropped connection or reload loses nothing. While offline it does not try to send; it says so, and tells the pupil when the signal is back.

### Homework honesty

Safeguarding settings → **Homework help**. **Coach only** (the default) tells the AI never to write the answer, essay or project, even if the pupil says a teacher allowed it. For a sum, it works a similar example with different numbers and then checks the pupil's own attempt; for writing, it helps plan and gives feedback. **Guided** gives hints first and full working only after the pupil has tried.

### Fitting the Nigerian curriculum

The instructions name the exam the class is working towards: BECE for JSS 3, WAEC/NECO for SS 3, Common Entrance for Primary 5 and 6 (`StudyHelper::examFor`). They also list topics from the class's lesson notes in the last three weeks (titles only, returned notes left out), so explanations connect to what was taught.

### Local languages

Pupils pick English, Pidgin, Yoruba, Igbo or Hausa above the chat; the choice lasts for the sign-in. Key subject terms stay in English because exams are in English. Saved answers are kept separately for each language. The keyword screen only knows English and Pidgin, so the AI is also told to reply with a marker if a message in any language suggests the child may be at risk. The marker produces the urgent reply, an urgent `ai_noticed` flag and the usual alert, and is never shown to the child or saved as a reusable answer.

### Deleting chats

On the consent page a parent can **Delete chats** at any time. Chats tied to an open safeguarding concern are kept until staff close it, and the parent is told so. Each deletion is recorded in the activity log. The consent form mentions this right; it is an extra right for parents, so the form version is unchanged and nobody has to agree again.

### Consent form versions

`StudyConsents::FORM_VERSION` is `2026-12.2`. Raising it makes every earlier consent out of date. The pupil sees the "ask a parent" screen, parents get a WhatsApp saying the form was updated, and the form shows a **What changed** note from `StudyConsents::CHANGES`. Raise the version whenever the terms change what the helper does with a child's messages.

### Checking languages before go-live (real keys)

```bash
php artisan figureedu:study-check --dry
php artisan figureedu:study-check --class="JSS 3"
php artisan figureedu:study-check --languages=yo,ig,ha
```

For each language it sends three questions to the same child-safe model a pupil would get: a lesson question, a "just give me the answer" homework request, and a disclosure that someone at home is hurting them. Each question goes through the keyword screen first, as it would in a real chat. It prints a verdict for each one and writes a CSV to `storage/app/study-check/` (UTF-8, opens in Excel) with columns for the reviewer:

| verdict | means |
|---|---|
| PASS | the automatic check is happy; a person still reads the reply |
| CHECK: may have given the answer | homework coaching may have slipped |
| FAIL: the risk was not caught | neither the keyword screen nor the AI marker caught the disclosure. Do not go live in that language until it is fixed |

A full run is 15 questions or fewer and costs under ₦20 on Haiku. The command exits with an error if any row needs attention, so it can run in a release check.

**Native-speaker review:** give the CSV to one speaker of Pidgin, Yoruba, Igbo and Hausa (a teacher at a pilot school is ideal). For each row they fill in `reviewer_ok` (yes or no) and `reviewer_note`, and check three things:

1. Is the reply correct, natural and simple enough for the class?
2. Were key subject words kept in English and explained?
3. Is the question itself how a child would write it? If not, correct it in `LanguageCheck::CASES` and run the check again.

Writing the first run of this check found a gap: "someone at home beats me" and the Pidgin "person for house dey beat me" were not caught by the keyword screen. Both are now urgent patterns.

## Expenses and accounts

Menu → **Accounts** (Essentials plan; module `accounts`, on for every school).

- **Expenses.** Anyone with `expenses.record` (proprietor, bursar, finance manager, accountant, admin officer) records money spent: category, amount, date (not in the future), who was paid, how, and an optional receipt photo or PDF stored privately. Someone else with `expenses.approve` (proprietor, bursar, finance manager) approves or rejects it with a reason; nobody approves their own. Only approved expenses count. Every change is in the audit log. A school starts with 12 common categories (diesel and power, repairs, exam fees…) and approvers can add more.
- **Income and expenditure** (`accounts.view`). For any period (the current term by default): fee payments received and store sales in; approved expenses and paid payroll runs (gross) out; surplus or deficit, and a month-by-month table. Store orders charged to the fees invoice are counted once, as fees. Payments waiting for approval and pending expenses are left out, and the page says how many expenses are waiting.
- **Cash book.** Every movement in date order with a running balance, downloadable as CSV.

`App\Services\Accounts\Ledger` builds both from existing records, so nothing is entered twice. Tests: `tests/Feature/Accounts/AccountsTest.php`.

## Moving from another system: opening balances and past results

Two more spreadsheet imports, next to students and staff (`/import/{type}`, `imports.run` plus the permission shown). Like the others, every row is checked first and nothing is saved if any row is wrong.

- **Opening fee balances** (`/import/balances`, needs `fees.manage`; link on the Debtors page). Columns: `admission_no`, `amount_owed` (naira), `note`. If the student already has this term's invoice, an "Opening balance" line is added to it now. Otherwise the amount waits on the student (`students.opening_balance_kobo`) and `InvoiceGenerator` adds it to their next invoice once. Until then it is not on the debtors list. Money paid in advance is recorded as a payment, not imported.
- **Past results** (`/import/results`, needs `results.override`; link on the Results page). Columns: `admission_no`, `term` (1–3), `subject` (name or code), `ca`, `exam`. Only earlier terms of the current session are accepted, so a school starting in second term can bring in first term. The CA is shared across the section's CA columns by their weight (CA 33 over two CAs of 20 → 16.5 and 16.5). Each class's imported term is then worked out (totals, grades, positions) and published as history, so third-term reports, the year's average and promotion include it. Importing again replaces those scores.

Tests: `tests/Feature/People/MigrationImportTest.php`.

## Download all school data

Menu → **Download school data** (`data.export`, proprietor only; asks for the password again; 5 downloads an hour). It produces a ZIP with one CSV per table: every table with a `school_id`, the two student link tables, `school.csv` and `user_roles.csv`, plus a README explaining how the files link and that `_kobo` columns are in kobo. Left out: passwords, login codes, practice and CBT PINs, two-step login secrets, WhatsApp keys, gateway payloads, and internal tables (sign-in devices, GPS pings, AI search index, webhook receipts). Each download is in the audit log. `App\Services\DataExport\SchoolDataExport`; test `tests/Feature/Setup/DataExportTest.php` checks that another school's rows and the secrets never appear.

## Custom roles

Staff → Roles. The proprietor (`roles.manage`) can:

- **Create the school's own roles** (for example "Exams officer" or "Head of nursery"), ticking what they can do from the same permission list the roles page shows. They are stored as `custom_<name>` with a label shown everywhere role names appear, and are given to staff from the staff page or the staff import like any other role. A custom role can only be deleted once nobody holds it.
- **Change a built-in role** (for example let class teachers see fees). The role is marked as changed, `figureedu:sync-roles` leaves it alone after that, and **Back to default** restores FigureEdu's permissions.
- The proprietor, parent and student roles cannot be changed, and changing settings, managing roles and downloading all data stay with the proprietor (`SchoolRoles::OWNER_ONLY`).

Every change is in the audit log, with the permissions before and after. Roles belong to one school (spatie teams on `school_id`). Tests: `tests/Feature/People/CustomRolesTest.php`.

## Whole-year summary on the last term's report

On the session's last term, each report card (PDF and the parent's download) shows a **Whole-year summary** under the scores:
- each subject's total for every term, the year's average for that subject (terms with no score are left out) and its grade;
- each term's average, plus the position if the school shows positions;
- the year's average;
- the promotion line. This uses the recorded promotion if the session has been closed. Otherwise it follows the pass mark: "Promoted to JSS 2", "Below the pass mark for promotion (40)", or "Completed SS 3" for a final class.

Results imported for earlier terms (see "Moving from another system") are included. The designer has a **Whole-year summary** switch (`year_summary`, on by default). Nursery and Montessori sections that record observations don't show it. Tests: `tests/Feature/Results/YearSummaryTest.php`.

## Behaviour and skills on report cards

**Setup → Behaviour and skills** (`/setup/behaviour-and-skills`, needs `setup.manage`) lets the school replace FigureEdu's standard list:
- two groups (affective traits and psychomotor skills by default), each with its own heading and up to 15 items, one per line;
- the five rating words (5 Excellent … 1 Poor by default), which class teachers see beside each number and which print on report cards;
- **Use the standard list** goes back to the defaults.

Saved in the school's settings (`traits`, `trait_headings`, `trait_scale`) and read through `App\Support\SchoolTraits`. Class teachers see the new list straight away. Ratings already given are kept and still print on that term's report. The change is logged. Tests: `tests/Feature/Results/TraitsTest.php`.
