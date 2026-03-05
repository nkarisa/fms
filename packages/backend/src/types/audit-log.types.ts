/**
 * Audit Log Types
 * 
 * Type definitions for audit logging in the Financial Management System.
 */

/**
 * Audit log entity representing a logged action
 */
export interface AuditLog {
  id: string;
  userId: string | null;
  action: string;
  entityType: string;
  entityId: string | null;
  oldValues: Record<string, any> | null;
  newValues: Record<string, any> | null;
  ipAddress: string | null;
  userAgent: string | null;
  createdAt: Date;
}

/**
 * DTO for creating an audit log entry
 */
export interface CreateAuditLogDTO {
  userId: string | null;
  action: string;
  entityType: string;
  entityId?: string | null;
  oldValues?: Record<string, any> | null;
  newValues?: Record<string, any> | null;
  ipAddress?: string | null;
  userAgent?: string | null;
}

/**
 * Query filters for audit logs
 */
export interface AuditLogQueryFilters {
  userId?: string;
  entityType?: string;
  entityId?: string;
  action?: string;
  startDate?: Date;
  endDate?: Date;
}
