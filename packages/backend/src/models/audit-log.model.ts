/**
 * Audit Log Model
 * 
 * Database operations for audit logs
 */

import { Pool } from 'pg';
import { AuditLog, CreateAuditLogDTO, AuditLogQueryFilters } from '../types/audit-log.types';

export class AuditLogModel {
  constructor(private pool: Pool) {}

  /**
   * Create a new audit log entry
   */
  async create(data: CreateAuditLogDTO): Promise<AuditLog> {
    const query = `
      INSERT INTO audit_logs (
        user_id, action, entity_type, entity_id,
        old_values, new_values, ip_address, user_agent
      )
      VALUES ($1, $2, $3, $4, $5, $6, $7, $8)
      RETURNING *
    `;

    const values = [
      data.userId || null,
      data.action,
      data.entityType,
      data.entityId || null,
      data.oldValues ? JSON.stringify(data.oldValues) : null,
      data.newValues ? JSON.stringify(data.newValues) : null,
      data.ipAddress || null,
      data.userAgent || null
    ];

    const result = await this.pool.query(query, values);
    return this.mapRowToAuditLog(result.rows[0]);
  }

  /**
   * Find audit logs by entity
   */
  async findByEntity(entityType: string, entityId: string): Promise<AuditLog[]> {
    const query = `
      SELECT * FROM audit_logs
      WHERE entity_type = $1 AND entity_id = $2
      ORDER BY created_at DESC
    `;

    const result = await this.pool.query(query, [entityType, entityId]);
    return result.rows.map(row => this.mapRowToAuditLog(row));
  }

  /**
   * Find audit logs by user
   */
  async findByUser(userId: string): Promise<AuditLog[]> {
    const query = `
      SELECT * FROM audit_logs
      WHERE user_id = $1
      ORDER BY created_at DESC
    `;

    const result = await this.pool.query(query, [userId]);
    return result.rows.map(row => this.mapRowToAuditLog(row));
  }

  /**
   * Find all audit logs with optional filters
   */
  async findAll(filters?: AuditLogQueryFilters): Promise<AuditLog[]> {
    let query = 'SELECT * FROM audit_logs WHERE 1=1';
    const values: any[] = [];
    let paramCount = 1;

    if (filters?.userId) {
      query += ` AND user_id = $${paramCount}`;
      values.push(filters.userId);
      paramCount++;
    }

    if (filters?.entityType) {
      query += ` AND entity_type = $${paramCount}`;
      values.push(filters.entityType);
      paramCount++;
    }

    if (filters?.entityId) {
      query += ` AND entity_id = $${paramCount}`;
      values.push(filters.entityId);
      paramCount++;
    }

    if (filters?.action) {
      query += ` AND action = $${paramCount}`;
      values.push(filters.action);
      paramCount++;
    }

    if (filters?.startDate) {
      query += ` AND created_at >= $${paramCount}`;
      values.push(filters.startDate);
      paramCount++;
    }

    if (filters?.endDate) {
      query += ` AND created_at <= $${paramCount}`;
      values.push(filters.endDate);
      paramCount++;
    }

    query += ' ORDER BY created_at DESC';

    const result = await this.pool.query(query, values);
    return result.rows.map(row => this.mapRowToAuditLog(row));
  }

  /**
   * Map database row to AuditLog entity
   */
  private mapRowToAuditLog(row: any): AuditLog {
    return {
      id: row.id,
      userId: row.user_id,
      action: row.action,
      entityType: row.entity_type,
      entityId: row.entity_id,
      oldValues: row.old_values,
      newValues: row.new_values,
      ipAddress: row.ip_address,
      userAgent: row.user_agent,
      createdAt: row.created_at
    };
  }
}
