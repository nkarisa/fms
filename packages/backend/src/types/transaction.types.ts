/**
 * Transaction Types
 * 
 * Type definitions for financial transactions in the Financial Management System.
 */

/**
 * Transaction entity representing a financial transaction
 */
export interface Transaction {
  id: string;
  date: Date;
  amount: number;
  description: string;
  ledgerAccountId: string;
  locationId: string;
  fiscalYearId: string;
  createdBy: string;
  createdAt: Date;
  updatedAt: Date;
}

/**
 * DTO for creating a new transaction
 */
export interface CreateTransactionDTO {
  date: Date;
  amount: number;
  description: string;
  ledgerAccountId: string;
  locationId: string;
  fiscalYearId: string;
  createdBy: string;
}

/**
 * DTO for updating an existing transaction
 */
export interface UpdateTransactionDTO {
  date?: Date;
  amount?: number;
  description?: string;
  ledgerAccountId?: string;
  locationId?: string;
}

/**
 * Query filters for transactions
 */
export interface TransactionQueryFilters {
  locationId?: string;
  fiscalYearId?: string;
  ledgerAccountId?: string;
  startDate?: Date;
  endDate?: Date;
}

/**
 * Validation result for transaction operations
 */
export interface TransactionValidationResult {
  isValid: boolean;
  errors: string[];
}
