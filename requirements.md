# Church Financial Management System (FMS) — Requirements

> **Status:** Draft v1.3 · **Date:** 2026-06-19 · **Stack:** Laravel (PHP 8.3+)
> This document defines *what* the system must do. It is the source of truth for scope.
> Implementation conventions live in [CLAUDE.md](CLAUDE.md).
>
> **v1.1 decisions:** reporting standard is **IPSAS** (not IFRS); **multi-stage approval
> workflow** required for all records before they are reportable; switching storage
> backends **migrates** related stored files; payroll uses a **generic, data-driven
> multi-jurisdiction rules engine** (no country special-cased in code) with **Uganda as
> the first seeded regime**.
>
> **v1.2 decisions:** the system is **multi-entity** — one organisation (headquarters)
> with many **church locations**, each keeping its own books, with **consolidated reports
> at HQ level**. Base/reporting currency is **USD**; a system admin sets each church
> location's **transacting currency** based on its country, with FX translation on
> consolidation. Inter-location transfers post reciprocal intra-group entries (eliminated
> on consolidation) and require the **receiving location to accept**. FX import source is
> a **configurable, vendor-agnostic** API set at setup.
>
> **v1.3 decisions:** the application is **API-first** — a versioned JSON API (Laravel +
> Sanctum) cleanly **separated from the client SPA**. Long-running computations run
> **asynchronously on a message queue (RabbitMQ)**. A high-level **executive dashboard**
> reports organisation health. Default approval workflow (*Originator → Location Head →
> Treasurer → HQ Final Approval*) is **seeded but admin-adjustable**.

---

## 1. Purpose & Vision

A web-based, **multi-entity** financial management system for a church organisation —
a **headquarters (HQ)** overseeing many **church locations** — that:

0. Keeps **separate books per church location** (each its own reporting entity) while
   producing **consolidated financial statements at the HQ/organisation level**, with
   foreign-currency translation where locations transact in different currencies.

1. Tracks income and expenditure against **cost centers** — both permanent
   (departments, ministries) and temporary/project-based (e.g. *Inerman Conference*,
   *Family Day Out*) that consume a significant, ring-fenced budget.
2. Produces **IPSAS-compliant financial statements**: Statement of Financial
   Performance (Income & Expenditure), Statement of Financial Position (Balance Sheet),
   Cash Flow Statement, Statement of Changes in Net Assets/Equity, plus supporting ledgers.
3. Manages **fixed assets** with depreciation schedules.
4. Runs **payroll**, computing statutory deductions and payables, and generating payslips.
5. Stores supporting **documents** (receipts, invoices, payslips, reports) on a
   pluggable cloud storage backend chosen per-instance: **Amazon S3, Google Cloud
   Storage, Google Drive, or Dropbox.**
6. Routes every raised record through a **configurable multi-stage approval workflow**;
   only fully approved records become valid for financial reporting.

### Non-goals (v1)
- No congregation/membership CRM, giving campaigns, or event ticketing.
- No mobile native apps (responsive web only).
- No real-time market FX feeds (rates are admin-maintained / periodically imported).

---

## 2. Users & Roles

| Role | Capabilities |
|------|--------------|
| **Super Admin** | Instance setup, **church-location (entity) management**, **setting each location's transacting currency**, FX-rate maintenance, storage backend config, chart of accounts, fiscal years, user management, all permissions. |
| **Finance Officer / Accountant** | Journals, postings, reconciliations, asset & depreciation runs, financial statements. |
| **Payroll Officer** | Employee records, payroll runs, statutory config, payslip generation. |
| **Department/Cost-Center Head** | View budgets & actuals for their cost center; submit expense requests. |
| **Location Head** | Head of a church location; default approval actor at the location-review stage. |
| **Treasurer** | Default approval actor at the treasury stage. |
| **HQ Final Approver** | HQ-level role; default approval actor at the final-approval stage. |
| **Auditor (read-only)** | Read access to all financial data, statements, and the audit trail. |

The roles above are the **defaults wired into the seeded approval workflow** (FR-APR-14);
since workflows are admin-adjustable (FR-APR-15), which role acts at which stage can be
changed. Permissions are role-based (RBAC) with the ability to scope a user to one or more
**church locations (entities)** and/or cost centers. HQ-level roles (e.g. group accountant,
group auditor, HQ Final Approver) may be granted **organisation-wide / consolidated** access.

---

## 3. Functional Requirements

### 3.0 Multi-Entity Structure & Consolidation

- **FR-ENT-1** Model an **organisation hierarchy**: one **Organisation / HQ** at the top
  with many **Church Locations** (each a distinct **reporting entity**). The structure
  may be more than two levels (e.g. HQ → region → location) — model it as a tree.
- **FR-ENT-2** Each church location keeps its **own books**: its own journals, cost
  centers, assets, employees/payroll, budgets, and fiscal periods.
- **FR-ENT-3** **Entity scoping is pervasive.** Every transactional record carries its
  owning entity; users see and act only within the location(s) they are scoped to.
  HQ/group roles may view across all entities.
- **FR-ENT-4** **Consolidated reporting at HQ level**: all IPSAS statements (§3.3) are
  produced both **per location** and **consolidated** for any sub-tree or the whole
  organisation, with intra-group eliminations where applicable (IPSAS 35).
- **FR-ENT-5** **Shared vs per-entity configuration.** The chart of accounts and
  accounting policies are defined at the organisation level for comparability; entity
  overrides are limited and explicit. Cost centers, funds, and budgets are per-entity.
- **FR-ENT-6** A church location belongs to a **country**, which drives its **transacting
  currency** (§3.0A) and its **payroll statutory profile** (§3.5).

