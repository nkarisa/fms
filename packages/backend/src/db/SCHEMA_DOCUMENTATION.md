# Database Schema Documentation

## Overview

This document provides detailed documentation for the Financial Management System PostgreSQL database schema. The schema supports multi-location transaction management, accounting ledgers, payroll processing, asset management, leave tracking, and comprehensive audit logging.

## Schema Statistics

- **Total Tables**: 16
- **Total Indexes**: 40+
- **Total Constraints**: 50+
- **Total Triggers**: 13 (updated_at automation)

## Table Definitions

### 1. Core System Tables

#### locations
Stores business location information for multi-location support.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| name | VARCHAR(100) | NOT NULL | Location name |
| address | TEXT | | Physical address |
| city | VARCHAR(100) | | City name |
| country | VARCHAR(100) | | Country name |
| is_active | BOOLEAN | DEFAULT true | Active status |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Indexes**: idx_locations_is_active

**Referenced By**: transactions, assets, employees

---

#### fiscal_years
Manages accounting periods for financial reporting.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| name | VARCHAR(100) | NOT NULL | Fiscal year name |
| start_date | DATE | NOT NULL | Period start date |
| end_date | DATE | NOT NULL | Period end date |
| is_closed | BOOLEAN | DEFAULT false | Closed status |
| closed_at | TIMESTAMP | | Closing timestamp |
| closed_by | UUID | FK → users | User who closed |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Constraints**: 
- CHECK: end_date > start_date

**Indexes**: idx_fiscal_years_dates, idx_fiscal_years_is_closed

**Referenced By**: transactions, leave_balances

---

#### users
System users with role-based access control.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| username | VARCHAR(100) | NOT NULL, UNIQUE | Login username |
| password_hash | VARCHAR(255) | NOT NULL | Hashed password |
| email | VARCHAR(255) | NOT NULL, UNIQUE | Email address |
| role | VARCHAR(50) | NOT NULL | User role |
| employee_id | UUID | FK → employees | Linked employee |
| is_active | BOOLEAN | DEFAULT true | Active status |
| last_login_at | TIMESTAMP | | Last login time |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Constraints**:
- CHECK: role IN ('ADMINISTRATOR', 'ACCOUNTANT', 'PAYROLL_ADMINISTRATOR', 'ASSET_MANAGER', 'EMPLOYEE')

**Indexes**: idx_users_username, idx_users_email, idx_users_role

**Referenced By**: transactions, payroll_runs, fiscal_years, leave_requests, audit_logs

---

### 2. Ledger and Transaction Tables

#### ledgers
Ledger categories for financial classification.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| name | VARCHAR(100) | NOT NULL | Ledger name |
| type | VARCHAR(50) | NOT NULL | Ledger type |
| description | TEXT | | Description |
| is_active | BOOLEAN | DEFAULT true | Active status |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Constraints**:
- CHECK: type IN ('CASH', 'BANK', 'PREPAYMENTS', 'RECEIVABLES', 'PAYABLES', 'DEPRECIATION', 'REVENUE', 'EXPENSES', 'ASSETS', 'LIABILITIES', 'EQUITY')

**Indexes**: idx_ledgers_type, idx_ledgers_is_active

**Referenced By**: ledger_accounts

---

#### ledger_accounts
Specific accounts within ledger categories.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| ledger_id | UUID | NOT NULL, FK → ledgers | Parent ledger |
| account_code | VARCHAR(50) | NOT NULL, UNIQUE | Account code |
| account_name | VARCHAR(200) | NOT NULL | Account name |
| description | TEXT | | Description |
| is_active | BOOLEAN | DEFAULT true | Active status |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Indexes**: idx_ledger_accounts_ledger_id, idx_ledger_accounts_code, idx_ledger_accounts_is_active

**Referenced By**: transactions, assets

---

