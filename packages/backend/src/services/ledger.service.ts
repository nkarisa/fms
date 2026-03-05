/**
 * Ledger Service
 * 
 * Business logic for ledger and ledger account operations
 */

import { Pool } from 'pg';
import { LedgerModel } from '../models/ledger.model';
import { LedgerAccountModel } from '../models/ledger-account.model';
import {
  Ledger,
  LedgerAccount,
  LedgerType,
  CreateLedgerDTO,
  UpdateLedgerDTO,
  CreateLedgerAccountDTO,
  UpdateLedgerAccountDTO,
  LedgerValidationResult
} from '../types/ledger.types';

export class LedgerService {
  private ledgerModel: LedgerModel;
  private ledgerAccountModel: LedgerAccountModel;

  constructor(pool: Pool) {
    this.ledgerModel = new LedgerModel(pool);
    this.ledgerAccountModel = new LedgerAccountModel(pool);
  }

  // ==================== Ledger Operations ====================

  /**
   * Create a new ledger
   */
  async createLedger(data: CreateLedgerDTO): Promise<Ledger> {
    const validation = this.validateLedger(data);
    if (!validation.isValid) {
      throw new Error(`Validation failed: ${validation.errors.join(', ')}`);
    }

    return this.ledgerModel.create(data);
  }

  /**
   * Get ledger by ID
   */
  async getLedgerById(id: string): Promise<Ledger | null> {
    return this.ledgerModel.findById(id);
  }

  /**
   * Get all ledgers
   */
  async getAllLedgers(): Promise<Ledger[]> {
    return this.ledgerModel.findAll();
  }

  /**
   * Get ledgers by type
   */
  async getLedgersByType(type: LedgerType): Promise<Ledger[]> {
    return this.ledgerModel.findByType(type);
  }

  /**
   * Update a ledger
   */
  async updateLedger(id: string, data: UpdateLedgerDTO): Promise<Ledger> {
    const existing = await this.ledgerModel.findById(id);
    if (!existing) {
      throw new Error(`Ledger with ID ${id} not found`);
    }

    const updated = await this.ledgerModel.update(id, data);
    if (!updated) {
      throw new Error(`Failed to update ledger with ID ${id}`);
    }

    return updated;
  }

  /**
   * Delete a ledger
   */
  async deleteLedger(id: string): Promise<void> {
    const existing = await this.ledgerModel.findById(id);
    if (!existing) {
      throw new Error(`Ledger with ID ${id} not found`);
    }

    // Check if ledger has accounts
    const accounts = await this.ledgerAccountModel.findByLedgerId(id);
    if (accounts.length > 0) {
      throw new Error(`Cannot delete ledger with existing accounts`);
    }

    const deleted = await this.ledgerModel.delete(id);
    if (!deleted) {
      throw new Error(`Failed to delete ledger with ID ${id}`);
    }
  }

  /**
   * Validate ledger data
   */
  private validateLedger(data: CreateLedgerDTO): LedgerValidationResult {
    const errors: string[] = [];

    if (!data.name || data.name.trim().length === 0) {
      errors.push('Ledger name is required');
    }

    if (!data.type) {
      errors.push('Ledger type is required');
    } else if (!Object.values(LedgerType).includes(data.type)) {
      errors.push('Invalid ledger type');
    }

    return {
      isValid: errors.length === 0,
      errors
    };
  }

  // ==================== Ledger Account Operations ====================

  /**
   * Create a new ledger account
   */
  async createLedgerAccount(data: CreateLedgerAccountDTO): Promise<LedgerAccount> {
    const validation = await this.validateLedgerAccount(data);
    if (!validation.isValid) {
      throw new Error(`Validation failed: ${validation.errors.join(', ')}`);
    }

    return this.ledgerAccountModel.create(data);
  }

  /**
   * Get ledger account by ID
   */
  async getLedgerAccountById(id: string): Promise<LedgerAccount | null> {
    return this.ledgerAccountModel.findById(id);
  }

