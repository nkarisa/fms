/**
 * Transaction Service
 * 
 * Business logic for transaction management with validation
 */

import { Pool } from 'pg';
import { TransactionModel } from '../models/transaction.model';
import { 
  Transaction, 
  CreateTransactionDTO, 
  UpdateTransactionDTO,
  TransactionQueryFilters,
  TransactionValidationResult 
} from '../types/transaction.types';
import { AuditLogService } from './audit-log.service';

export class TransactionService {
  private transactionModel: TransactionModel;
  private auditLogService: AuditLogService;

  constructor(private pool: Pool) {
    this.transactionModel = new TransactionModel(pool);
    this.auditLogService = new AuditLogService(pool);
  }

  /**
   * Create a new transaction with validation
   * 
   * Validates:
   * - Required fields (date, amount, description, ledgerAccountId, locationId, fiscalYearId)
   * - Positive amount (Requirement 13.1)
   * - Ledger account assignment (Requirement 2.2)
   * - Fiscal year is current (Requirement 2.4)
   * 
   * Logs audit trail (Requirement 2.5, 12.5)
   */
  async create(data: CreateTransactionDTO, ipAddress?: string, userAgent?: string): Promise<Transaction> {
    // Validate transaction data
    const validation = await this.validateTransaction(data);
    if (!validation.isValid) {
      throw new Error(`Transaction validation failed: ${validation.errors.join(', ')}`);
    }

    // Verify ledger account exists
    await this.verifyLedgerAccountExists(data.ledgerAccountId);

    // Verify location exists
    await this.verifyLocationExists(data.locationId);

    // Verify fiscal year exists and is not closed
    await this.verifyFiscalYearOpen(data.fiscalYearId);

    // Create transaction
    const transaction = await this.transactionModel.create(data);

    // Log audit trail
    await this.auditLogService.logTransactionCreate(
      data.createdBy,
      transaction.id,
      transaction,
      ipAddress,
      userAgent
    );

    return transaction;
  }

  /**
   * Update a transaction with validation
   * 
   * Validates:
   * - Transaction exists
   * - Fiscal year is current (Requirement 2.4)
   * - Amount is positive if provided
   * - Required fields remain populated
   * 
   * Logs audit trail (Requirement 2.5, 12.5)
   */
  async update(id: string, data: UpdateTransactionDTO, userId: string, ipAddress?: string, userAgent?: string): Promise<Transaction> {
    // Get existing transaction
    const existing = await this.transactionModel.findById(id);
    if (!existing) {
      throw new Error('Transaction not found');
    }

    // Validate update data first (before checking fiscal year)
    const validation = this.validateUpdateData(data);
    if (!validation.isValid) {
      throw new Error(`Transaction update validation failed: ${validation.errors.join(', ')}`);
    }

    // Verify fiscal year is current (can only edit transactions in current fiscal year)
    await this.verifyFiscalYearCurrent(existing.fiscalYearId);

    // Verify ledger account exists if being updated
    if (data.ledgerAccountId) {
      await this.verifyLedgerAccountExists(data.ledgerAccountId);
    }

    // Verify location exists if being updated
    if (data.locationId) {
      await this.verifyLocationExists(data.locationId);
    }

    // Update transaction
    const updated = await this.transactionModel.update(id, data);
    if (!updated) {
      throw new Error('Failed to update transaction');
    }

    // Log audit trail with old and new values
    await this.auditLogService.logTransactionUpdate(
      userId,
      id,
      existing,
      updated,
      ipAddress,
      userAgent
    );

    return updated;
  }

  /**
   * Delete a transaction
   * 
   * Validates:
   * - Transaction exists
   * - Fiscal year is current
   * 
   * Logs audit trail (Requirement 2.5, 12.5)
   */
  async delete(id: string, userId: string, ipAddress?: string, userAgent?: string): Promise<void> {
    // Get existing transaction
    const existing = await this.transactionModel.findById(id);
    if (!existing) {
      throw new Error('Transaction not found');
    }

    // Verify fiscal year is current
    await this.verifyFiscalYearCurrent(existing.fiscalYearId);

    // Delete transaction
    const deleted = await this.transactionModel.delete(id);
    if (!deleted) {
      throw new Error('Failed to delete transaction');
    }

    // Log audit trail
    await this.auditLogService.logTransactionDelete(
      userId,
      id,
      existing,
      ipAddress,
      userAgent
    );
  }

  /**
   * Get transaction by ID
   */
  async getById(id: string): Promise<Transaction> {
    const transaction = await this.transactionModel.findById(id);
    if (!transaction) {
      throw new Error('Transaction not found');
    }
    return transaction;
  }

  /**
   * Query transactions with filters
   */
  async query(filters?: TransactionQueryFilters): Promise<Transaction[]> {
    return this.transactionModel.findAll(filters);
  }

  /**
   * Get transactions by location
   */
  async getByLocation(locationId: string): Promise<Transaction[]> {
    return this.transactionModel.findByLocation(locationId);
  }