#### transactions
Financial transactions with amounts and classifications.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| date | DATE | NOT NULL | Transaction date |
| amount | DECIMAL(15,2) | NOT NULL | Transaction amount |
| description | TEXT | NOT NULL | Description |
| ledger_account_id | UUID | NOT NULL, FK → ledger_accounts | Account classification |
| location_id | UUID | NOT NULL, FK → locations | Transaction location |
| fiscal_year_id | UUID | NOT NULL, FK → fiscal_years | Fiscal period |
| created_by | UUID | NOT NULL, FK → users | Creating user |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Constraints**:
- CHECK: amount > 0

**Indexes**: idx_transactions_date, idx_transactions_ledger_account, idx_transactions_location, idx_transactions_fiscal_year, idx_transactions_created_by

---

### 3. Asset Management Tables

#### assets
Business assets with depreciation tracking.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| name | VARCHAR(200) | NOT NULL | Asset name |
| description | TEXT | | Description |
| purchase_date | DATE | NOT NULL | Purchase date |
| purchase_cost | DECIMAL(15,2) | NOT NULL | Purchase cost |
| useful_life_years | INTEGER | NOT NULL | Useful life |
| salvage_value | DECIMAL(15,2) | DEFAULT 0 | Salvage value |
| location_id | UUID | NOT NULL, FK → locations | Asset location |
| depreciation_ledger_account_id | UUID | NOT NULL, FK → ledger_accounts | Depreciation account |
| is_disposed | BOOLEAN | DEFAULT false | Disposal status |
| disposal_date | DATE | | Disposal date |
| disposal_amount | DECIMAL(15,2) | | Disposal amount |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Constraints**:
- CHECK: purchase_cost > 0
- CHECK: useful_life_years > 0
- CHECK: salvage_value >= 0

**Indexes**: idx_assets_location, idx_assets_is_disposed, idx_assets_purchase_date

---

### 4. Payroll and HR Tables

#### employees
Employee records with salary information.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| first_name | VARCHAR(100) | NOT NULL | First name |
| last_name | VARCHAR(100) | NOT NULL | Last name |
| email | VARCHAR(255) | NOT NULL, UNIQUE | Email address |
| position | VARCHAR(100) | | Job position |
| salary | DECIMAL(15,2) | NOT NULL | Salary amount |
| location_id | UUID | NOT NULL, FK → locations | Work location |
| hire_date | DATE | NOT NULL | Hire date |
| termination_date | DATE | | Termination date |
| is_active | BOOLEAN | DEFAULT true | Active status |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Constraints**:
- CHECK: salary > 0

**Indexes**: idx_employees_location, idx_employees_is_active, idx_employees_email

**Referenced By**: users, payroll_run_details, employee_deductions, severance_balances, leave_requests, leave_balances

---

#### payroll_runs
Payroll processing runs.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| pay_period_start | DATE | NOT NULL | Period start |
| pay_period_end | DATE | NOT NULL | Period end |
| pay_date | DATE | NOT NULL | Payment date |
| status | VARCHAR(20) | NOT NULL | Processing status |
| total_gross_pay | DECIMAL(15,2) | DEFAULT 0 | Total gross |
| total_deductions | DECIMAL(15,2) | DEFAULT 0 | Total deductions |
| total_net_pay | DECIMAL(15,2) | DEFAULT 0 | Total net |
| processed_by | UUID | NOT NULL, FK → users | Processing user |
| processed_at | TIMESTAMP | | Processing time |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Constraints**:
- CHECK: status IN ('DRAFT', 'PROCESSED', 'PAID')
- CHECK: pay_period_end > pay_period_start

**Indexes**: idx_payroll_runs_status, idx_payroll_runs_pay_date, idx_payroll_runs_processed_by

**Referenced By**: payroll_run_details

---

#### payroll_run_details
Individual employee payroll details.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| payroll_run_id | UUID | NOT NULL, FK → payroll_runs | Parent run |
| employee_id | UUID | NOT NULL, FK → employees | Employee |
| gross_pay | DECIMAL(15,2) | NOT NULL | Gross pay |
| total_deductions | DECIMAL(15,2) | NOT NULL | Total deductions |
| net_pay | DECIMAL(15,2) | NOT NULL | Net pay |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |

