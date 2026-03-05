-- Rollback Migration 001: Drop all tables and extensions

-- Drop triggers first
DROP TRIGGER IF EXISTS update_leave_balances_updated_at ON leave_balances;
DROP TRIGGER IF EXISTS update_leave_requests_updated_at ON leave_requests;
DROP TRIGGER IF EXISTS update_severance_balances_updated_at ON severance_balances;
DROP TRIGGER IF EXISTS update_payroll_deductions_updated_at ON payroll_deductions;
DROP TRIGGER IF EXISTS update_payroll_runs_updated_at ON payroll_runs;
DROP TRIGGER IF EXISTS update_employees_updated_at ON employees;
DROP TRIGGER IF EXISTS update_assets_updated_at ON assets;
DROP TRIGGER IF EXISTS update_transactions_updated_at ON transactions;
DROP TRIGGER IF EXISTS update_ledger_accounts_updated_at ON ledger_accounts;
DROP TRIGGER IF EXISTS update_ledgers_updated_at ON ledgers;
DROP TRIGGER IF EXISTS update_users_updated_at ON users;
DROP TRIGGER IF EXISTS update_fiscal_years_updated_at ON fiscal_years;
DROP TRIGGER IF EXISTS update_locations_updated_at ON locations;

-- Drop function
DROP FUNCTION IF EXISTS update_updated_at_column();

-- Drop tables in reverse order of dependencies
DROP TABLE IF EXISTS audit_logs CASCADE;
DROP TABLE IF EXISTS leave_balances CASCADE;
DROP TABLE IF EXISTS leave_requests CASCADE;
DROP TABLE IF EXISTS severance_balances CASCADE;
DROP TABLE IF EXISTS employee_deductions CASCADE;
DROP TABLE IF EXISTS payroll_deductions CASCADE;
DROP TABLE IF EXISTS payroll_run_details CASCADE;
DROP TABLE IF EXISTS payroll_runs CASCADE;
DROP TABLE IF EXISTS employees CASCADE;
DROP TABLE IF EXISTS assets CASCADE;
DROP TABLE IF EXISTS transactions CASCADE;
DROP TABLE IF EXISTS ledger_accounts CASCADE;
DROP TABLE IF EXISTS ledgers CASCADE;
DROP TABLE IF EXISTS users CASCADE;
DROP TABLE IF EXISTS fiscal_years CASCADE;
DROP TABLE IF EXISTS locations CASCADE;

-- Drop extension
DROP EXTENSION IF EXISTS "uuid-ossp";
