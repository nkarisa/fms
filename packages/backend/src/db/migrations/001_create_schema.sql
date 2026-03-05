-- Financial Management System Database Schema
-- Migration 001: Create all tables with relationships and indexes

-- Enable UUID extension
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";

-- ============================================================================
-- Core System Tables
-- ============================================================================

-- Locations table
CREATE TABLE locations (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  name VARCHAR(100) NOT NULL,
  address TEXT,
  city VARCHAR(100),
  country VARCHAR(100),
  is_active BOOLEAN DEFAULT true,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_locations_is_active ON locations(is_active);

-- Fiscal Years table
CREATE TABLE fiscal_years (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  name VARCHAR(100) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  is_closed BOOLEAN DEFAULT false,
  closed_at TIMESTAMP,
  closed_by UUID,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_fiscal_year_dates CHECK (end_date > start_date)
);

CREATE INDEX idx_fiscal_years_dates ON fiscal_years(start_date, end_date);
CREATE INDEX idx_fiscal_years_is_closed ON fiscal_years(is_closed);

-- Users table
CREATE TABLE users (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  username VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  email VARCHAR(255) NOT NULL UNIQUE,
  role VARCHAR(50) NOT NULL,
  employee_id UUID,
  is_active BOOLEAN DEFAULT true,
  last_login_at TIMESTAMP,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_user_role CHECK (role IN ('ADMINISTRATOR', 'ACCOUNTANT', 'PAYROLL_ADMINISTRATOR', 'ASSET_MANAGER', 'EMPLOYEE'))
);

CREATE INDEX idx_users_username ON users(username);
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_users_role ON users(role);

-- ============================================================================
-- Ledger and Transaction Tables
-- ============================================================================

-- Ledgers table
CREATE TABLE ledgers (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  name VARCHAR(100) NOT NULL,
  type VARCHAR(50) NOT NULL,
  description TEXT,
  is_active BOOLEAN DEFAULT true,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_ledger_type CHECK (type IN ('CASH', 'BANK', 'PREPAYMENTS', 'RECEIVABLES', 'PAYABLES', 'DEPRECIATION', 'REVENUE', 'EXPENSES', 'ASSETS', 'LIABILITIES', 'EQUITY'))
);

CREATE INDEX idx_ledgers_type ON ledgers(type);
CREATE INDEX idx_ledgers_is_active ON ledgers(is_active);

-- Ledger Accounts table
CREATE TABLE ledger_accounts (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  ledger_id UUID NOT NULL REFERENCES ledgers(id) ON DELETE RESTRICT,
  account_code VARCHAR(50) NOT NULL UNIQUE,
  account_name VARCHAR(200) NOT NULL,
  description TEXT,
  is_active BOOLEAN DEFAULT true,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_ledger_accounts_ledger_id ON ledger_accounts(ledger_id);
CREATE INDEX idx_ledger_accounts_code ON ledger_accounts(account_code);
CREATE INDEX idx_ledger_accounts_is_active ON ledger_accounts(is_active);

-- Transactions table
CREATE TABLE transactions (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  date DATE NOT NULL,
  amount DECIMAL(15, 2) NOT NULL,
  description TEXT NOT NULL,
  ledger_account_id UUID NOT NULL REFERENCES ledger_accounts(id) ON DELETE RESTRICT,
  location_id UUID NOT NULL REFERENCES locations(id) ON DELETE RESTRICT,
  fiscal_year_id UUID NOT NULL REFERENCES fiscal_years(id) ON DELETE RESTRICT,
  created_by UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_transaction_amount CHECK (amount > 0)
);

CREATE INDEX idx_transactions_date ON transactions(date);
CREATE INDEX idx_transactions_ledger_account ON transactions(ledger_account_id);
CREATE INDEX idx_transactions_location ON transactions(location_id);
CREATE INDEX idx_transactions_fiscal_year ON transactions(fiscal_year_id);
CREATE INDEX idx_transactions_created_by ON transactions(created_by);

-- ============================================================================
-- Asset Management Tables
-- ============================================================================

-- Assets table
CREATE TABLE assets (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  name VARCHAR(200) NOT NULL,
  description TEXT,
  purchase_date DATE NOT NULL,
  purchase_cost DECIMAL(15, 2) NOT NULL,
  useful_life_years INTEGER NOT NULL,
  salvage_value DECIMAL(15, 2) DEFAULT 0,
  location_id UUID NOT NULL REFERENCES locations(id) ON DELETE RESTRICT,
  depreciation_ledger_account_id UUID NOT NULL REFERENCES ledger_accounts(id) ON DELETE RESTRICT,
  is_disposed BOOLEAN DEFAULT false,
  disposal_date DATE,
  disposal_amount DECIMAL(15, 2),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_asset_cost CHECK (purchase_cost > 0),
  CONSTRAINT chk_asset_useful_life CHECK (useful_life_years > 0),
  CONSTRAINT chk_asset_salvage CHECK (salvage_value >= 0)
);

CREATE INDEX idx_assets_location ON assets(location_id);
CREATE INDEX idx_assets_is_disposed ON assets(is_disposed);
CREATE INDEX idx_assets_purchase_date ON assets(purchase_date);

-- ============================================================================
-- Payroll and HR Tables
-- ============================================================================

-- Employees table
CREATE TABLE employees (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  email VARCHAR(255) NOT NULL UNIQUE,
  position VARCHAR(100),
  salary DECIMAL(15, 2) NOT NULL,
  location_id UUID NOT NULL REFERENCES locations(id) ON DELETE RESTRICT,
  hire_date DATE NOT NULL,
  termination_date DATE,
  is_active BOOLEAN DEFAULT true,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_employee_salary CHECK (salary > 0)
);

CREATE INDEX idx_employees_location ON employees(location_id);
CREATE INDEX idx_employees_is_active ON employees(is_active);
CREATE INDEX idx_employees_email ON employees(email);

-- Payroll Runs table
CREATE TABLE payroll_runs (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  pay_period_start DATE NOT NULL,
  pay_period_end DATE NOT NULL,
  pay_date DATE NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'DRAFT',
  total_gross_pay DECIMAL(15, 2) DEFAULT 0,
  total_deductions DECIMAL(15, 2) DEFAULT 0,
  total_net_pay DECIMAL(15, 2) DEFAULT 0,
  processed_by UUID NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
  processed_at TIMESTAMP,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_payroll_status CHECK (status IN ('DRAFT', 'PROCESSED', 'PAID')),
  CONSTRAINT chk_payroll_dates CHECK (pay_period_end > pay_period_start)
);

CREATE INDEX idx_payroll_runs_status ON payroll_runs(status);
CREATE INDEX idx_payroll_runs_pay_date ON payroll_runs(pay_date);
CREATE INDEX idx_payroll_runs_processed_by ON payroll_runs(processed_by);

-- Payroll Run Details table
CREATE TABLE payroll_run_details (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  payroll_run_id UUID NOT NULL REFERENCES payroll_runs(id) ON DELETE CASCADE,
  employee_id UUID NOT NULL REFERENCES employees(id) ON DELETE RESTRICT,
  gross_pay DECIMAL(15, 2) NOT NULL,
  total_deductions DECIMAL(15, 2) NOT NULL,
  net_pay DECIMAL(15, 2) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_payroll_detail_amounts CHECK (gross_pay >= 0 AND total_deductions >= 0 AND net_pay >= 0)
);

CREATE INDEX idx_payroll_details_run ON payroll_run_details(payroll_run_id);
CREATE INDEX idx_payroll_details_employee ON payroll_run_details(employee_id);

-- Payroll Deductions table
CREATE TABLE payroll_deductions (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  name VARCHAR(100) NOT NULL,
  description TEXT,
  calculation_type VARCHAR(20) NOT NULL,
  value DECIMAL(15, 4) NOT NULL,
  is_severance BOOLEAN DEFAULT false,
  is_active BOOLEAN DEFAULT true,
  applies_to VARCHAR(20) DEFAULT 'ALL',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_deduction_calc_type CHECK (calculation_type IN ('PERCENTAGE', 'FIXED_AMOUNT')),
  CONSTRAINT chk_deduction_applies_to CHECK (applies_to IN ('ALL', 'SPECIFIC'))
);

CREATE INDEX idx_payroll_deductions_is_active ON payroll_deductions(is_active);
CREATE INDEX idx_payroll_deductions_is_severance ON payroll_deductions(is_severance);

-- Employee Deductions table (for specific employee deductions)
CREATE TABLE employee_deductions (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  employee_id UUID NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
  deduction_id UUID NOT NULL REFERENCES payroll_deductions(id) ON DELETE CASCADE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(employee_id, deduction_id)
);

CREATE INDEX idx_employee_deductions_employee ON employee_deductions(employee_id);
CREATE INDEX idx_employee_deductions_deduction ON employee_deductions(deduction_id);

-- Severance Balances table
CREATE TABLE severance_balances (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  employee_id UUID NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
  total_balance DECIMAL(15, 2) DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(employee_id)
);

CREATE INDEX idx_severance_balances_employee ON severance_balances(employee_id);

-- ============================================================================
-- Leave Management Tables
-- ============================================================================

-- Leave Requests table
CREATE TABLE leave_requests (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  employee_id UUID NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
  leave_type VARCHAR(20) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  number_of_days INTEGER NOT NULL,
  reason TEXT,
  status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
  approver_id UUID REFERENCES users(id) ON DELETE SET NULL,
  approved_at TIMESTAMP,
  rejection_reason TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_leave_type CHECK (leave_type IN ('ANNUAL', 'SICK', 'MATERNITY', 'PATERNITY', 'UNPAID')),
  CONSTRAINT chk_leave_status CHECK (status IN ('PENDING', 'APPROVED', 'REJECTED', 'CANCELLED')),
  CONSTRAINT chk_leave_dates CHECK (end_date >= start_date),
  CONSTRAINT chk_leave_days CHECK (number_of_days > 0)
);

CREATE INDEX idx_leave_requests_employee ON leave_requests(employee_id);
CREATE INDEX idx_leave_requests_status ON leave_requests(status);
CREATE INDEX idx_leave_requests_dates ON leave_requests(start_date, end_date);
CREATE INDEX idx_leave_requests_approver ON leave_requests(approver_id);

-- Leave Balances table
CREATE TABLE leave_balances (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  employee_id UUID NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
  leave_type VARCHAR(20) NOT NULL,
  fiscal_year_id UUID NOT NULL REFERENCES fiscal_years(id) ON DELETE CASCADE,
  total_days INTEGER NOT NULL DEFAULT 0,
  used_days INTEGER NOT NULL DEFAULT 0,
  remaining_days INTEGER NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_leave_balance_type CHECK (leave_type IN ('ANNUAL', 'SICK', 'MATERNITY', 'PATERNITY', 'UNPAID')),
  CONSTRAINT chk_leave_balance_days CHECK (total_days >= 0 AND used_days >= 0 AND remaining_days >= 0),
  UNIQUE(employee_id, leave_type, fiscal_year_id)
);

CREATE INDEX idx_leave_balances_employee ON leave_balances(employee_id);
CREATE INDEX idx_leave_balances_fiscal_year ON leave_balances(fiscal_year_id);

-- ============================================================================
-- Audit and System Tables
-- ============================================================================

-- Audit Logs table
CREATE TABLE audit_logs (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  user_id UUID REFERENCES users(id) ON DELETE SET NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(100) NOT NULL,
  entity_id UUID,
  old_values JSONB,
  new_values JSONB,
  ip_address VARCHAR(45),
  user_agent TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_audit_logs_user ON audit_logs(user_id);
CREATE INDEX idx_audit_logs_entity ON audit_logs(entity_type, entity_id);
CREATE INDEX idx_audit_logs_created_at ON audit_logs(created_at);
CREATE INDEX idx_audit_logs_action ON audit_logs(action);

-- ============================================================================
-- Foreign Key Constraints (Additional)
-- ============================================================================

-- Add foreign key from users to employees (circular reference handled)
ALTER TABLE users ADD CONSTRAINT fk_users_employee 
  FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE SET NULL;

-- Add foreign key from fiscal_years to users (closed_by)
ALTER TABLE fiscal_years ADD CONSTRAINT fk_fiscal_years_closed_by 
  FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE SET NULL;

-- ============================================================================
-- Triggers for updated_at timestamps
-- ============================================================================

CREATE OR REPLACE FUNCTION update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
  NEW.updated_at = CURRENT_TIMESTAMP;
  RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- Apply triggers to all tables with updated_at
CREATE TRIGGER update_locations_updated_at BEFORE UPDATE ON locations
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_fiscal_years_updated_at BEFORE UPDATE ON fiscal_years
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_users_updated_at BEFORE UPDATE ON users
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_ledgers_updated_at BEFORE UPDATE ON ledgers
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_ledger_accounts_updated_at BEFORE UPDATE ON ledger_accounts
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_transactions_updated_at BEFORE UPDATE ON transactions
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_assets_updated_at BEFORE UPDATE ON assets
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_employees_updated_at BEFORE UPDATE ON employees
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_payroll_runs_updated_at BEFORE UPDATE ON payroll_runs
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_payroll_deductions_updated_at BEFORE UPDATE ON payroll_deductions
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_severance_balances_updated_at BEFORE UPDATE ON severance_balances
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_leave_requests_updated_at BEFORE UPDATE ON leave_requests
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();

CREATE TRIGGER update_leave_balances_updated_at BEFORE UPDATE ON leave_balances
  FOR EACH ROW EXECUTE FUNCTION update_updated_at_column();
