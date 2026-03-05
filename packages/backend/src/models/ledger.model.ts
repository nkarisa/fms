/**
 * Ledger Model
 * 
 * Database model for ledger operations
 */

import { Pool } from 'pg';
import { Ledger, LedgerType, CreateLedgerDTO, UpdateLedgerDTO } from '../types/ledger.types';

export class LedgerModel {
  constructor(private pool: Pool) {}

  /**
   * Create a new ledger
   */
  async create(data: CreateLedgerDTO): Promise<Ledger> {
    const query = `
      INSERT INTO ledgers (id, name, type, description)
      VALUES (uuid_generate_v4(), $1, $2, $3)
      RETURNING 
        id, 
        name, 
        type, 
        description, 
        is_active as "isActive",
        created_at as "createdAt",
        updated_at as "updatedAt"
    `;
    
    const result = await this.pool.query(query, [
      data.name,
      data.type,
      data.description
    ]);
    
    return result.rows[0];
  }

  /**
   * Find ledger by ID
   */
  async findById(id: string): Promise<Ledger | null> {
    const query = `
      SELECT 
        id, 
        name, 
        type, 
        description, 
        is_active as "isActive",
        created_at as "createdAt",
        updated_at as "updatedAt"
      FROM ledgers
      WHERE id = $1
    `;
    
    const result = await this.pool.query(query, [id]);
    return result.rows[0] || null;
  }

  /**
   * Find all ledgers
   */
  async findAll(): Promise<Ledger[]> {
    const query = `
      SELECT 
        id, 
        name, 
        type, 
        description, 
        is_active as "isActive",
        created_at as "createdAt",
        updated_at as "updatedAt"
      FROM ledgers
      ORDER BY name
    `;
    
    const result = await this.pool.query(query);
    return result.rows;
  }

  /**
   * Find ledgers by type
   */
  async findByType(type: LedgerType): Promise<Ledger[]> {
    const query = `
      SELECT 
        id, 
        name, 
        type, 
        description, 
        is_active as "isActive",
        created_at as "createdAt",
        updated_at as "updatedAt"
      FROM ledgers
      WHERE type = $1
      ORDER BY name
    `;
    
    const result = await this.pool.query(query, [type]);
    return result.rows;
  }

  /**
   * Update a ledger
   */
  async update(id: string, data: UpdateLedgerDTO): Promise<Ledger | null> {
    const updates: string[] = [];
    const values: any[] = [];
    let paramCount = 1;

    if (data.name !== undefined) {
      updates.push(`name = $${paramCount++}`);
      values.push(data.name);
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
      UPDATE ledgers
      SET ${updates.join(', ')}
      WHERE id = $${paramCount}
      RETURNING 
        id, 
        name, 
        type, 
        description, 
        is_active as "isActive",
        created_at as "createdAt",
        updated_at as "updatedAt"
    `;

    const result = await this.pool.query(query, values);
    return result.rows[0] || null;
  }

  /**
   * Delete a ledger
   */
  async delete(id: string): Promise<boolean> {
    const query = 'DELETE FROM ledgers WHERE id = $1';
    const result = await this.pool.query(query, [id]);
    return result.rowCount !== null && result.rowCount > 0;
  }
}