**Constraints**:
- CHECK: gross_pay >= 0 AND total_deductions >= 0 AND net_pay >= 0

**Indexes**: idx_payroll_details_run, idx_payroll_details_employee

---

#### payroll_deductions
Deduction types and configurations.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| name | VARCHAR(100) | NOT NULL | Deduction name |
| description | TEXT | | Description |
| calculation_type | VARCHAR(20) | NOT NULL | Calculation method |
| value | DECIMAL(15,4) | NOT NULL | Deduction value |
| is_severance | BOOLEAN | DEFAULT false | Severance flag |
| is_active | BOOLEAN | DEFAULT true | Active status |
| applies_to | VARCHAR(20) | DEFAULT 'ALL' | Application scope |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Constraints**:
- CHECK: calculation_type IN ('PERCENTAGE', 'FIXED_AMOUNT')
- CHECK: applies_to IN ('ALL', 'SPECIFIC')

**Indexes**: idx_payroll_deductions_is_active, idx_payroll_deductions_is_severance

**Referenced By**: employee_deductions

---

#### employee_deductions
Employee-specific deduction assignments.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| employee_id | UUID | NOT NULL, FK → employees | Employee |
| deduction_id | UUID | NOT NULL, FK → payroll_deductions | Deduction |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |

**Constraints**:
- UNIQUE(employee_id, deduction_id)

**Indexes**: idx_employee_deductions_employee, idx_employee_deductions_deduction

---

#### severance_balances
Employee severance fund balances.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| employee_id | UUID | NOT NULL, FK → employees | Employee |
| total_balance | DECIMAL(15,2) | DEFAULT 0 | Total balance |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Constraints**:
- UNIQUE(employee_id)

**Indexes**: idx_severance_balances_employee

---

### 5. Leave Management Tables

#### leave_requests
Employee leave requests with approval workflow.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| employee_id | UUID | NOT NULL, FK → employees | Employee |
| leave_type | VARCHAR(20) | NOT NULL | Leave type |
| start_date | DATE | NOT NULL | Start date |
| end_date | DATE | NOT NULL | End date |
| number_of_days | INTEGER | NOT NULL | Number of days |
| reason | TEXT | | Leave reason |
| status | VARCHAR(20) | NOT NULL | Request status |
| approver_id | UUID | FK → users | Approving user |
| approved_at | TIMESTAMP | | Approval time |
| rejection_reason | TEXT | | Rejection reason |
| created_at | TIMESTAMP | DEFAULT NOW() | Creation timestamp |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Constraints**:
- CHECK: leave_type IN ('ANNUAL', 'SICK', 'MATERNITY', 'PATERNITY', 'UNPAID')
- CHECK: status IN ('PENDING', 'APPROVED', 'REJECTED', 'CANCELLED')
- CHECK: end_date >= start_date
- CHECK: number_of_days > 0

**Indexes**: idx_leave_requests_employee, idx_leave_requests_status, idx_leave_requests_dates, idx_leave_requests_approver

---

#### leave_balances
Employee leave balances by type and fiscal year.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| employee_id | UUID | NOT NULL, FK → employees | Employee |
| leave_type | VARCHAR(20) | NOT NULL | Leave type |
| fiscal_year_id | UUID | NOT NULL, FK → fiscal_years | Fiscal year |
| total_days | INTEGER | NOT NULL, DEFAULT 0 | Total days |
| used_days | INTEGER | NOT NULL, DEFAULT 0 | Used days |
| remaining_days | INTEGER | NOT NULL, DEFAULT 0 | Remaining days |
| updated_at | TIMESTAMP | DEFAULT NOW() | Last update timestamp |

