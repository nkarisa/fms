# CLAUDE.md — Guard File & Working Conventions

Guidance for any AI/automated contributor (and humans) working in this repo.
Scope is the **Church Financial Management System (FMS)**. Read
[requirements.md](requirements.md) for *what* to build; this file governs *how*.

---

## 0. Golden Rules (do not violate)

1. **This is accounting software — correctness over speed.** Never guess at financial
   logic. If a rule (IPSAS treatment, statutory deduction, depreciation method) is
   unclear, **stop and ask** rather than inventing it.
2. **Never use floats for money.** Use `decimal` columns and integer-minor-unit or a
   money library (`brick/money`). No `float`/`double` for amounts, rates, or balances.
   Every monetary value **carries its currency**; never add/compare amounts of different
   currencies without an explicit, stored FX rate.
3. **Double-entry is sacred.** Every journal must balance (Σ debits = Σ credits) and is
   validated *before* persisting. No bypassing the posting service.
4. **Posted journals are immutable.** No edits or deletes of posted financial records.
   Corrections are **reversing entries** only. Preserve the audit trail.
5. **No closed-period posting.** Respect fiscal-year/period open-close state.
5a. **Approval gates reportability.** No record affects ledger balances or IPSAS
   statements until its approval workflow reaches `approved`. Reporting queries and the
   posting engine must filter on approval state — never include `draft`/`pending` records
   in reportable figures.
6. **No real secrets in the repo.** Storage/payroll credentials go through config and
   are encrypted at rest. Never commit `.env`, keys, or tokens.
7. **Ask before adding dependencies, changing the DB schema destructively, or running
   anything that mutates data outside the dev DB.**

---

## 1. Project Status

- Greenfield. Stack: **Laravel 11+ / PHP 8.3+**, **API-first** (JSON API + Sanctum) with a
  **separate React SPA** (Vite + React); **RabbitMQ** queue for async work; executive dashboard.
- Working dir: `/Users/nkarisa/Sites/fms`. Local tooling: Herd (PHP 8.3, Composer,
  Laravel installer).
- **Not yet a git repository** — initialise git before substantial work and commit in
  logical units. Do not commit or push unless asked.

---

## 2. Architecture & Conventions

### API-first, client/back-end separation
- The backend is an **API-first** app: a **versioned JSON API** (`routes/api.php`,
  `/api/v1`) is the **single source of business logic**. The **client SPA is a separate
  React app** (Vite + React) that consumes only the API — **no business logic and no
  direct DB access in the frontend**.
- Auth is **stateless token-based (Sanctum)**; enforce RBAC via **Policies on every
  endpoint**. Shape responses with **API Resources**, validate with **Form Requests**,
  return a **consistent error envelope** with pagination/filtering and rate limiting.
- Don't build server-rendered business screens that bypass the API. If a thin Blade/Inertia
  host is used to mount the SPA, it must still call the same API for data.

### Domain-centric structure
- Keep financial **domain logic out of controllers**. Put it in dedicated services /
  actions (e.g. `App\Domain\Accounting\PostJournal`, `Domain\Payroll\RunPayroll`,
  `Domain\Assets\RunDepreciation`). API controllers orchestrate; they don't hold rules.
- Controllers are thin: validate (Form Requests) → call action → return an **API Resource**.
- Use **Policies/Gates** for every authorization check; never authorize ad-hoc in views.

### Money & numbers
- DB: `decimal(18,2)` (or minor-unit integers) for amounts; `decimal(9,6)` for rates.
- All arithmetic through the money type / bcmath — never native float ops.

### Posting engine
- A single **PostJournal** action is the *only* path that writes `journals` /
  `journal_lines`. It: validates balance, checks the period is open, sets immutability,
  writes the audit record, all inside a **DB transaction**.
- Depreciation, payroll, and accruals generate journals **through this same engine**.

### Idempotency & queues (async)
- **Long-running / blocking work never runs in the request cycle** — enqueue a job and
  return a **job handle** the client polls (or notify on completion). Applies to:
  depreciation, payroll, consolidation/statement & PDF/Excel exports, FX import, storage
  file migration, dashboard refresh, bulk notifications.
- Production queue backend is a **message broker — RabbitMQ**
  (`vladimir-yuldashev/laravel-queue-rabbitmq`); keep the driver **config-swappable**
  (Redis/db for dev). Jobs are **idempotent** (unique run keys — a period can't be
  double-posted), **retried with backoff**, and **failures captured** (`failed_jobs`).

### Dashboard (organisation health)
- Dashboard reads from **approved records only** and from **read-optimised summary/cache
  tables refreshed by queued jobs** — do **not** compute heavy aggregates on the request.
- Per-location figures in local currency; consolidated figures translated to USD (IPSAS 4).
  Served through the API like everything else.

### Pluggable storage
- Never reference a concrete cloud SDK in domain code. Resolve the **configured Laravel
  filesystem disk** (`StorageBackendConfig`) and use the Filesystem contract.
- Supported backends: **S3, Google Cloud Storage, Google Drive, Dropbox** — registered
  as dynamic disks. Adding a backend = new driver registration only; no caller changes.