  /**
   * Get ledger account by account code
   */
  async getLedgerAccountByCode(accountCode: string): Promise<LedgerAccount | null> {
    return this.ledgerAccountModel.findByAccountCode(accountCode);
  }

  /**
   * Get all ledger accounts
   */
  async getAllLedgerAccounts(): Promise<LedgerAccount[]> {
    return this.ledgerAccountModel.findAll();
  }

  /**
   * Get ledger accounts by ledger ID
   */
  async getLedgerAccountsByLedgerId(ledgerId: string): Promise<LedgerAccount[]> {
    return this.ledgerAccountModel.findByLedgerId(ledgerId);
  }

  /**
   * Update a ledger account
   */
  async updateLedgerAccount(id: string, data: UpdateLedgerAccountDTO): Promise<LedgerAccount> {
    const existing = await this.ledgerAccountModel.findById(id);
    if (!existing) {
      throw new Error(`Ledger account with ID ${id} not found`);
    }

    const updated = await this.ledgerAccountModel.update(id, data);
    if (!updated) {
      throw new Error(`Failed to update ledger account with ID ${id}`);
    }

    return updated;
  }

  /**
   * Delete a ledger account
   */
  async deleteLedgerAccount(id: string): Promise<void> {
    const existing = await this.ledgerAccountModel.findById(id);
    if (!existing) {
      throw new Error(`Ledger account with ID ${id} not found`);
    }

    // Check if account has transactions (Requirement 3.5)
    const hasTransactions = await this.ledgerAccountModel.hasTransactions(id);
    if (hasTransactions) {
      throw new Error(`Cannot delete ledger account with existing transactions`);
    }

    const deleted = await this.ledgerAccountModel.delete(id);
    if (!deleted) {
      throw new Error(`Failed to delete ledger account with ID ${id}`);
    }
  }

  /**
   * Validate ledger account data
   * Implements Requirements 3.2 and 13.3 - unique account code validation
   */
  private async validateLedgerAccount(data: CreateLedgerAccountDTO): Promise<LedgerValidationResult> {
    const errors: string[] = [];

    // Required field validation (Requirement 13.5)
    if (!data.ledgerId || data.ledgerId.trim().length === 0) {
      errors.push('Ledger ID is required');
      // Return early if ledger ID is missing to avoid database calls
      return {
        isValid: false,
        errors
      };
    }

    if (!data.accountCode || data.accountCode.trim().length === 0) {
      errors.push('Account code is required');
    }

    if (!data.accountName || data.accountName.trim().length === 0) {
      errors.push('Account name is required');
    }

    // Return early if basic validation fails
    if (errors.length > 0) {
      return {
        isValid: false,
        errors
      };
    }

    // Verify ledger exists
    const ledger = await this.ledgerModel.findById(data.ledgerId);
    if (!ledger) {
      errors.push('Invalid ledger ID');
    }

    // Check for duplicate account code (Requirements 3.2, 13.3)
    const existing = await this.ledgerAccountModel.findByAccountCode(data.accountCode);
    if (existing) {
      errors.push('Account code must be unique');
    }

    return {
      isValid: errors.length === 0,
      errors
    };
  }

  /**
   * Calculate the balance of a ledger account
   * Implements Requirement 3.4 - compute balance from all associated transactions
   */
  async calculateAccountBalance(accountId: string): Promise<number> {
    const account = await this.ledgerAccountModel.findById(accountId);
    if (!account) {
      throw new Error(`Ledger account with ID ${accountId} not found`);
    }

    const balance = await this.ledgerAccountModel.calculateBalance(accountId);
    return balance;
  }

  /**
   * Check if a ledger account can be deleted
   * Implements Requirement 3.5
   */
  async canDeleteAccount(accountId: string): Promise<boolean> {
    const hasTransactions = await this.ledgerAccountModel.hasTransactions(accountId);
    return !hasTransactions;
  }
}