  /**
   * Get transactions by date range
   */
  async getByDateRange(startDate: Date, endDate: Date): Promise<Transaction[]> {
    return this.transactionModel.findByDateRange(startDate, endDate);
  }

  /**
   * Get audit trail for a transaction
   * 
   * Requirement 2.5: Maintain a complete audit trail of all Transaction modifications
   */
  async getAuditTrail(transactionId: string): Promise<any[]> {
    return this.auditLogService.getEntityAuditTrail('TRANSACTION', transactionId);
  }

  /**
   * Validate transaction data
   * 
   * Requirements:
   * - 2.1: date, amount, description, ledgerAccountId required
   * - 2.2: ledgerAccountId must be assigned
   * - 13.1: amount must be positive
   * - 13.5: all required fields must be populated
   */
  private validateTransaction(data: CreateTransactionDTO): TransactionValidationResult {
    const errors: string[] = [];

    // Required fields validation (Requirement 13.5)
    if (!data.date) {
      errors.push('Date is required');
    }
    if (data.amount === undefined || data.amount === null) {
      errors.push('Amount is required');
    }
    if (!data.description || data.description.trim() === '') {
      errors.push('Description is required');
    }
    if (!data.ledgerAccountId || data.ledgerAccountId.trim() === '') {
      errors.push('Ledger account is required');
    }
    if (!data.locationId || data.locationId.trim() === '') {
      errors.push('Location is required');
    }
    if (!data.fiscalYearId || data.fiscalYearId.trim() === '') {
      errors.push('Fiscal year is required');
    }
    if (!data.createdBy || data.createdBy.trim() === '') {
      errors.push('Created by user is required');
    }

    // Positive amount validation (Requirement 13.1)
    if (data.amount !== undefined && data.amount !== null && data.amount <= 0) {
      errors.push('Amount must be positive');
    }

    return {
      isValid: errors.length === 0,
      errors
    };
  }

  /**
   * Validate update data
   */
  private validateUpdateData(data: UpdateTransactionDTO): TransactionValidationResult {
    const errors: string[] = [];

    // If amount is being updated, it must be positive
    if (data.amount !== undefined && data.amount !== null && data.amount <= 0) {
      errors.push('Amount must be positive');
    }

    // If description is being updated, it must not be empty
    if (data.description !== undefined && data.description.trim() === '') {
      errors.push('Description cannot be empty');
    }

    // If ledgerAccountId is being updated, it must not be empty
    if (data.ledgerAccountId !== undefined && data.ledgerAccountId.trim() === '') {
      errors.push('Ledger account cannot be empty');
    }

    // If locationId is being updated, it must not be empty
    if (data.locationId !== undefined && data.locationId.trim() === '') {
      errors.push('Location cannot be empty');
    }

    return {
      isValid: errors.length === 0,
      errors
    };
  }

  /**
   * Verify ledger account exists
   */
  private async verifyLedgerAccountExists(ledgerAccountId: string): Promise<void> {
    const query = 'SELECT id FROM ledger_accounts WHERE id = $1';
    const result = await this.pool.query(query, [ledgerAccountId]);
    
    if (result.rows.length === 0) {
      throw new Error('Ledger account not found');
    }
  }

  /**
   * Verify location exists
   */
  private async verifyLocationExists(locationId: string): Promise<void> {
    const query = 'SELECT id FROM locations WHERE id = $1';
    const result = await this.pool.query(query, [locationId]);
    
    if (result.rows.length === 0) {
      throw new Error('Location not found');
    }
  }

  /**
   * Verify fiscal year exists and is not closed
   */
  private async verifyFiscalYearOpen(fiscalYearId: string): Promise<void> {
    const query = 'SELECT id, is_closed FROM fiscal_years WHERE id = $1';
    const result = await this.pool.query(query, [fiscalYearId]);
    
    if (result.rows.length === 0) {
      throw new Error('Fiscal year not found');
    }

    if (result.rows[0].is_closed) {
      throw new Error('Cannot create transaction in closed fiscal year');
    }
  }

  /**
   * Verify fiscal year is current (for edit operations)
   * 
   * Requirement 2.4: Allow editing of Transactions within the current Fiscal_Year
   */
  private async verifyFiscalYearCurrent(fiscalYearId: string): Promise<void> {
    const query = `
      SELECT id, is_closed, start_date, end_date
      FROM fiscal_years
      WHERE id = $1
    `;
    const result = await this.pool.query(query, [fiscalYearId]);
    
    if (result.rows.length === 0) {
      throw new Error('Fiscal year not found');
    }

    const fiscalYear = result.rows[0];
    
    // Check if fiscal year is closed
    if (fiscalYear.is_closed) {
      throw new Error('Cannot edit transaction in closed fiscal year');
    }

    // Check if fiscal year is current (contains today's date)
    const today = new Date();
    const startDate = new Date(fiscalYear.start_date);
    const endDate = new Date(fiscalYear.end_date);

    if (today < startDate || today > endDate) {
      throw new Error('Can only edit transactions in the current fiscal year');
    }
  }
}
