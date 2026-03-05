/**
 * LedgerAccount Model
 * 
 * Database model for ledger account operations
 */

import { Pool } from 'pg';
import { LedgerAccount, CreateLedgerAccountDTO, UpdateLedgerAccountDTO } from '../types/ledger.types';

export class LedgerAccountModel {
  constructor(private pool: Pool) {}

  /**
   * Create a new ledger account
   */
  async create(data: CreateLedgerAccountDTO): Promise<LedgerAccount> {
    const query = `
      INSERT INTO ledger_accounts (id, ledger_id, account_code, account_name, description)
      VALUES (uuid_generate_v4(), $1, $2, $3, $4)
      RETURNING 
        id, 
        ledger_id as "ledgerId",
        account_code as "accountCode",
        account_name as "accountName",
        description, 
        is_active as "isActive",
        created_at as "createdAt",
        updated_at as "updatedAt"
    `;
    
    const result = await this.pool.query(query, [
      data.ledgerId,
      data.accountCode,
      data.accountName,
      data.description
    ]);
    
    return result.rows[0];
  }

  /**
   * Find ledger account by ID
   */
  async findById(id: string): Promise<LedgerAccount | null> {
    const query = `
      SELECT 
        id, 
        ledger_id as "ledgerId",
        account_code as "accountCode",
        account_name as "accountName",
        description, 
        is_active as "isActive",
        created_at as "createdAt",
        updated_at as "updatedAt"
      FROM ledger_accounts
      WHERE id = $1
    `;
    
    const result = await this.pool.query(query, [id]);
    return result.rows[0] || null;
  }

  /**
   * Find ledger account by account code
   */
  async findByAccountCode(accountCode: string): Promise<LedgerAccount | null> {
    const query = `
      SELECT 
        id, 
        ledger_id as "ledgerId",
        account_code as "accountCode",
        account_name as "accountName",
        description, 
        is_active as "isActive",
        created_at as "createdAt",
        updated_at as "updatedAt"
      FROM ledger_accounts
      WHERE account_code = $1
    `;
    
    const result = await this.pool.query(query, [accountCode]);
    return result.rows[0] || null;
  }

  /**
   * Find all ledger accounts
   */
  async findAll(): Promise<LedgerAccount[]> {
    const query = `
      SELECT 
        id, 
        ledger_id as "ledgerId",
        account_code as "accountCode",
        account_name as "accountName",
        description, 
        is_active as "isActive",
        created_at as "createdAt",
        updated_at as "updatedAt"
      FROM ledger_accounts
      ORDER BY account_code
    `;
    
    const result = await this.pool.query(query);
    return result.rows;
  }

  /**
   * Find ledger accounts by ledger ID
   */
  async findByLedgerId(ledgerId: string): Promise<LedgerAccount[]> {
    const query = `
      SELECT 
        id, 
        ledger_id as "ledgerId",
        account_code as "accountCode",
        account_name as "accountName",
        description, 
        is_active as "isActive",
        created_at as "createdAt",
        updated_at as "updatedAt"
      FROM ledger_accounts
      WHERE ledger_id = $1
      ORDER BY account_code
    `;
    
    const result = await this.pool.query(query, [ledgerId]);
    return result.rows;
  }

  /**
   * Update a ledger account
   */
  async update(id: string, data: UpdateLedgerAccountDTO): Promise<LedgerAccount | null> {
    const updates: string[] = [];
    const values: any[] = [];
    let paramCount = 1;

    if (data.accountName !== undefined) {
      updates.push(`account_name = $${paramCount++}`);
      values.push(data.accountName);
    }
    if (data.description !== undefined) {
      updates.push(`description = $${paramCount++}`);
      values.push(data.description);
    }
    if (data.isActive !== undefined) {
      updates.push(`is_active = $${paramCount++}`);
      values.push(data.isActive);
    }

    if (updates.length === 0) {
      return this.findById(id);
    }

    values.push(id);
    const query = `
      UPDATE ledger_accounts
      SET ${updates.join(', ')}
      WHERE id = $${paramCount}
      RETURNING 
        id, 
        ledger_id as "ledgerId",
        account_code as "accountCode",
        account_name as "accountName",
        description, 
        is_active as "isActive",
        created_at as "createdAt",
        updated_at as "updatedAt"
    `;

    const result = await this.pool.query(query, values);
    return result.rows[0] || null;
  }

  /**
   * Delete a ledger account
   */
  async delete(id: string): Promise<boolean> {
    const query = 'DELETE FROM ledger_accounts WHERE id = $1';
    const result = await this.pool.query(query, [id]);
    return result.rowCount !== null && result.rowCount > 0;
  }

  /**
   * Check if a ledger account has associated transactions
   */
  async hasTransactions(id: string): Promise<boolean> {
    const query = `
      SELECT EXISTS(
        SELECT 1 FROM transactions WHERE ledger_account_id = $1
      ) as has_transactions
    `;
    
    const result = await this.pool.query(query, [id]);
    return result.rows[0].has_transactions;
  }

  /**
   * Calculate the balance of a ledger account by summing all transaction amounts
   * Implements Requirement 3.4
   */
  async calculateBalance(id: string): Promise<number> {
    const query = `
      SELECT COALESCE(SUM(amount), 0) as balance
      FROM transactions
      WHERE ledger_account_id = $1
    `;
    
    const result = await this.pool.query(query, [id]);
    return parseFloat(result.rows[0].balance);
  }
}
