/**
 * Transaction Model
 * 
 * Database model for transaction operations
 */

import { Pool } from 'pg';
import { 
  Transaction, 
  CreateTransactionDTO, 
  UpdateTransactionDTO,
  TransactionQueryFilters 
} from '../types/transaction.types';

export class TransactionModel {
  constructor(private pool: Pool) {}

  /**
   * Create a new transaction
   */
  async create(data: CreateTransactionDTO): Promise<Transaction> {
    const query = `
      INSERT INTO transactions (
        id, 
        date, 
        amount, 
        description, 
        ledger_account_id, 
        location_id, 
        fiscal_year_id, 
        created_by
      )
      VALUES (uuid_generate_v4(), $1, $2, $3, $4, $5, $6, $7)
      RETURNING 
        id, 
        date,
        amount,
        description,
        ledger_account_id as "ledgerAccountId",
        location_id as "locationId",
        fiscal_year_id as "fiscalYearId",
        created_by as "createdBy",
        created_at as "createdAt",
        updated_at as "updatedAt"
    `;
    
    const result = await this.pool.query(query, [
      data.date,
      data.amount,
      data.description,
      data.ledgerAccountId,
      data.locationId,
      data.fiscalYearId,
      data.createdBy
    ]);
    
    return result.rows[0];
  }

  /**
   * Find transaction by ID
   */
  async findById(id: string): Promise<Transaction | null> {
    const query = `
      SELECT 
        id, 
        date,
        amount,
        description,
        ledger_account_id as "ledgerAccountId",
        location_id as "locationId",
        fiscal_year_id as "fiscalYearId",
        created_by as "createdBy",
        created_at as "createdAt",
        updated_at as "updatedAt"
      FROM transactions
      WHERE id = $1
    `;
    
    const result = await this.pool.query(query, [id]);
    return result.rows[0] || null;
  }

  /**
   * Find all transactions with optional filters
   */
  async findAll(filters?: TransactionQueryFilters): Promise<Transaction[]> {
    let query = `
      SELECT 
        id, 
        date,
        amount,
        description,
        ledger_account_id as "ledgerAccountId",
        location_id as "locationId",
        fiscal_year_id as "fiscalYearId",
        created_by as "createdBy",
        created_at as "createdAt",
        updated_at as "updatedAt"
      FROM transactions
      WHERE 1=1
    `;
    
    const values: any[] = [];
    let paramCount = 1;

    if (filters?.locationId) {
      query += ` AND location_id = $${paramCount++}`;
      values.push(filters.locationId);
    }

    if (filters?.fiscalYearId) {
      query += ` AND fiscal_year_id = $${paramCount++}`;
      values.push(filters.fiscalYearId);
    }

    if (filters?.ledgerAccountId) {
      query += ` AND ledger_account_id = $${paramCount++}`;
      values.push(filters.ledgerAccountId);
    }

    if (filters?.startDate) {
      query += ` AND date >= $${paramCount++}`;
      values.push(filters.startDate);
    }

    if (filters?.endDate) {
      query += ` AND date <= $${paramCount++}`;
      values.push(filters.endDate);
    }

    query += ` ORDER BY date DESC, created_at DESC`;
    
    const result = await this.pool.query(query, values);
    return result.rows;
  }

  /**
   * Update a transaction
   */
  async update(id: string, data: UpdateTransactionDTO): Promise<Transaction | null> {
    const updates: string[] = [];
    const values: any[] = [];
    let paramCount = 1;

    if (data.date !== undefined) {
      updates.push(`date = $${paramCount++}`);
      values.push(data.date);
    }
    if (data.amount !== undefined) {
      updates.push(`amount = $${paramCount++}`);
      values.push(data.amount);
    }
    if (data.description !== undefined) {
      updates.push(`description = $${paramCount++}`);
      values.push(data.description);
    }
    if (data.ledgerAccountId !== undefined) {
      updates.push(`ledger_account_id = $${paramCount++}`);
      values.push(data.ledgerAccountId);
    }
    if (data.locationId !== undefined) {
      updates.push(`location_id = $${paramCount++}`);
      values.push(data.locationId);
    }

    if (updates.length === 0) {
      return this.findById(id);
    }

    updates.push(`updated_at = CURRENT_TIMESTAMP`);
    values.push(id);

    const query = `
      UPDATE transactions
      SET ${updates.join(', ')}
      WHERE id = $${paramCount}
      RETURNING 
        id, 
        date,
        amount,
        description,
        ledger_account_id as "ledgerAccountId",
        location_id as "locationId",
        fiscal_year_id as "fiscalYearId",
        created_by as "createdBy",
        created_at as "createdAt",
        updated_at as "updatedAt"
    `;

    const result = await this.pool.query(query, values);
    return result.rows[0] || null;
  }

  /**
   * Delete a transaction
   */
  async delete(id: string): Promise<boolean> {
    const query = 'DELETE FROM transactions WHERE id = $1';
    const result = await this.pool.query(query, [id]);
    return result.rowCount !== null && result.rowCount > 0;
  }

  /**
   * Find transactions by location
   */
  async findByLocation(locationId: string): Promise<Transaction[]> {
    return this.findAll({ locationId });
  }

  /**
   * Find transactions by date range
   */
  async findByDateRange(startDate: Date, endDate: Date): Promise<Transaction[]> {
    return this.findAll({ startDate, endDate });
  }

  /**
   * Find transactions by ledger account
   */
  async findByLedgerAccount(ledgerAccountId: string): Promise<Transaction[]> {
    return this.findAll({ ledgerAccountId });
  }
}
