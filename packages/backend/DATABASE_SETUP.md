# Database Setup Guide

This guide walks you through setting up the PostgreSQL database for the Financial Management System.

## Quick Start

### 1. Install PostgreSQL

**Ubuntu/Debian:**
```bash
sudo apt update
sudo apt install postgresql postgresql-contrib
```

**macOS (using Homebrew):**
```bash
brew install postgresql
brew services start postgresql
```

**Windows:**
Download and install from [postgresql.org](https://www.postgresql.org/download/windows/)

### 2. Create Database

```bash
# Connect to PostgreSQL as superuser
sudo -u postgres psql

# Or on macOS/Windows
psql -U postgres

# Create the database
CREATE DATABASE financial_management;

# Create a user (optional, if not using postgres user)
CREATE USER fms_user WITH PASSWORD 'your_secure_password';
GRANT ALL PRIVILEGES ON DATABASE financial_management TO fms_user;

# Exit psql
\q
```

### 3. Configure Environment

```bash
# Copy the example environment file
cp .env.example .env

# Edit .env with your database credentials
# Update DB_PASSWORD and other settings as needed
```

### 4. Install Dependencies

```bash
npm install
```

### 5. Run Migrations

```bash
# Test database connection
npm run migrate:test

# Run all migrations
npm run migrate:up
```

## Verification

After running migrations, verify the schema was created:

```bash
psql -U postgres -d financial_management

# List all tables
\dt

# You should see:
# - locations
# - fiscal_years
# - users
# - ledgers
# - ledger_accounts
# - transactions
# - assets
# - employees
# - payroll_runs
# - payroll_run_details
# - payroll_deductions
# - employee_deductions
# - severance_balances
# - leave_requests
# - leave_balances
# - audit_logs

# Describe a table
\d transactions

# Exit
\q
```

## Migration Commands

```bash
# Test database connection
npm run migrate:test

# Run all migrations
npm run migrate:up

# Run specific migration
npm run migrate up 001_create_schema.sql

# Rollback migration
npm run migrate:down 001

# Or use the full command
npm run migrate down 001
```

## Database Schema Summary

### Core Tables (3)
- **locations** - Business locations
- **fiscal_years** - Accounting periods
- **users** - System users with roles

### Financial Tables (4)
- **ledgers** - Ledger categories
- **ledger_accounts** - Specific accounts
- **transactions** - Financial transactions
- **assets** - Asset tracking

### Payroll Tables (6)
- **employees** - Employee records
- **payroll_runs** - Payroll processing
- **payroll_run_details** - Employee payroll details
- **payroll_deductions** - Deduction configurations
- **employee_deductions** - Employee-specific deductions
- **severance_balances** - Severance fund tracking

### Leave Management Tables (2)
- **leave_requests** - Leave requests with approval
- **leave_balances** - Leave balances by type

### System Tables (1)
- **audit_logs** - Complete audit trail

**Total: 16 tables**

## Key Features

✓ UUID primary keys for all tables
✓ Foreign key constraints for referential integrity
✓ Check constraints for data validation
✓ Indexes on foreign keys and frequently queried columns
✓ Automatic updated_at timestamp triggers
✓ Comprehensive audit logging support

## Troubleshooting

### "Connection refused"
- Ensure PostgreSQL is running: `sudo service postgresql status`
- Check DB_HOST and DB_PORT in .env
- Verify PostgreSQL is listening on the correct port

### "Database does not exist"
- Create the database: `CREATE DATABASE financial_management;`
- Verify DB_NAME in .env matches the created database

### "Permission denied"
- Grant privileges to your user:
  ```sql
  GRANT ALL PRIVILEGES ON DATABASE financial_management TO your_user;
  ```

### "uuid-ossp extension not found"
- Install PostgreSQL contrib package:
  ```bash
  sudo apt-get install postgresql-contrib
  ```

### Migration fails midway
- Use rollback to clean up:
  ```bash
  npm run migrate:down 001
  ```
- Fix the issue and run migration again

## Next Steps

After setting up the database:

1. ✓ Database schema created
2. → Implement data models and services (Task 2.1+)
3. → Create API endpoints (Task 10.1+)
4. → Build frontend components (Task 12.1+)

## Additional Resources

- [PostgreSQL Documentation](https://www.postgresql.org/docs/)
- [pg (node-postgres) Documentation](https://node-postgres.com/)
- Database README: `src/db/README.md`
- Design Document: `.kiro/specs/financial-management-system/design.md`
