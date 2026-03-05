/**
 * Ledger Types
 * 
 * Type definitions for ledgers and ledger accounts in the Financial Management System.
 */

/**
 * Ledger type enumeration
 * Represents the different categories of ledgers in the accounting system
 */
export enum LedgerType {
  CASH = 'CASH',
  BANK = 'BANK',
  PREPAYMENTS = 'PREPAYMENTS',
  RECEIVABLES = 'RECEIVABLES',
  PAYABLES = 'PAYABLES',
  DEPRECIATION = 'DEPRECIATION',
  REVENUE = 'REVENUE',
  EXPENSES = 'EXPENSES',
  ASSETS = 'ASSETS',
  LIABILITIES = 'LIABILITIES',
  EQUITY = 'EQUITY'
}

/**
 * Ledger entity representing a category of financial accounts
 */
export interface Ledger {
  id: string;
  name: string;
  type: LedgerType;
  description: string;
  isActive: boolean;
  createdAt: Date;
  updatedAt: Date;
}

/**
 * LedgerAccount entity representing a specific account within a ledger category
 */
export interface LedgerAccount {
  id: string;
  ledgerId: string;
  accountCode: string;
  accountName: string;
  description: string;
  isActive: boolean;
  createdAt: Date;
  updatedAt: Date;
}

/**
 * DTO for creating a new ledger
 */
export interface CreateLedgerDTO {
  name: string;
  type: LedgerType;
  description: string;
}

/**
 * DTO for updating an existing ledger
 */
export interface UpdateLedgerDTO {
  name?: string;
  description?: string;
  isActive?: boolean;
}

/**
 * DTO for creating a new ledger account
 */
export interface CreateLedgerAccountDTO {
  ledgerId: string;
  accountCode: string;
  accountName: string;
  description: string;
}

/**
 * DTO for updating an existing ledger account
 */
export interface UpdateLedgerAccountDTO {
  accountName?: string;
  description?: string;
  isActive?: boolean;
}

/**
 * Validation result for ledger operations
 */
export interface LedgerValidationResult {
  isValid: boolean;
  errors: string[];
}
