/**
 * Audit Log Integration Tests
 * 
 * Tests audit logging with transaction operations
 */

import { Pool } from 'pg';
import { TransactionService } from './transaction.service';
import { CreateTransactionDTO } from '../types/transaction.types';

describe('Audit Log Integration Tests', () => {
  let pool: Pool;
  let transactionService: TransactionService;
  let mockQuery: jest.Mock;

  beforeEach(() => {
    mockQuery = jest.fn();
    pool = { query: mockQuery } as unknown as Pool;
    transactionService = new TransactionService(pool);
  });

  describe('Transaction creation audit trail', () => {
    it('should create audit log when transaction is created', async () => {
      const transactionData: CreateTransactionDTO = {
        date: new Date('2024-01-15'),
        amount: 100.50,
        description: 'Test transaction',
        ledgerAccountId: '123e4567-e89b-12d3-a456-426614174000',
        locationId: '123e4567-e89b-12d3-a456-426614174001',
        fiscalYearId: '123e4567-e89b-12d3-a456-426614174002',
        createdBy: '123e4567-e89b-12d3-a456-426614174003'
      };

      const createdTransaction = {
        id: '123e4567-e89b-12d3-a456-426614174004',
        ...transactionData,
        createdAt: new Date(),
        updatedAt: new Date()
      };

      const auditLog = {
        id: 'audit-123',
        user_id: transactionData.createdBy,
        action: 'CREATE',
        entity_type: 'TRANSACTION',
        entity_id: createdTransaction.id,
        old_values: null,
        new_values: createdTransaction,
        ip_address: '192.168.1.1',
        user_agent: 'Mozilla/5.0',
        created_at: new Date()
      };

      mockQuery
        .mockResolvedValueOnce({ rows: [{ id: transactionData.ledgerAccountId }] }) // Ledger account exists
        .mockResolvedValueOnce({ rows: [{ id: transactionData.locationId }] }) // Location exists
        .mockResolvedValueOnce({ rows: [{ id: transactionData.fiscalYearId, is_closed: false }] }) // Fiscal year open
        .mockResolvedValueOnce({ rows: [createdTransaction] }) // Create transaction
        .mockResolvedValueOnce({ rows: [auditLog] }); // Create audit log

      const result = await transactionService.create(
        transactionData,
        '192.168.1.1',
        'Mozilla/5.0'
      );

      expect(result).toBeDefined();
      expect(mockQuery).toHaveBeenCalledTimes(5);
      
      // Verify audit log was created
      const auditLogCall = mockQuery.mock.calls[4];
      expect(auditLogCall[0]).toContain('INSERT INTO audit_logs');
      expect(auditLogCall[1]).toContain(transactionData.createdBy);
      expect(auditLogCall[1]).toContain('CREATE');
      expect(auditLogCall[1]).toContain('TRANSACTION');
    });
  });

  describe('Transaction update audit trail', () => {
    it('should create audit log with old and new values when transaction is updated', async () => {
      const existingTransaction = {
        id: '123e4567-e89b-12d3-a456-426614174004',
        date: new Date('2024-01-15'),
        amount: 100.50,
        description: 'Test transaction',
        ledgerAccountId: '123e4567-e89b-12d3-a456-426614174000',
        locationId: '123e4567-e89b-12d3-a456-426614174001',
        fiscalYearId: '123e4567-e89b-12d3-a456-426614174002',
        createdBy: '123e4567-e89b-12d3-a456-426614174003',
        createdAt: new Date(),
        updatedAt: new Date()
      };

      const updatedTransaction = {
        ...existingTransaction,
        amount: 200.00,
        updatedAt: new Date()
      };

      const today = new Date();
      const currentYearStart = new Date(today.getFullYear(), 0, 1);
      const currentYearEnd = new Date(today.getFullYear(), 11, 31);

      const auditLog = {
        id: 'audit-123',
        user_id: existingTransaction.createdBy,
        action: 'UPDATE',
        entity_type: 'TRANSACTION',
        entity_id: existingTransaction.id,
        old_values: existingTransaction,
        new_values: updatedTransaction,
        ip_address: '192.168.1.1',
        user_agent: 'Mozilla/5.0',
        created_at: new Date()
      };

      mockQuery
        .mockResolvedValueOnce({ rows: [existingTransaction] }) // Transaction exists
        .mockResolvedValueOnce({ 
          rows: [{ 
            id: existingTransaction.fiscalYearId, 
            is_closed: false,
            start_date: currentYearStart,
            end_date: currentYearEnd
          }] 
        }) // Fiscal year current
        .mockResolvedValueOnce({ rows: [updatedTransaction] }) // Update transaction
        .mockResolvedValueOnce({ rows: [auditLog] }); // Create audit log

      const result = await transactionService.update(
        existingTransaction.id,
        { amount: 200.00 },
        existingTransaction.createdBy,
        '192.168.1.1',
        'Mozilla/5.0'
      );

      expect(result).toBeDefined();
      expect(result.amount).toBe(200.00);
      expect(mockQuery).toHaveBeenCalledTimes(4);
      
      // Verify audit log was created with old and new values
      const auditLogCall = mockQuery.mock.calls[3];
      expect(auditLogCall[0]).toContain('INSERT INTO audit_logs');
      expect(auditLogCall[1]).toContain('UPDATE');
      expect(auditLogCall[1]).toContain('TRANSACTION');
    });
  });

  describe('Transaction deletion audit trail', () => {
    it('should create audit log when transaction is deleted', async () => {
      const existingTransaction = {
        id: '123e4567-e89b-12d3-a456-426614174004',
        date: new Date('2024-01-15'),
        amount: 100.50,
        description: 'Test transaction',
        ledgerAccountId: '123e4567-e89b-12d3-a456-426614174000',
        locationId: '123e4567-e89b-12d3-a456-426614174001',
        fiscalYearId: '123e4567-e89b-12d3-a456-426614174002',
        createdBy: '123e4567-e89b-12d3-a456-426614174003',
        createdAt: new Date(),
        updatedAt: new Date()
      };

      const today = new Date();
      const currentYearStart = new Date(today.getFullYear(), 0, 1);
      const currentYearEnd = new Date(today.getFullYear(), 11, 31);

      const auditLog = {
        id: 'audit-123',
        user_id: 'user-123',
        action: 'DELETE',
        entity_type: 'TRANSACTION',
        entity_id: existingTransaction.id,
        old_values: existingTransaction,
        new_values: null,
        ip_address: '192.168.1.1',
        user_agent: 'Mozilla/5.0',
        created_at: new Date()
      };

      mockQuery
        .mockResolvedValueOnce({ rows: [existingTransaction] }) // Transaction exists
        .mockResolvedValueOnce({ 
          rows: [{ 
            id: existingTransaction.fiscalYearId, 
            is_closed: false,
            start_date: currentYearStart,
            end_date: currentYearEnd
          }] 
        }) // Fiscal year current
        .mockResolvedValueOnce({ rowCount: 1 }) // Delete transaction
        .mockResolvedValueOnce({ rows: [auditLog] }); // Create audit log

      await transactionService.delete(
        existingTransaction.id,
        'user-123',
        '192.168.1.1',
        'Mozilla/5.0'
      );

      expect(mockQuery).toHaveBeenCalledTimes(4);
      
      // Verify audit log was created
      const auditLogCall = mockQuery.mock.calls[3];
      expect(auditLogCall[0]).toContain('INSERT INTO audit_logs');
      expect(auditLogCall[1]).toContain('DELETE');
      expect(auditLogCall[1]).toContain('TRANSACTION');
    });
  });

  describe('Audit trail retrieval', () => {
    it('should retrieve complete audit trail for a transaction', async () => {
      const transactionId = '123e4567-e89b-12d3-a456-426614174004';
      
      const auditLogs = [
        {
          id: 'audit-1',
          user_id: 'user-123',
          action: 'CREATE',
          entity_type: 'TRANSACTION',
          entity_id: transactionId,
          old_values: null,
          new_values: { amount: 100 },
          ip_address: '192.168.1.1',
          user_agent: 'Mozilla/5.0',
          created_at: new Date('2024-01-01')
        },
        {
          id: 'audit-2',
          user_id: 'user-123',
          action: 'UPDATE',
          entity_type: 'TRANSACTION',
          entity_id: transactionId,
          old_values: { amount: 100 },
          new_values: { amount: 200 },
          ip_address: '192.168.1.1',
          user_agent: 'Mozilla/5.0',
          created_at: new Date('2024-01-02')
        }
      ];

      mockQuery.mockResolvedValueOnce({ rows: auditLogs });

      const result = await transactionService.getAuditTrail(transactionId);

      expect(result).toHaveLength(2);
      expect(result[0].action).toBe('CREATE');
      expect(result[1].action).toBe('UPDATE');
      expect(mockQuery).toHaveBeenCalledWith(
        expect.stringContaining('WHERE entity_type = $1 AND entity_id = $2'),
        ['TRANSACTION', transactionId]
      );
    });
  });
});
