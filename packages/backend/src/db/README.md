# Database Setup

This directory contains the PostgreSQL database schema and migration scripts for the Financial Management System.

## Database Schema Overview

The database consists of the following main components:

### Core System Tables
- **locations** - Business locations where transactions occur
- **fiscal_years** - Accounting periods for financial reporting
- **users** - System users with role-based access control

### Ledger and Transaction Tables
- **ledgers** - Ledger categories (Cash, Bank, Receivables, etc.)
- **ledger_accounts** - Specific accounts within each ledger
- **transactions** - Financial transactions with amounts and classifications

### Asset Management Tables
- **assets** - Business assets with depreciation tracking

### Payroll and HR Tables
- **employees** - Employee records
- **payroll_runs** - Payroll processing runs
- **payroll_run_details** - Individual employee payroll details
- **payroll_deductions** - Deduction types and configurations
- **employee_deductions** - Employee-specific deduction assignments
- **severance_balances** - Employee severance fund balances

### Leave Management Tables
- **leave_requests** - Employee leave requests with approval workflow
- **leave_balances** - Employee leave balances by type and fiscal year

### Audit and System Tables
- **audit_logs** - Complete audit trail of all system operations

## Key Features

### Foreign Key Relationships
All tables have proper foreign key constraints to maintain referential integrity:
- Transactions → Ledger Accounts, Locations, Fiscal Years, Users
- Assets → Locations, Ledger Accounts
- Employees → Locations
- Payroll data → Employees, Users
- Leave data → Employees, Fiscal Years

### Indexes
Strategic indexes are created for:
- Foreign key columns for join performance
- Date columns for range queries
- Status and type columns for filtering
- Unique constraints (account codes, emails, etc.)

### Constraints
- Check constraints for data validation (positive amounts, valid dates, enum values)
- Unique constraints for business rules (account codes, emails)
- NOT NULL constraints for required fields

### Triggers
Automatic `updated_at` timestamp triggers on all tables with modification tracking.

## Prerequisites

1. PostgreSQL 12 or higher installed
2. Node.js and npm installed
3. Database created: `financial_management`

### Create Database

```bash
# Connect to PostgreSQL
psql -U postgres

# Create database
CREATE DATABASE financial_management;

# Exit psql
\q
```

## Environment Configuration

Copy the `.env.example` file to `.env` and configure your database connection:

```bash
cp .env.example .env
```

Edit `.env` with your database credentials:

```
DB_HOST=localhost
DB_PORT=5432
DB_NAME=financial_management
DB_USER=postgres
DB_PASSWORD=your_password
DB_POOL_MAX=20
DB_IDLE_TIMEOUT=30000
DB_CONNECTION_TIMEOUT=2000
```

## Running Migrations

### Install Dependencies

```bash
cd packages/backend
npm install
```

### Test Database Connection

```bash
npm run migrate test
```

### Run All Migrations

```bash
npm run migrate up
```

### Run Specific Migration

```bash
npm run migrate up 001_create_schema.sql
```

### Rollback Migration

```bash
npm run migrate down 001
```

## Migration Files

- `001_create_schema.sql` - Creates all tables, indexes, constraints, and triggers
- `001_rollback.sql` - Drops all tables and extensions (for rollback)

## Database Connection in Application

The application uses a connection pool for efficient database access:

```typescript
import { initializeDatabase, getDatabase } from './db/connection';

// Initialize on application startup
initializeDatabase();

// Use in your code
const db = getDatabase();
const result = await db.query('SELECT * FROM locations');

// Execute transactions
await db.transaction(async (client) => {
  await client.query('INSERT INTO ...');
  await client.query('UPDATE ...');
});
```

## Schema Diagram

```
locations ──┐
            ├──→ transactions ←── ledger_accounts ←── ledgers
            ├──→ assets ──────────┘
            └──→ employees ──┬──→ payroll_run_details ←── payroll_runs ←── users
                             ├──→ leave_requests
                             ├──→ leave_balances ←── fiscal_years
                             ├──→ severance_balances
                             └──→ employee_deductions ←── payroll_deductions
```

## Data Types

- **UUID** - Primary keys and foreign keys (using uuid-ossp extension)
- **VARCHAR** - Text fields with length limits
- **TEXT** - Unlimited text fields
- **DECIMAL(15,2)** - Monetary amounts (15 digits, 2 decimal places)
- **INTEGER** - Whole numbers
- **DATE** - Date values without time
- **TIMESTAMP** - Date and time values
- **BOOLEAN** - True/false flags
- **JSONB** - JSON data for audit logs

## Best Practices

1. **Always use transactions** for operations that modify multiple tables
2. **Use parameterized queries** to prevent SQL injection
3. **Index foreign keys** for better join performance
4. **Validate data** before inserting to avoid constraint violations
5. **Use connection pooling** to manage database connections efficiently
6. **Monitor query performance** in development mode
7. **Back up the database** regularly in production

## Troubleshooting

### Connection Refused
- Ensure PostgreSQL is running: `sudo service postgresql status`
- Check host and port in `.env`
- Verify firewall settings

### Permission Denied
- Ensure database user has proper permissions
- Grant privileges: `GRANT ALL PRIVILEGES ON DATABASE financial_management TO your_user;`

### Migration Fails
- Check PostgreSQL logs for detailed error messages
- Ensure database is empty before first migration
- Use rollback script to clean up partial migrations

### UUID Extension Error
- Ensure PostgreSQL has uuid-ossp extension available
- Install if needed: `sudo apt-get install postgresql-contrib`

## Maintenance

### Vacuum and Analyze
Run periodically to optimize database performance:

```sql
VACUUM ANALYZE;
```

### Check Table Sizes

```sql
SELECT 
  schemaname,
  tablename,
  pg_size_pretty(pg_total_relation_size(schemaname||'.'||tablename)) AS size
FROM pg_tables
WHERE schemaname = 'public'
ORDER BY pg_total_relation_size(schemaname||'.'||tablename) DESC;
```

### Monitor Active Connections

```sql
SELECT count(*) FROM pg_stat_activity WHERE datname = 'financial_management';
```
