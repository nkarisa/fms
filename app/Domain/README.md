# Domain layer

Business logic lives here, **not in controllers** (see `CLAUDE.md`). API controllers
orchestrate: validate (Form Request) → call a domain **action/service** → return an API
Resource.

Planned modules (built per the phased plan in `requirements.md` §8):

| Namespace | Responsibility |
|-----------|----------------|
| `App\Domain\Accounting` | Chart of accounts, funds, periods, the single `PostJournal` engine (the only writer of journals). |
| `App\Domain\Entities` | Organisation → church-location hierarchy, entity scoping. |
| `App\Domain\Forex` | Currencies, effective-dated exchange rates, `ExchangeRateProvider`, IPSAS 4 translation. |
| `App\Domain\Approvals` | Polymorphic multi-stage approval engine (workflows, stages, actors, decisions). |
| `App\Domain\CostCenters` | Permanent & project cost centers, budgets, project P&L. |
| `App\Domain\Reporting` | IPSAS statements, per-entity & consolidated (with intra-group eliminations). |
| `App\Domain\Assets` | Asset register, depreciation strategies, disposals. |
| `App\Domain\Payroll` | Multi-jurisdiction statutory engine (strategies + ordered pipeline), payslips, returns. |
| `App\Domain\Storage` | Pluggable document backends (S3/GCS/Drive/Dropbox) + migration. |
| `App\Domain\Dashboard` | Read-optimised organisation-health KPIs. |
| `App\Domain\Async` | Cross-cutting helpers for queued long-running work + job-status tracking. |

## Conventions
- **Money never uses floats** — `decimal` columns / `brick/money`; every amount carries a currency.
- **One writer for the books:** all journals go through `PostJournal` (balanced, period-open, immutable, audited).
- **Approval gates reportability:** unapproved records never appear in ledger balances or statements.
- **Entity scoping is pervasive:** every transactional record carries `entity_id`.
- **Long-running work is queued** (see `App\Domain\Async`) and exposes a job-status handle.