### Statutory payroll rules — engine-first, jurisdictions as data
- **No country is special-cased in code.** Statutory deductions are computed by a generic
  multi-jurisdiction engine; each country is **data** the engine interprets. **Uganda and
  Kenya are seeded regimes** (PAYE bands in requirements Appendix A), not hardcoded
  defaults — both fully editable. **Verify seeded rates against current law before go-live.**
- The **only** payroll logic in code is a fixed set of strategy classes:
  `FlatAmount`, `Percentage` (cap/floor), `ProgressiveBrackets`, `TieredCap`, `Formula`
  (sandboxed — `symfony/expression-language`, **never `eval`**). Adding a country should
  need new **data**, not a new strategy.
- A `StatutoryComponent` declares **strategy, symbolic base** (e.g. `gross - pension`),
  **payer** (employee/employer/both), **pipeline order**, rounding, cap/floor, reliefs.
  Compute as an **ordered pipeline** where each component resolves its base against an
  accumulating context — **not a flat sum** (base dependencies matter).
- All rates/bands/caps/reliefs are **effective-dated and never mutated** — supersede with
  a new row. A run resolves the profile version effective on its period (correct back-pay).
- Employee tax **jurisdiction defaults to the location's country, overridable per employee**.
- Each statutory payslip line stores a **computation trace** (component, base, rate
  version id, result). Cover each regime with **golden-file tests**.
- **Statutory returns are country-configurable, not hardcoded:** define them per
  jurisdiction as effective-dated `StatutoryReturnDefinition`s (fields, layout, output
  format, and a component→field **mapping**), admin add/edit/clone. Generate from
  **approved** payroll data, **async on the queue**, output to the document backend.
  Uganda is the seeded reference; new countries are **data + tests**, no code changes.

### Approval workflow
- A **single, generic, polymorphic approval engine** governs every approvable record.
  Do not bolt bespoke approval logic onto individual modules.
- Stage actors resolve from the **union** of directly-assigned users, role-based
  assignments, and cost-center scopes. Stage satisfaction follows the stage rule:
  **single actor**, **all actors**, or **N-of-M quorum**.
- Enforce **segregation of duties** (originator cannot approve own record by default).
- Submission/approval/rejection/return/re-submission are all **immutably logged**.
- The posting engine refuses to post a record whose approval is not complete.
- **Default seeded workflow:** *Originator → Location Head → Treasurer → HQ Final Approval*
  (single actor per stage, no self-approval). It is **seed data, fully admin-adjustable**:
  add/remove/reorder stages, change the acting role(s)/users, change the stage rule and
  conditions — **no code changes**. Never hardcode these stages into modules.
- **Version workflows:** in-flight records stay on the workflow version they started;
  edits apply to new submissions only.

### Multi-entity & tenancy
- The system is **multi-entity**: one Organisation/HQ → many **Church Locations**
  (reporting entities), modelled as a tree. **Every transactional record carries an
  `entity_id`.**
- Apply a **global scope** so queries are entity-filtered by default. Cross-entity access
  (HQ/group roles, consolidation) must be **explicit and authorised** — never leak data
  across locations by forgetting the scope.
- Chart of accounts & accounting policies live at the **organisation** level for
  comparability; funds, cost centers, budgets, journals, assets, payroll are **per-entity**.

### Inter-location transfers & consolidation eliminations
- Locations **transact with each other**. An inter-location transfer posts **reciprocal
  journals in both entities** via dedicated **Due-from/Due-to inter-company control
  accounts**, flagged **intra-group** so they are identifiable.
- Cross-currency transfers store the **rate(s) used**; each leg stays individually
  balanced; FX differences post to an FX account.
- On **consolidation**, eliminate reciprocal intra-group balances and intra-group
  income/expense **for entities within the consolidation scope** — computed at
  consolidation time in an **elimination worksheet, never posted to the entities' books**.
  Entities outside the scope do not eliminate against in-scope ones.
- Both legs go through the **approval workflow**, and the **receiving location must
  explicitly accept** before its destination leg posts (source approves → pending
  acceptance → destination accepts/rejects). Reversals are matching reversing transfers.

### Currency & FX
- **Base/reporting currency is USD.** Each church location has a **transacting currency**
  set by a System Admin from its country. Local books are kept in the local currency.
- Store, on every monetary record, the **original amount + currency + rate used**.
- Consolidation translates to USD per the **confirmed IPSAS 4 rate policy** (see the
  per-statement-line table in [requirements.md](requirements.md) FR-FX-4): **closing rate**
  for all assets/liabilities, **average/transaction rate** for performance & cash flows,
  **historical rate** for contributed capital, with the net difference as the balancing
  **Foreign Currency Translation Reserve** in net assets. Do not invent a different policy.
  Realised/unrealised FX gains & losses are posted explicitly. Use effective-dated
  `exchange_rates`; never hard-code a rate.
