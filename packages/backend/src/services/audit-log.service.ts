/**
 * Audit Log Service
 * 
 * Business logic for audit logging
 * 
 * Requirements:
 * - 2.5: Maintain a complete audit trail of all Transaction modifications
 * - 12.5: Log all user actions for audit purposes
 */

import { Pool } from 'pg';
import { AuditLogModel } from '../models/audit-log.model';
import { AuditLog, CreateAuditLogDTO, AuditLogQueryFilters } from '../types/audit-log.types';

export class AuditLogService {
  private auditLogModel: AuditLogModel;

  constructor(pool: Pool) {
    this.auditLogModel = new AuditLogModel(pool);
  }

  /**
   * Log a user action
   * 
   * @param data - Audit log data
   * @returns Created audit log entry
   */
  async logAction(data: CreateAuditLogDTO): Promise<AuditLog> {
    return this.auditLogModel.create(data);
  }

  /**
   * Log a transaction creation
   */
  async logTransactionCreate(
    userId: string,
    transactionId: string,
    transactionData: any,
    ipAddress?: string,
    userAgent?: string
  ): Promise<AuditLog> {
    return this.logAction({
      userId,
      action: 'CREATE',
      entityType: 'TRANSACTION',
      entityId: transactionId,
      newValues: transactionData,
      ipAddress,
      userAgent
    });
  }

  /**
   * Log a transaction update
   */
  async logTransactionUpdate(
    userId: string,
    transactionId: string,
    oldValues: any,
    newValues: any,
    ipAddress?: string,
    userAgent?: string
  ): Promise<AuditLog> {
    return this.logAction({
      userId,
      action: 'UPDATE',
      entityType: 'TRANSACTION',
      entityId: transactionId,
      oldValues,
      newValues,
      ipAddress,
      userAgent
    });
  }

  /**
   * Log a transaction deletion
   */
  async logTransactionDelete(
    userId: string,
    transactionId: string,
    transactionData: any,
    ipAddress?: string,
    userAgent?: string
  ): Promise<AuditLog> {
    return this.logAction({
      userId,
      action: 'DELETE',
      entityType: 'TRANSACTION',
      entityId: transactionId,
      oldValues: transactionData,
      ipAddress,
      userAgent
    });
  }

  /**
   * Get audit trail for a specific entity
   */
  async getEntityAuditTrail(entityType: string, entityId: string): Promise<AuditLog[]> {
    return this.auditLogModel.findByEntity(entityType, entityId);
  }

  /**
   * Get audit logs for a user
   */
  async getUserAuditLogs(userId: string): Promise<AuditLog[]> {
    return this.auditLogModel.findByUser(userId);
  }

  /**
   * Query audit logs with filters
   */
  async queryAuditLogs(filters?: AuditLogQueryFilters): Promise<AuditLog[]> {
    return this.auditLogModel.findAll(filters);
  }
}