**Constraints**:
- CHECK: leave_type IN ('ANNUAL', 'SICK', 'MATERNITY', 'PATERNITY', 'UNPAID')
- CHECK: total_days >= 0 AND used_days >= 0 AND remaining_days >= 0
- UNIQUE(employee_id, leave_type, fiscal_year_id)

**Indexes**: idx_leave_balances_employee, idx_leave_balances_fiscal_year

---

### 6. Audit and System Tables

#### audit_logs
Complete audit trail of system operations.

| Column | Type | Constraints | Description |
|--------|------|-------------|-------------|
| id | UUID | PRIMARY KEY | Unique identifier |
| user_id | UUID | FK → users | Acting user |
| action | VARCHAR(100) | NOT NULL | Action performed |
| entity_type | VARCHAR(100) | NOT NULL | Entity type |
| entity_id | UUID | | Entity identifier |
| old_values | JSONB | | Previous values |
| new_values | JSONB | | New values |
| ip_address | VARCHAR(45) | | Client IP |
| user_agent | TEXT | | Client user agent |
| created_at | TIMESTAMP | DEFAULT NOW() | Action timestamp |

**Indexes**: idx_audit_logs_user, idx_audit_logs_entity, idx_audit_logs_created_at, idx_audit_logs_action

---

## Relationships

### Foreign Key Relationships

```
locations
  ├─→ transactions (location_id)
  ├─→ assets (location_id)
  └─→ employees (location_id)

fiscal_years
  ├─→ transactions (fiscal_year_id)
  ├─→ leave_balances (fiscal_year_id)
  └─← users (closed_by)

users
  ├─→ transactions (created_by)
  ├─→ payroll_runs (processed_by)
  ├─→ leave_requests (approver_id)
  ├─→ audit_logs (user_id)
  └─← employees (employee_id)

ledgers
  └─→ ledger_accounts (ledger_id)

ledger_accounts
  ├─→ transactions (ledger_account_id)
  └─→ assets (depreciation_ledger_account_id)

employees
  ├─→ payroll_run_details (employee_id)
  ├─→ employee_deductions (employee_id)
  ├─→ severance_balances (employee_id)
  ├─→ leave_requests (employee_id)
  ├─→ leave_balances (employee_id)
  └─← users (employee_id)

payroll_runs
  └─→ payroll_run_details (payroll_run_id)

payroll_deductions
  └─→ employee_deductions (deduction_id)
```

## Triggers

All tables with `updated_at` columns have automatic update triggers:

```sql
CREATE TRIGGER update_{table}_updated_at 
BEFORE UPDATE ON {table}
FOR EACH ROW 
EXECUTE FUNCTION update_updated_at_column();
```

Tables with triggers:
- locations
- fiscal_years
- users
- ledgers
- ledger_accounts
- transactions
- assets
- employees
- payroll_runs
- payroll_deductions
- severance_balances
- leave_requests
- leave_balances

## Extensions

- **uuid-ossp**: Provides UUID generation functions (uuid_generate_v4())

## Data Types

- **UUID**: Primary and foreign keys
- **VARCHAR(n)**: Text with length limits
- **TEXT**: Unlimited text
- **DECIMAL(15,2)**: Monetary amounts (15 digits, 2 decimals)
- **INTEGER**: Whole numbers
- **DATE**: Date without time
- **TIMESTAMP**: Date and time
- **BOOLEAN**: True/false flags
- **JSONB**: JSON data (audit logs)

## Performance Considerations

### Indexes
- All foreign keys are indexed for join performance
- Date columns indexed for range queries
- Status/type columns indexed for filtering
- Unique constraints automatically create indexes

### Query Optimization
- Use prepared statements for repeated queries
- Leverage indexes in WHERE clauses
- Use EXPLAIN ANALYZE to optimize slow queries
- Consider partitioning for large transaction tables

### Maintenance
- Run VACUUM ANALYZE periodically
- Monitor index usage with pg_stat_user_indexes
- Archive old audit logs to maintain performance