- **FX rate source is an org setting:** **manual entry** or **import feed**. Code reads
  rates through one **`ExchangeRateProvider` contract** regardless of source. **No vendor
  is hardcoded** — import is a **generic, config-driven REST provider** whose
  endpoint, auth, and response mapping are supplied at **setup** (any FX API), validated by
  a "test connection / preview" action. An imported rate can still be manually overridden,
  and all rates stay effective-dated and auditable.
- **Import schedule (Laravel scheduler):** daily fetch of transaction rates + a **month-end
  closing snapshot**; the period **average is computed from daily rows, not fetched**. Tag
  every rate row with **source + fetched-at**; on fetch failure **alert and keep the last
  rate** — never silently use a stale rate for a period-end closing.

### Reporting standard
- **IPSAS (accrual basis)** is the reporting standard — not IFRS. Statement names follow
  IPSAS: Statement of Financial Performance, Statement of Financial Position, Cash Flow
  Statement, Statement of Changes in Net Assets/Equity.
- Statements are produced **per church location** (local currency) and **consolidated at
  HQ/sub-tree level** (USD).

### Storage backend switching
- Switching the configured backend **migrates related files** via a queued, **idempotent,
  resumable** job: copy → verify (checksum/size) → re-point references. A document
  reference must never point at a missing file.
- **Retain source files** on the old backend after verification — do **not** auto-delete.
  Old-backend cleanup is a separate, explicit admin action only.

---

## 3. Naming & Style

- Follow **PSR-12**; run Laravel Pint before committing.
- Migrations: descriptive, reversible, one concern each. Never edit a shipped migration —
  add a new one.
- Models: singular `StudlyCase`; tables plural snake_case.
- Enums for fixed sets (account type, journal status, cost-center type, depreciation method).
- Prefer explicit, readable code over clever one-liners — match surrounding style.

---

## 4. Testing (required for domain logic)

- Use Pest/PHPUnit. **Every financial behaviour gets a test**: balanced postings,
  immutability/reversal, period close enforcement, depreciation math (straight-line &
  reducing-balance), payroll gross→net→statutory payables, statement totals.
- Use factories + an in-memory/sqlite or transactional test DB. Never touch real data.
- Run `php artisan test` (and Pint) before declaring work done. Report failures honestly.

---

## 5. Commands (reference)

```bash
# Scaffold (first run, ask before executing)
laravel new . # or composer create-project laravel/laravel

php artisan migrate            # apply migrations (dev DB only)
php artisan test               # run the suite
./vendor/bin/pint              # format
php artisan queue:work         # process queued jobs
```

> Do not run `migrate:fresh`, seeders against non-dev data, or any destructive command
> without explicit confirmation.

---

## 6. IPSAS / Accounting Guardrails

- Statements follow **IPSAS** structure: Statement of Financial Performance, Statement of
  Financial Position (current/non-current split), Cash Flow Statement
  (operating/investing/financing), Statement of Changes in Net Assets/Equity, with
  **comparative prior-period** columns and supporting notes.
- **Reportable figures include approved records only** (see Golden Rule 5a).
- Respect **fund accounting**: restricted vs unrestricted vs designated funds are
  tracked and reported separately.
- Asset depreciation posts Dr Depreciation Expense / Cr Accumulated Depreciation and
  feeds the fixed-asset movement note. Disposals compute gain/loss correctly.

---

## 7. When Unsure

Stop and ask the user only for **seed-data content**: exact Ugandan statutory
**rates/bands** and the **Ugandan return layouts** to seed, with their effective date.
This is the remaining **Open Question** in [requirements.md](requirements.md) §7 — and it
is content, not architecture. (Not open questions — these are **configurable, never
hardcode**: the FX import provider (any FX API, set at setup); the approval workflow
(default Originator → Location Head → Treasurer → HQ Final Approval, admin-adjustable);
and **statutory return formats** (per-jurisdiction `StatutoryReturnDefinition`s).) (Resolved already: IPSAS over IFRS; approval gating; engine-first
multi-jurisdiction payroll, **Uganda + Kenya seeded regimes** (Appendix A, configurable);
React SPA frontend; multi-entity HQ + church
locations with consolidated reports; USD base currency
with per-location transacting currency; migration retains source files; FX source is a
manual/import setting with a generic config-driven provider + scheduled fetch;
country-configurable statutory returns; inter-location
transfers post reciprocal intra-group entries,
**require receiving-location acceptance**, and are eliminated on consolidation; **IPSAS 4
rate policy confirmed per statement line (FR-FX-4)**.)

---

## 8. Definition of Done

- [ ] Behaviour matches a requirement in `requirements.md` (reference the FR id).
- [ ] Domain logic in actions/services, not controllers; authorized via Policies.
- [ ] No floats for money; amounts carry currency; postings balanced; posted records immutable.
- [ ] Record is **entity-scoped** (`entity_id` set; no cross-location leakage).
- [ ] FX handled via stored effective-dated rates; consolidation translates to USD (IPSAS 4).
- [ ] Record passes through the approval workflow; unapproved records excluded from reports.
- [ ] Tests written and passing; Pint clean.
- [ ] No secrets committed; storage/credentials via config.
- [ ] Migrations reversible; no destructive data operations run without consent.