### 3.0A Multi-Currency & FX Translation

- **FR-FX-1** **Base/reporting currency is USD** (organisation level); all consolidated
  statements are presented in USD.
- **FR-FX-2** Each church location has a **transacting (functional) currency** set by a
  System Admin based on the location's country (e.g. UGX for Uganda). Local books are
  kept in the location's transacting currency.
- **FR-FX-3** Maintain **exchange rates** (effective-dated) per currency pair against USD,
  supporting **transaction**, **average/period**, and **closing** rates. An
  organisation-level **FX rate source** setting selects how rates are obtained:
  - **Manual entry** — an admin records/updates rates; or
  - **Import feed** — rates are pulled from a configured external provider on a schedule.
  The setting is switchable; regardless of source, rates remain effective-dated and
  auditable, and manual override of an imported rate is possible.
- **FR-FX-3a Configurable, provider-agnostic import source.** No FX provider is fixed in
  the system. Manual and import sources sit behind one `ExchangeRateProvider` contract
  that writes into the **same effective-dated rate table**. During **setup (and editable
  later)** a System Admin can configure **any HTTP/REST FX API** as the import source by
  supplying:
  - the **endpoint URL** (and base/quote currency parameters, with USD as base);
  - **authentication** (e.g. API-key header or query param, or none), credentials
    **encrypted at rest**;
  - a **response mapping** (e.g. JSON path/field expressions) telling the system how to
    extract currency→rate pairs and the rate date from the provider's response;
  - optional request **headers, query params, and rate limits**.
  The system ships a **generic REST provider** driven entirely by this configuration (so
  popular services like Open Exchange Rates, exchangerate.host, or a central-bank API can
  be configured **as data, without code changes**), plus the **manual** provider. A
  **"Test connection / preview rates"** action validates the configuration before it is
  saved. Adding a bespoke provider class remains possible but is the exception, not the norm.
- **FR-FX-3b Refresh schedule (when import is chosen).** Via the Laravel scheduler:
  - a **daily fetch** (shortly after the source publishes) writing effective-dated
    **transaction** rates;
  - a **period-end (month-end) snapshot** capturing the **closing** rate used for IPSAS 4
    translation;
  - the **period average** is **computed from the daily rows**, not fetched.
- **FR-FX-3c Provenance & resilience.** Every rate row stores its **source and fetched-at
  timestamp**. On fetch failure the system **alerts** and retains the last known rate; it
  must **never silently use a stale rate for a period-end closing** without flagging it.
  A manually overridden rate is marked as such and retained over a later import.
- **FR-FX-4** **Translation on consolidation (IPSAS 4).** Each location is a *foreign
  operation* whose results and position are translated from its transacting (functional)
  currency to the USD presentation currency using the **confirmed rate policy** below.
  The resulting exchange difference is recognised directly in a **Foreign Currency
  Translation Reserve (FCTR)** within net assets/equity (not in surplus/deficit).

  **Confirmed IPSAS 4 rate policy — per statement line:**

  | Statement | Line / item | Rate applied |
  |-----------|-------------|--------------|
  | **Financial Position** | All **assets** (current & non-current, monetary & non-monetary) | **Closing rate** at reporting date |
  | **Financial Position** | All **liabilities** | **Closing rate** at reporting date |
  | **Financial Position** | **Contributed capital / endowment funds** (equity contributions) | **Historical rate** at date of the contribution |
  | **Financial Position** | **Accumulated surplus/deficit (funds) brought forward** | Carried at **prior-period closing translated balance** |
  | **Financial Position** | **Current-year surplus/deficit** | Per the performance translation (below) |
  | **Financial Position** | **Foreign Currency Translation Reserve** | **Balancing figure** (the net translation difference) |
  | **Financial Performance** | **Revenue** | **Transaction-date rate** (period **average** as a practical approximation) |
  | **Financial Performance** | **Expenses** (incl. **depreciation**, payroll, FX-eliminations) | **Transaction-date rate** (period **average** approximation) |
  | **Financial Performance** | **Surplus/deficit for the period** | Resulting from the above |
  | **Cash Flow Statement** | Operating/investing/financing cash flows | **Rate at the date of each cash flow** (period **average** approximation) |
  | **Cash Flow Statement** | **Effect of exchange-rate changes on cash held** | Presented as a **separate reconciling line** (IPSAS 2) |
  | **Changes in Net Assets** | Contributions | **Historical rate**; Surplus/deficit at **average**; translation movement to **FCTR** |

  Notes: the **average rate** is permitted only when rates do not fluctuate
  significantly; otherwise use actual transaction-date rates. Opening net assets are
  translated at the prior closing rate, so the period's FCTR movement captures the effect
  of rate changes on opening net assets plus the average-vs-closing difference on results.
- **FR-FX-5** Record **realised FX gains/losses** on settled foreign-currency
  transactions, and **unrealised** differences on revaluation of monetary balances at
  period end, posted to the appropriate accounts.
- **FR-FX-6** Every monetary record stores both its **original (transaction-currency)
  amount and currency** and the **rate** used; reports can show local and USD figures.
- **FR-FX-7** A transaction's currency must be valid for its entity; cross-currency
  postings (e.g. inter-location transfers) record the rate and any FX difference.

### 3.0B Inter-Location Transfers & Intra-Group Eliminations

Church locations **do transact with each other** (e.g. HQ remittances, support for a
location, shared-fund movements), so the system must record these and eliminate them on
consolidation to avoid double-counting (IPSAS 35).

- **FR-IGT-1** **Inter-location transfer** record: a single user action that moves value
  from a **source** location to a **destination** location, capturing amount, currency,
  date, purpose/fund, and supporting documents.
