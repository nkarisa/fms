/**
 * Audit Log Service Tests
 */

import { Pool } from 'pg';
import { AuditLogService } from './audit-log.service';
import { CreateAuditLogDTO } from '../types/audit-log.types';

// Mock the Pool
jest.mock('pg', () => {
  const mPool = {
    query: jest.fn(),
    connect: jest.fn(),
    end: jest.fn(),
  };
  return { Pool: jest.fn(() => mPool) };
});

describe('AuditLogService', () => {
  let pool: Pool;
  let auditLogService: AuditLogService;
  let mockQuery: jest.Mock;

  beforeEach(() => {
    pool = new Pool();
    mockQuery = pool.query as jest.Mock;
    auditLogService = new AuditLogService(pool);
    jest.clearAllMocks();
  });

  describe('logAction', () => {
    it('should create an audit log entry', async () => {
      const mockAuditLog = {
        id: '123e4567-e89b-12d3-a456-426614174000',
        user_id: 'user-123',
        action: 'CREATE',
        entity_type: 'TRANSACTION',
        entity_id: 'trans-123',
        old_values: null,
        new_values: { amount: 100 },
        ip_address: '192.168.1.1',
        user_agent: 'Mozilla/5.0',
        created_at: new Date()
      };

      mockQuery.mockResolvedValueOnce({ rows: [mockAuditLog] });

      const data: CreateAuditLogDTO = {
        userId: 'user-123',
        action: 'CREATE',
        entityType: 'TRANSACTION',
        entityId: 'trans-123',
        newValues: { amount: 100 },
        ipAddress: '192.168.1.1',
        userAgent: 'Mozilla/5.0'
      };

      const result = await auditLogService.logAction(data);

      expect(mockQuery).toHaveBeenCalledWith(
        expect.stringContaining('INSERT INTO audit_logs'),
        expect.arrayContaining([
          'user-123',
          'CREATE',
          'TRANSACTION',
          'trans-123',
          null,
          JSON.stringify({ amount: 100 }),
          '192.168.1.1',
          'Mozilla/5.0'
        ])
      );

      expect(result).toMatchObject({
        id: mockAuditLog.id,
        userId: mockAuditLog.user_id,
        action: mockAuditLog.action,
        entityType: mockAuditLog.entity_type,
        entityId: mockAuditLog.entity_id
      });
    });

    it('should handle null values correctly', async () => {
      const mockAuditLog = {
        id: '123e4567-e89b-12d3-a456-426614174000',
        user_id: null,
        action: 'DELETE',
        entity_type: 'TRANSACTION',
        entity_id: 'trans-123',
        old_values: { amount: 100 },
        new_values: null,
        ip_address: null,
        user_agent: null,
        created_at: new Date()
      };

      mockQuery.mockResolvedValueOnce({ rows: [mockAuditLog] });

      const data: CreateAuditLogDTO = {
        userId: null,
        action: 'DELETE',
        entityType: 'TRANSACTION',
        entityId: 'trans-123',
        oldValues: { amount: 100 }
      };

      const result = await auditLogService.logAction(data);

      expect(result.userId).toBeNull();
      expect(result.ipAddress).toBeNull();
      expect(result.userAgent).toBeNull();
    });
  });

  describe('logTransactionCreate', () => {
    it('should log transaction creation', async () => {
      const mockAuditLog = {
        id: '123e4567-e89b-12d3-a456-426614174000',
        user_id: 'user-123',
        action: 'CREATE',
        entity_type: 'TRANSACTION',
        entity_id: 'trans-123',
        old_values: null,
        new_values: { amount: 100, description: 'Test' },
        ip_address: '192.168.1.1',
        user_agent: 'Mozilla/5.0',
        created_at: new Date()
      };

      mockQuery.mockResolvedValueOnce({ rows: [mockAuditLog] });

      const transactionData = { amount: 100, description: 'Test' };
      const result = await auditLogService.logTransactionCreate(
        'user-123',
        'trans-123',
        transactionData,
        '192.168.1.1',
        'Mozilla/5.0'
      );

      expect(mockQuery).toHaveBeenCalledWith(
        expect.stringContaining('INSERT INTO audit_logs'),
        expect.arrayContaining([
          'user-123',
          'CREATE',
          'TRANSACTION',
          'trans-123'
        ])
      );

      expect(result.action).toBe('CREATE');
      expect(result.entityType).toBe('TRANSACTION');
    });
  });

  describe('logTransactionUpdate', () => {
    it('should log transaction update with old and new values', async () => {
      const mockAuditLog = {
        id: '123e4567-e89b-12d3-a456-426614174000',
        user_id: 'user-123',
        action: 'UPDATE',
        entity_type: 'TRANSACTION',
        entity_id: 'trans-123',
        old_values: { amount: 100 },
        new_values: { amount: 200 },
        ip_address: '192.168.1.1',
        user_agent: 'Mozilla/5.0',
        created_at: new Date()
      };

      mockQuery.mockResolvedValueOnce({ rows: [mockAuditLog] });

      const oldValues = { amount: 100 };
      const newValues = { amount: 200 };
      const result = await auditLogService.logTransactionUpdate(
        'user-123',
        'trans-123',
        oldValues,
        newValues,
        '192.168.1.1',
        'Mozilla/5.0'
      );

      expect(mockQuery).toHaveBeenCalledWith(
        expect.stringContaining('INSERT INTO audit_logs'),
        expect.arrayContaining([
          'user-123',
          'UPDATE',
          'TRANSACTION',
          'trans-123',
          JSON.stringify(oldValues),
          JSON.stringify(newValues)
        ])
      );

      expect(result.action).toBe('UPDATE');
      expect(result.oldValues).toEqual(oldValues);
      expect(result.newValues).toEqual(newValues);
    });
  });

  describe('logTransactionDelete', () => {
    it('should log transaction deletion', async () => {
      const mockAuditLog = {
        id: '123e4567-e89b-12d3-a456-426614174000',
        user_id: 'user-123',
        action: 'DELETE',
        entity_type: 'TRANSACTION',
        entity_id: 'trans-123',
        old_values: { amount: 100, description: 'Test' },
        new_values: null,
        ip_address: '192.168.1.1',
        user_agent: 'Mozilla/5.0',
        created_at: new Date()
      };

      mockQuery.mockResolvedValueOnce({ rows: [mockAuditLog] });

      const transactionData = { amount: 100, description: 'Test' };
      const result = await auditLogService.logTransactionDelete(
        'user-123',
        'trans-123',
        transactionData,
        '192.168.1.1',
        'Mozilla/5.0'
      );

      expect(mockQuery).toHaveBeenCalledWith(
        expect.stringContaining('INSERT INTO audit_logs'),
        expect.arrayContaining([
          'user-123',
          'DELETE',
          'TRANSACTION',
          'trans-123'
        ])
      );

      expect(result.action).toBe('DELETE');
      expect(result.entityType).toBe('TRANSACTION');
    });
  });

  describe('getEntityAuditTrail', () => {
    it('should retrieve audit trail for an entity', async () => {
      const mockAuditLogs = [
        {
          id: '1',
          user_id: 'user-123',
          action: 'CREATE',
          entity_type: 'TRANSACTION',
          entity_id: 'trans-123',
          old_values: null,
          new_values: { amount: 100 },
          ip_address: '192.168.1.1',
          user_agent: 'Mozilla/5.0',
          created_at: new Date('2024-01-02')
        },
        {
          id: '2',
          user_id: 'user-123',
          action: 'UPDATE',
          entity_type: 'TRANSACTION',
          entity_id: 'trans-123',
          old_values: { amount: 100 },
          new_values: { amount: 200 },
          ip_address: '192.168.1.1',
          user_agent: 'Mozilla/5.0',
          created_at: new Date('2024-01-01')
        }
      ];

      mockQuery.mockResolvedValueOnce({ rows: mockAuditLogs });

      const result = await auditLogService.getEntityAuditTrail('TRANSACTION', 'trans-123');

      expect(mockQuery).toHaveBeenCalledWith(
        expect.stringContaining('WHERE entity_type = $1 AND entity_id = $2'),
        ['TRANSACTION', 'trans-123']
      );

      expect(result).toHaveLength(2);
      expect(result[0].action).toBe('CREATE');
      expect(result[1].action).toBe('UPDATE');
    });
  });

  describe('getUserAuditLogs', () => {
    it('should retrieve audit logs for a user', async () => {
      const mockAuditLogs = [
        {
          id: '1',
          user_id: 'user-123',
          action: 'CREATE',
          entity_type: 'TRANSACTION',
          entity_id: 'trans-123',
          old_values: null,
          new_values: { amount: 100 },
          ip_address: '192.168.1.1',
          user_agent: 'Mozilla/5.0',
          created_at: new Date()
        }
      ];

      mockQuery.mockResolvedValueOnce({ rows: mockAuditLogs });

      const result = await auditLogService.getUserAuditLogs('user-123');

      expect(mockQuery).toHaveBeenCalledWith(
        expect.stringContaining('WHERE user_id = $1'),
        ['user-123']
      );

      expect(result).toHaveLength(1);
      expect(result[0].userId).toBe('user-123');
    });
  });

  describe('queryAuditLogs', () => {
    it('should query audit logs with filters', async () => {
      const mockAuditLogs = [
        {
          id: '1',
          user_id: 'user-123',
          action: 'CREATE',
          entity_type: 'TRANSACTION',
          entity_id: 'trans-123',
          old_values: null,
          new_values: { amount: 100 },
          ip_address: '192.168.1.1',
          user_agent: 'Mozilla/5.0',
          created_at: new Date()
        }
      ];

      mockQuery.mockResolvedValueOnce({ rows: mockAuditLogs });

      const filters = {
        userId: 'user-123',
        entityType: 'TRANSACTION',
        action: 'CREATE'
      };

      const result = await auditLogService.queryAuditLogs(filters);

      expect(mockQuery).toHaveBeenCalledWith(
        expect.stringContaining('WHERE 1=1'),
        expect.arrayContaining(['user-123', 'TRANSACTION', 'CREATE'])
      );

      expect(result).toHaveLength(1);
    });

    it('should query all audit logs without filters', async () => {
      const mockAuditLogs = [
        {
          id: '1',
          user_id: 'user-123',
          action: 'CREATE',
          entity_type: 'TRANSACTION',
          entity_id: 'trans-123',
          old_values: null,
          new_values: { amount: 100 },
          ip_address: '192.168.1.1',
          user_agent: 'Mozilla/5.0',
          created_at: new Date()
        }
      ];

      mockQuery.mockResolvedValueOnce({ rows: mockAuditLogs });

      const result = await auditLogService.queryAuditLogs();

      expect(mockQuery).toHaveBeenCalledWith(
        expect.stringContaining('WHERE 1=1'),
        []
      );

      expect(result).toHaveLength(1);
    });
  });
});