- **FR-IGT-2** A transfer posts **reciprocal journals in both entities** using dedicated
  **inter-company control accounts** — *Due-from (receivable)* in one and *Due-to
  (payable)* in the other — flagged as **intra-group** so they can be identified later.
- **FR-IGT-3** **Cross-currency transfers** (source and destination differ in transacting
  currency) record the **rate(s) used**; any rounding/FX difference is posted to an FX
  account, and both legs remain individually balanced.
- **FR-IGT-4** Both legs **pass through the approval workflow** (§3.7A), and the
  **receiving location must explicitly accept** the transfer before its (destination) leg
  posts. Lifecycle: source raises & approves → transfer is **pending acceptance** at the
  destination → an authorised actor at the destination **accepts** (or **rejects**, which
  returns it to the source); only on acceptance does the destination leg post. Until
  accepted, the destination leg is non-reportable. A posted transfer can be **reversed**
  only via a matching reversing transfer.
- **FR-IGT-5** **Intra-group reconciliation**: the system matches the two legs and reports
  unmatched or out-of-balance inter-company balances (after FX) for follow-up.
- **FR-IGT-6** **Eliminations on consolidation**: when producing consolidated statements
  for a sub-tree/HQ, the system **eliminates reciprocal intra-group balances and any
  intra-group income/expense** between entities *within the consolidation scope*, so the
  consolidated result reflects only transactions with parties outside the group.
  Eliminations are computed at consolidation time (not posted to the entities' books) and
  are fully traceable in an elimination worksheet.
- **FR-IGT-7** Transfers between entities **outside the same consolidation scope** are not
  eliminated at that level (only intra-scope pairs eliminate).

### 3.1 Core Accounting (Double-Entry, IPSAS)

- **FR-ACC-1** Maintain a configurable **Chart of Accounts** classified per IPSAS:
  Assets, Liabilities, Net Assets/Equity (Funds), Revenue, Expenses (with
  sub-classifications: current/non-current, restricted/unrestricted funds).
- **FR-ACC-2** All transactions are **double-entry journals**; every journal must
  balance (Σ debits = Σ credits) before posting.
- **FR-ACC-3** Support **fund accounting**: restricted, unrestricted, and designated
  funds tracked separately, consistent with IPSAS guidance for non-profit/public-interest entities.
- **FR-ACC-4** **Fiscal years and accounting periods** with open/close controls;
  no posting to a closed period. Year-end closing rolls net surplus/deficit to funds.
- **FR-ACC-5** **Journal types**: general journal, receipts, payments, contra,
  and auto-generated journals (depreciation, payroll, accruals).
- **FR-ACC-6** Every posted journal is **immutable**; corrections are made via
  reversing entries, never edits/deletes. Full **audit trail** (who/when/what).
- **FR-ACC-7** **Bank reconciliation** against statement lines.

### 3.2 Cost Centers

- **FR-CC-1** Define cost centers with type **(permanent | project/event)**, owner,
  start/end dates, and a **budget**.
- **FR-CC-2** Tag any journal line with a cost center so income/expense is attributable.
- **FR-CC-3** **Project cost centers** (e.g. *Inerman Conference*, *Family Day Out*)
  produce a self-contained **project P&L / budget-vs-actual** report and can be closed,
  rolling their net result into the appropriate fund.
- **FR-CC-4** Budget vs actual tracking with variance and over-budget warnings.
- **FR-CC-5** A transaction may be **split across multiple cost centers**.

### 3.3 Financial Reporting (IPSAS)

Generate, for any period/fiscal year, with drill-down to source journals and PDF/Excel export.
Each statement is available **per church location** (in its transacting currency) and
**consolidated at HQ/sub-tree level** (translated to **USD**, per §3.0A).
**Only fully approved records are included** in reportable figures (see §3.7A); reports may
optionally flag pending/unapproved provisional amounts separately.

- **FR-RPT-1** **Statement of Financial Performance** (Revenue & Expenditure).
- **FR-RPT-2** **Statement of Financial Position** (Balance Sheet) — current/non-current split.
- **FR-RPT-3** **Cash Flow Statement** (operating/investing/financing; indirect method default).
- **FR-RPT-4** **Statement of Changes in Net Assets/Equity (Funds)**.
- **FR-RPT-5** **Trial Balance**, **General Ledger**, **Account/Cost-Center statements**.
- **FR-RPT-6** **Comparative periods** (current vs prior year) as IPSAS requires.
- **FR-RPT-7** **Notes/disclosures** supporting schedules (e.g. fixed-asset movement schedule).

### 3.4 Asset Management & Depreciation

- **FR-AST-1** Asset register: code, description, category, cost, acquisition date,
  location, cost center, useful life, residual value, depreciation method.
- **FR-AST-2** Depreciation methods: **straight-line** and **reducing-balance**
  (extensible). Configurable per category.
- **FR-AST-3** **Periodic depreciation run** posts the depreciation journal
  (Dr Depreciation Expense / Cr Accumulated Depreciation) and updates net book value.
- **FR-AST-4** **Disposals/write-offs** computing gain/loss on disposal with the
  corresponding journal.
- **FR-AST-5** **Revaluation** support (IPSAS 17 cost vs revaluation model) — optional v1.2.
- **FR-AST-6** **Fixed-asset movement schedule** (cost, additions, disposals,
  depreciation, NBV) feeding the financial statement notes.

### 3.5 Payroll

- **FR-PAY-1** Employee master data: personal, employment, salary structure,
  tax IDs, bank details, cost center allocation.
- **FR-PAY-2** Configurable **earnings** (basic, allowances) and **deductions**.
- **FR-PAY-3** **Statutory deductions** are computed by a generic, **multi-jurisdiction
  rules engine** — *engine-first, jurisdictions as data*. No country is special-cased in
  code; each country's rules are data the engine interprets. The engine must satisfy:

  - **FR-PAY-3a Bounded calculation strategies (the only payroll logic in code):**
    `FlatAmount`, `Percentage` (rate × base, with cap/floor), `ProgressiveBrackets`
    (marginal bands), `TieredCap` (social-security ceiling/floor), and `Formula` (a
    **sandboxed** expression evaluator as an escape hatch, used sparingly). New countries
    must normally need **no new strategy** — only new data.
  - **FR-PAY-3b Statutory profile per jurisdiction (data):** a `Jurisdiction`
    (country [+ optional region]) has an **effective-dated `StatutoryProfile`** composed
    of `StatutoryComponent`s (e.g. PAYE, social security employee/employer, levies). Each
    component declares its **strategy**, **base** (symbolic — e.g. `gross`,
    `gross - pension`, `taxable_income`), **payer** (employee deduction | employer cost |
    both), **pipeline order**, **rounding rule**, **cap/floor**, and **reliefs**.
  - **FR-PAY-3c Ordered computation pipeline:** components run in their declared **order**;
    each resolves its **base symbolically** against an evaluation context that accumulates
    prior results — correctly handling dependencies (e.g. pension reduces the base before
    income tax applies). Not a flat sum.
  - **FR-PAY-3d Effective-dated & immutable rates:** all rates, bands, caps, and reliefs
    are **effective-dated**; a payroll run resolves the profile version effective on the
    run's period. Published rate rows are **never mutated** — they are **superseded** by a
    new effective-dated row (enables correct back-pay, re-runs, and audit).
  - **FR-PAY-3e Per-employee jurisdiction resolution:** an employee's tax jurisdiction
    **defaults to their church location's country** but is **overridable per employee**
    (expatriates / cross-border staff).
  - **FR-PAY-3f Computation trace:** every statutory payslip line stores its **component,
    strategy, base value used, rate/bracket version id, and result** — a full, auditable
    trace.
  - **Uganda and Kenya ship as seeded regimes**, both expressed entirely through this
    engine (not code defaults) and **fully configurable** like any other jurisdiction:
    - **Uganda** — **PAYE** (URA progressive monthly bands), **NSSF** (employee 5% +
      employer 10%), and **Local Service Tax (LST)** where applicable.
    - **Kenya** — **PAYE** (KRA progressive monthly bands) with **personal relief**, plus
      placeholders for **NSSF**, the health levy (**SHIF/SHA**), and **Affordable Housing
      Levy** as configurable components.
    The seeded **PAYE bands** are listed in **Appendix A**; they are **editable,
    effective-dated seed data** (admins can change rates or add countries — data + a
    golden-file test, zero engine changes), and must be **verified against current
    legislation** before go-live.
- **FR-PAY-4** **Payroll run** per period: compute gross → deductions → net; review &
  approve; then post the payroll journal (salaries expense, statutory **payables**,
  net pay payable) and allocate cost to cost centers.
- **FR-PAY-5** Track **statutory payables** as liabilities until remitted; record remittance.
- **FR-PAY-6** Generate **payslips** (PDF) per employee, stored to the configured
  document backend; optional email delivery.
- **FR-PAY-7** Period and year-to-date payroll summaries.
- **FR-PAY-8 Country-configurable statutory returns.** Statutory **return formats are
  defined per `Jurisdiction`** (country [+ region]) — *data, not code* — so each church
  location produces the returns its own authority requires:
  - A **`StatutoryReturnDefinition`** specifies the return's **fields/columns, layout,
    grouping/subtotals, output format** (CSV / Excel / fixed-width / PDF / authority
    template), and a **mapping** from the engine's statutory components and employee data
    to each field (e.g. Uganda **PAYE return**, **NSSF contribution schedule**, **LST**;
    Kenya P10/P9, NHIF, NSSF, Housing Levy; etc.).
  - Definitions are **effective-dated and versioned** (authority formats change over time);
    a return generated for a period uses the version effective then.
  - Returns are **generated from approved payroll-run data**, run **asynchronously** (queue)
    for large datasets, and the output file is stored to the configured document backend.
  - Admins can **add, edit, or clone** a return definition for a country without code
    changes; **Uganda ships with seeded definitions** as the reference set.

### 3.6 Document Storage (Pluggable Cloud Backends)

- **FR-DOC-1** Attach documents to transactions, assets, employees, payslips, reports.
- **FR-DOC-2** Storage backend is **selectable per instance** at setup and changeable
  later: **Amazon S3**, **Google Cloud Storage**, **Google Drive**, **Dropbox**.
- **FR-DOC-2a** When the backend is switched, the system **migrates all related stored
  files** from the old backend to the new one as a tracked, resumable background job:
  copy → verify (checksum/size) → update document references. Migration is atomic per
  file, idempotent, restartable on failure, and reports progress; document references
  must never point at a missing file.
- **FR-DOC-2b** After successful verification, the **source files are retained** (not
  deleted) on the previous backend as a safety copy. Cleanup of the old backend is a
  separate, explicit admin action, never automatic.
- **FR-DOC-3** Implemented behind a single **storage abstraction** (Laravel Filesystem
  driver/contract) so application code is backend-agnostic.
- **FR-DOC-4** Backend credentials configured via the admin UI (encrypted at rest) and/or env.
- **FR-DOC-5** Connection **test/validation** on configuration; clear error surfacing.
- **FR-DOC-6** Generated artdefacts (payslips, statement PDFs) are written to the
  configured backend, not local disk.

### 3.7 Administration & Setup

- **FR-ADM-1** Guided **instance setup wizard**: organisation profile, base currency,
  fiscal year, chart of accounts seed, storage backend, payroll statutory profile.
- **FR-ADM-2** User & role management (RBAC), cost-center scoping.
- **FR-ADM-3** **Approval workflows** with configurable thresholds.
- **FR-ADM-4** System-wide **audit log** viewer.

### 3.7A Approval Workflow (Multi-Stage)

Every record that affects the books — journals, receipts, payments, expense requests,
depreciation runs, payroll runs, asset acquisitions/disposals, and budgets — must pass
through an approval workflow before it is **valid for financial reporting**. Until fully
approved, a record is held in a non-reportable state (e.g. `draft` / `pending_approval`)
and is **excluded from IPSAS statements and ledger balances** (see §3.3, FR-RPT).

- **FR-APR-1 Record lifecycle.** Defined states: `draft → pending_approval →
  (under each stage) → approved` with side branches `rejected` and `returned/sent-back`
  (for correction and re-submission). Only `approved` records post to reportable balances.
- **FR-APR-2 Workflow definitions.** Admins define one or more **workflows**, each bound
  to a **record type** (and optionally to conditions such as amount threshold, cost
  center, or fund). A record is routed to the matching workflow on submission.
- **FR-APR-3 Multiple stages.** A workflow has an **ordered sequence of stages**
  (e.g. *Review → Department Head → Treasurer → Final Approval*). A record advances to
  the next stage only when the current stage is satisfied.
- **FR-APR-4 Actors per stage.** Each stage is assigned one or more **actors**
  (actors ≡ users). Actors may be attached to a stage **directly (named users)** or
  **indirectly via roles** (any user holding the role is an eligible actor), or via a
  named **cost-center scope** (e.g. "head of the record's cost center"). The eligible-actor
  set for a stage is the union of these assignments.
- **FR-APR-5 Single vs multiple actors.** Each stage declares an **approval rule**:
  - **Single actor** — any one eligible actor's decision satisfies the stage; or
  - **Multiple actors** — requires either **all** assigned actors, **N of M** (quorum),
    or a **specific named set** to approve before the stage is satisfied (configurable
    per stage).
- **FR-APR-6 Decisions.** An actor may **Approve**, **Reject**, or **Return for
  correction**, each with an optional comment. A rejection stops the workflow; a return
  sends the record back to the originator (or a prior stage) for edit and re-submission.
- **FR-APR-7 Sequential by default, parallel optional.** Stages run sequentially;
  a stage *may* be flagged to run in **parallel** with another. (Sequential is the v1 default.)
- **FR-APR-8 Segregation of duties.** The record's **originator cannot approve** their
  own record (configurable), and the same actor should not be able to satisfy two stages
  that require independence (configurable).
- **FR-APR-9 Delegation & escalation.** Optional: an actor may delegate their approval
  authority for a period; overdue stages may escalate/notify. (v1.1+.)
- **FR-APR-10 Notifications & inbox.** Eligible actors are notified when a record awaits
  them; each user has an **approvals inbox** listing pending items with full context and
  attachments.
- **FR-APR-11 Full audit trail.** Every submission, approval, rejection, return,
  delegation, and re-submission is recorded immutably (who, when, stage, comment) and
  visible on the record and in the system audit log.
- **FR-APR-12 Interaction with immutability.** A record may still be edited while in
  `draft`/`returned`. Once it reaches `approved` and posts, the posted journal is
  immutable (FR-ACC-6) — changes thereafter require a reversing entry that itself runs
  through the approval workflow.
- **FR-APR-13 Polymorphic engine.** The approval engine is generic and attachable to any
  approvable record type, so new record types can opt in without bespoke workflow code.
- **FR-APR-14 Seeded default workflow.** Each record type ships with a **default workflow**
  so the system is usable out of the box:

  | Stage | Acting role (default) | Rule |
  |-------|-----------------------|------|
  | 1 — Origination | *Originator* (record creator) | submits the record |
  | 2 — Location review | **Location Head** of the record's church location | single actor |
  | 3 — Treasury | **Treasurer** | single actor |
  | 4 — Final approval | **HQ Final Approver** | single actor |

  **Originator-self-approval is disallowed by default** (segregation of duties, FR-APR-8).
  Higher-value or cross-entity records (e.g. inter-location transfers) may route through
  the same stages plus the receiving location's acceptance (FR-IGT-4).
- **FR-APR-15 Admin-adjustable workflows.** Admins can **adjust any workflow without code
  changes**: **add or remove stages**, reorder them, **change the acting role(s) or named
  users** on a stage, switch a stage's rule (single / all / N-of-M), and set conditions
  (amount threshold, cost center, fund) and the self-approval policy. Each record type
  must always have at least one active stage.
- **FR-APR-16 Workflow versioning.** Editing a workflow **does not disturb records already
  in flight** — an in-progress record continues on the **workflow version it started on**;
  changes apply to **new submissions**. Workflow edits are themselves audit-logged.

### 3.8 Executive Dashboard (Organisation Health)

A high-level dashboard giving leadership an at-a-glance view of organisational financial
health, **per church location and consolidated at HQ** (USD), respecting entity scoping.

- **FR-DSH-1** **Financial health KPIs:** total revenue vs expenditure (period & YTD),
  net surplus/deficit, **cash & bank position**, **liquidity/current ratio**, and
  **fund balances** (restricted vs unrestricted).
- **FR-DSH-2** **Budget health:** budget-vs-actual and variance, with **over-budget**
  cost centers/projects highlighted (e.g. *Inerman Conference*, *Family Day Out*).
- **FR-DSH-3** **Obligations:** outstanding **statutory payables** (PAYE/NSSF/LST) and
  upcoming due dates; payables/receivables including **inter-location balances**.
- **FR-DSH-4** **Operational health:** count and age of **records pending approval** (the
  approval backlog), and pending **inter-location transfer acceptances**.
- **FR-DSH-5** **Assets:** net book value, additions/disposals, and depreciation for the period.
- **FR-DSH-6** **Trends & comparatives:** period-over-period and prior-year charts;
  consolidated roll-up with **drill-down to a single location**.
- **FR-DSH-7** **Multi-currency aware:** consolidated figures translated to USD (IPSAS 4);
  local cards show the location's transacting currency.
- **FR-DSH-8** Dashboard figures derive from **approved records only** (consistent with
  reporting), are **read-optimised** (cached/materialised, refreshed by queued jobs), and
  are served through the API like all other data (§NFR-API).

---

## 4. Non-Functional Requirements

- **NFR-API API-driven architecture (Laravel).** The application is **API-first** with a
  **clear separation between the API (backend) and the client interface (frontend)**:
  - The Laravel backend exposes a **versioned JSON API** (e.g. `/api/v1`) as the **single
    source of business logic**; **all** clients (web SPA, future mobile, integrations)
    consume the same API. No business logic in the presentation layer.
  - **Stateless, token-authenticated** API (Laravel **Sanctum**; Passport/OAuth2 if
    third-party clients are later needed), with RBAC enforced via Policies on every endpoint.
  - **API resources/transformers** define response shapes; **Form Requests** validate
    input; consistent error envelope, pagination, filtering, and **rate limiting**.
  - The **client interface is a separate concern** — a decoupled **React SPA** that talks
    only to the API and holds **no direct DB access**. The two can be developed and
    deployed independently.
  - Provide **OpenAPI/Swagger** documentation for the API.
- **NFR-1 Security:** Authentication (Laravel Sanctum), RBAC authorization (Policies/Gates),
  CSRF protection for browser sessions, encryption of secrets at rest, TLS in transit, no PII in logs.
- **NFR-2 Auditability:** Immutable posted journals; complete, tamper-evident audit trail.
- **NFR-3 Data integrity:** All monetary math uses integer minor units or `decimal`
  (never floats); DB transactions wrap multi-row postings. Amounts always carry their
  currency; FX conversion stores the rate used and is auditable.
- **NFR-3a Tenant/entity isolation:** Queries are entity-scoped by default; a user must
  never see or post to a church location they are not authorised for. Consolidation is an
  explicit, privileged cross-entity operation.
- **NFR-4 Compliance:** Statement structure and disclosures conform to **IPSAS**
  (accrual basis); statutory payroll rules are configurable per country, defaulting to
  **Uganda**. Only approved records contribute to reportable balances.
- **NFR-5 Performance & async processing:** Report generation acceptable on multi-year
  data. **Long-running / blocking computations run asynchronously on a message queue** —
  never in the request/response cycle. Affected work includes **depreciation runs,
  payroll runs, consolidation & statement/PDF/Excel exports, FX-rate imports, storage
  backend file migration, dashboard refreshes, and bulk notifications**. The API
  **accepts the request, enqueues a job, and returns a job/handle** the client can poll
  (or receive a notification/webhook) for status and result.
  - Use Laravel Queues with a **message broker** backend — **RabbitMQ** (e.g.
    `vladimir-yuldashev/laravel-queue-rabbitmq`) is the target for production; the driver
    is config-swappable (Redis/database acceptable for dev). Jobs are **idempotent**,
    **retried with backoff**, and **failed jobs captured** for inspection.
- **NFR-6 Reliability:** Idempotent batch runs (a depreciation/payroll period cannot
  be double-posted).
- **NFR-7 Portability:** Storage and database backends swappable via configuration.
- **NFR-8 Localisation:** Per-location transacting currency, date format, and locale;
  USD as the organisation reporting currency.
- **NFR-9 Testability:** Domain logic (postings, depreciation, payroll, statements)
  covered by automated tests.

---

## 5. High-Level Domain Model

```
Organisation (HQ, base currency = USD)
  ├─ Account (CoA)  ── org-level chart, shared across entities
  ├─ Currency ─── ExchangeRate (effective-dated, vs USD; txn/avg/closing)
  ├─ Jurisdiction (country [+region])
  │        ├─ StatutoryProfile (effective-dated)
  │        │      └─ StatutoryComponent (strategy, base, payer, order, cap/floor) ─── RateTable/Brackets (effective-dated)
  │        └─ StatutoryReturnDefinition (effective-dated; fields, layout, format, component→field mapping)
  ├─ ApprovalWorkflow ─── ApprovalStage ─┬─ StageActor (user | role | scope)
  │                                      └─ stage rule (single | all | N-of-M)
  ├─ User ─── Role ─── Permission   (scoped to entities and/or cost centers)
  └─ ChurchLocation (Entity, tree; country → transacting currency)
        ├─ FiscalYear ─── AccountingPeriod
        ├─ Fund (restricted/unrestricted/designated)
        ├─ CostCenter (permanent|project) ── Budget
        ├─ Journal ─── JournalLine (account, cost_center, fund, currency, rate, debit, credit)
        ├─ Asset ─── DepreciationEntry ── (→ Journal)
        ├─ Employee (jurisdiction: location country | per-employee override)
        │      └─ PayrollRun ─── Payslip ─── PayslipLine (trace: component, base, rate ver, result) ── (→ Journal)
        └─ Document (polymorphic attachment) ── StorageBackendConfig

ApprovalRequest (polymorphic → any approvable record) ─── ApprovalAction (decision log)
InterLocationTransfer (source entity ↔ destination entity) ─── two reciprocal Journals
        (Due-from / Due-to inter-company control accounts, flagged intra-group)
```

Key invariants:
- Every transactional record belongs to exactly one **ChurchLocation (entity)** and
  carries its **transaction currency + rate**; consolidation translates to USD (IPSAS 4).
- A `Journal` is balanced (in its transaction currency) and, once **posted**, immutable.
- A `DepreciationEntry`, `PayrollRun` posting are each represented by a `Journal`.
- A record contributes to **reportable balances only when its `ApprovalRequest` is `approved`**.
- A `Document` lives on the instance's configured storage backend; switching backends
  migrates files (FR-DOC-2a).

---

## 6. Suggested Technical Approach (informative)

- **Framework:** Laravel 11+, PHP 8.3+.
- **API-first separation:** Laravel serves a **versioned JSON API** (`routes/api.php`,
  `/api/v1`) authenticated with **Sanctum**; controllers stay thin (Form Request →
  action → API Resource). The **client SPA is a separate React app/build** (e.g. Vite +
  React, React Router, a data layer such as TanStack Query, talking to the API via
  Sanctum tokens) consuming only the API. Document with OpenAPI (e.g. `scribe`/`l5-swagger`).
- **Multi-entity:** an `entity_id` (church location) on all transactional tables with a
  **global scope** for automatic filtering; HQ/group access bypasses the scope explicitly.
  Model the hierarchy as an adjacency tree (optionally nested-set/`staudenmeir/laravel-adjacency-list`)
  for sub-tree consolidation.
- **Money & FX:** `brick/money` (currency-aware) with `decimal` columns; effective-dated
  `exchange_rates` table; translate-to-USD service applying closing/average rates for
  consolidation. Never mix currencies without an explicit rate. Rates come through an
  `ExchangeRateProvider` contract (a **manual** provider and a **generic config-driven
  REST** provider — endpoint, auth, and response-mapping supplied at setup, **no vendor
  hardcoded**); import runs on the Laravel scheduler (daily fetch + month-end closing
  snapshot), each row tagged with source + fetched-at.
- **Storage:** Laravel Filesystem.
  - S3 — built-in `s3` driver (flysystem-aws-s3).
  - Google Cloud Storage — `superbalist/laravel-google-cloud-storage` (flysystem GCS).
  - Dropbox — `spatie/flysystem-dropbox`.
  - Google Drive — `masbug/flysystem-google-drive-ext` (flysystem adapter).
  - All registered as dynamic disks resolved from `StorageBackendConfig`.
- **PDF:** `barryvdh/laravel-dompdf` or `spatie/laravel-pdf` for statements & payslips.
- **Auth/RBAC:** Laravel breeze/jetstream + `spatie/laravel-permission` (roles feed
  approval-stage actor resolution).
- **Approvals:** a custom polymorphic engine (`ApprovalWorkflow`/`Stage`/`Request`/`Action`)
  is recommended over a generic package, since stage rules (single / all / N-of-M) and
  role-or-user actor resolution are domain-specific.
- **Payroll rules engine:** a fixed set of strategy classes (`Percentage`,
  `ProgressiveBrackets`, `TieredCap`, `FlatAmount`, `Formula`) behind a common
  `StatutoryComponentStrategy` contract; an ordered pipeline runner resolving each
  component's symbolic base against an accumulating context. Rates/bands/caps live in
  effective-dated tables. For `Formula`, use a **sandboxed** evaluator
  (e.g. `symfony/expression-language` with a restricted variable set) — never `eval`.
- **Storage migration:** queued, resumable file-copy job streaming between Flysystem
  disks with per-file checksum verification before reference cut-over.
- **Queues / async:** Laravel Queues over **RabbitMQ** in production
  (`vladimir-yuldashev/laravel-queue-rabbitmq`); driver swappable (Redis/db for dev).
  Long-running work (depreciation, payroll, consolidation/exports, FX import, file
  migration, dashboard refresh) runs as **idempotent, retriable jobs**; the API returns a
  **job handle** for polling/notification. Use **Laravel Horizon** (Redis) or broker
  tooling for monitoring; track `failed_jobs`.
- **Dashboard:** read-optimised **summary/materialised tables or cache** refreshed by
  queued jobs; served via API endpoints; charts rendered client-side.
- **Excel:** `maatwebsite/excel` for statement exports.

> Library choices are recommendations; confirm before adding dependencies.

---

## 7. Decisions & Open Questions

### Resolved (v1.1)
- ✅ **Reporting standard:** IPSAS (accrual basis), replacing IFRS.
- ✅ **Approval:** multi-stage workflow gates all records before they are reportable;
  stages take single or multiple actors, assigned directly or by role (§3.7A).
- ✅ **Storage switching:** migrates related stored files to the new backend (FR-DOC-2a).
- ✅ **Payroll:** dynamic, country-defined statutory rules; **Uganda is the default**.

### Resolved (v1.2)
- ✅ **Multi-entity:** HQ organisation with many church locations; per-location books and
  **consolidated reports at HQ level** (§3.0, FR-ENT).
- ✅ **Currency:** **USD** is the base/reporting currency; System Admin sets each
  location's **transacting currency** by country, with FX translation on consolidation (§3.0A).
- ✅ **Backend migration:** source files are **retained** after verification; old-backend
  cleanup is a separate, explicit admin action (FR-DOC-2a/2b).
- ✅ **FX rate source:** organisation setting toggles between **manual entry** and
  **import feed** (FR-FX-3). No vendor is fixed — import is a **generic, config-driven REST
  provider** whose endpoint, auth, and response mapping are configured at **setup** (any
  FX API), on a **daily fetch + month-end closing snapshot** schedule with
  source/provenance tracking (FR-FX-3a/3b/3c).
- ✅ **Inter-location transfers:** supported, posting reciprocal Due-from/Due-to
  intra-group entries, and **eliminated on consolidation** (§3.0B, FR-IGT).
- ✅ **Transfer acceptance:** the **receiving location must explicitly accept** before its
  leg posts (FR-IGT-4).
- ✅ **IPSAS 4 rate policy:** confirmed per statement line — closing rate for
  assets/liabilities, average/transaction rate for performance & cash flows, historical
  rate for contributed capital, FCTR as the balancing difference (FR-FX-4 table).
- ✅ **Default approval workflow:** *Originator → Location Head → Treasurer → HQ Final
  Approval*, no self-approval — **seeded but admin-adjustable** (add/remove/reorder stages,
  change acting roles/users, change stage rule), with in-flight records pinned to their
  workflow version (FR-APR-14/15/16).
- ✅ **Architecture:** **API-first** Laravel backend (versioned JSON API, Sanctum) with a
  **separate client SPA**; long-running work runs **async on a message queue (RabbitMQ)**;
  an **executive dashboard** surfaces organisation health (§3.8, NFR-API, NFR-5).
- ✅ **Statutory returns are country-configurable:** defined per jurisdiction as
  effective-dated, admin-editable `StatutoryReturnDefinition`s (fields, layout, format,
  component→field mapping); Uganda seeded as reference (FR-PAY-8).
- ✅ **Seeded payroll regimes:** **Uganda and Kenya** PAYE bands seeded (Appendix A) and
  **fully configurable** via the engine; rates are editable, effective-dated seed data.
- ✅ **Frontend:** the client SPA is **React** (separate app consuming the API).

### Still open
1. **Verify the seeded Uganda & Kenya rates** (Appendix A PAYE bands, NSSF tiers, levies,
   reliefs) and **return layouts** against current legislation, and confirm effective
   dates. *(Seed-data verification only — engine, returns, and rates are all configurable.)*

(The FX import provider is no longer an open question — it is configured at setup against
any FX API; admins supply endpoint/auth/response-mapping per FR-FX-3a.)

---

## 8. Phased Delivery (proposed)

| Phase | Scope |
|-------|-------|
| **0 — Platform** | **API-first skeleton**: versioned JSON API + Sanctum auth, separate **React (Vite) SPA shell**, **queue/RabbitMQ + worker** setup, job-status/polling pattern, OpenAPI docs, CI/tests. |
| **1 — Foundation & Multi-Entity** | Auth/RBAC, organisation→church-location hierarchy, entity scoping, currency + FX-rate model (USD base), org setup wizard, Chart of Accounts, funds, fiscal years, double-entry journals + audit trail. |
| **2 — Approval Workflow** | Polymorphic multi-stage engine: workflows, stages, actor assignment (user/role/scope), single/all/N-of-M rules, inbox, decision log; gate posting on approval. |
| **3 — Cost Centers & IPSAS Reporting** | Cost centers (permanent + project), budgets, Trial Balance, Statement of Financial Performance, Financial Position, Cash Flows, Changes in Net Assets — **per-entity and consolidated (USD)** with **inter-location transfers + intra-group eliminations**, approved records only. |
| **4 — Assets** | Asset register, depreciation runs, disposals, movement schedule (each gated by approval). |
| **5 — Payroll** | Employees, country statutory rules engine + **configurable statutory returns** (Uganda seeded), payroll runs, payslips, statutory payables. |
| **6 — Document Storage** | Pluggable S3/GCS/Drive/Dropbox backends, attachments, generated-PDF storage, **backend-switch file migration**. |
| **7 — Executive Dashboard** | Organisation-health KPIs (financial, budget, obligations, approval backlog, assets), per-location & consolidated, queued read-model refresh (§3.8). |
| **8 — Hardening** | Delegation/escalation, exports, performance, full test coverage. |

---

## Appendix A — Seeded PAYE Bands (initial seed data; configurable)

> These are **effective-dated seed values** loaded by the engine as a `StatutoryProfile`
> with a `ProgressiveBrackets` PAYE component. They are **fully editable** and must be
> **verified against the latest Finance Act / authority schedules** before go-live — rates
> change with each national budget. Amounts are **monthly**, in the country's transacting
> currency.

### Uganda — PAYE (resident individuals, monthly; URA)

| Monthly chargeable income (UGX) | Rate on the band |
|---|---|
| 0 – 235,000 | 0% |
| 235,001 – 335,000 | 10% of amount over 235,000 |
| 335,001 – 410,000 | 10,000 + 20% of amount over 335,000 |
| Above 410,000 | 25,000 + 30% of amount over 410,000 |
| Surcharge: where chargeable income exceeds 10,000,000 | **+10%** on the amount over 10,000,000 |

- Other Uganda components (seeded, configurable): **NSSF** employee **5%** + employer
  **10%**; **LST** per local-government schedule where applicable.

### Kenya — PAYE (monthly; KRA)

| Monthly taxable income (KES) | Rate on the band |
|---|---|
| 0 – 24,000 | 10% |
| 24,001 – 32,333 | 25% |
| 32,334 – 500,000 | 30% |
| 500,001 – 800,000 | 32.5% |
| Above 800,000 | 35% |

- **Personal relief:** KES **2,400/month** (a relief applied after PAYE on the bands).
- Other Kenya components (seeded as configurable placeholders): **NSSF** (tiered),
  **SHIF/SHA** health levy, **Affordable Housing Levy** (1.5% employee + 1.5% employer).

> Verify all of the above (bands, reliefs, NSSF tiers, levy rates, effective dates)
> against current legislation at implementation time.
