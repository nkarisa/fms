/**
 * Transaction Service Unit Tests
 * 
 * Tests for transaction validation and business logic
 */

import { Pool } from 'pg';
import { TransactionService } from './transaction.service';
import { CreateTransactionDTO } from '../types/transaction.types';

describe('TransactionService', () => {
  let pool: Pool;
  let transactionService: TransactionService;
  let mockQuery: jest.Mock;

  beforeEach(() => {
    mockQuery = jest.fn();
    pool = { query: mockQuery } as unknown as Pool;
    transactionService = new TransactionService(pool);
  });

  describe('create - validation', () => {
    const validData: CreateTransactionDTO = {
      date: new Date('2024-01-15'),
      amount: 100.50,
      description: 'Test transaction',
      ledgerAccountId: '123e4567-e89b-12d3-a456-426614174000',
      locationId: '123e4567-e89b-12d3-a456-426614174001',
      fiscalYearId: '123e4567-e89b-12d3-a456-426614174002',
      createdBy: '123e4567-e89b-12d3-a456-426614174003'
    };

    it('should reject transaction with missing date', async () => {
      const data = { ...validData, date: undefined as any };

      await expect(transactionService.create(data)).rejects.toThrow('Date is required');
    });

    it('should reject transaction with missing amount', async () => {
      const data = { ...validData, amount: undefined as any };

      await expect(transactionService.create(data)).rejects.toThrow('Amount is required');
    });

    it('should reject transaction with negative amount (Requirement 13.1)', async () => {
      const data = { ...validData, amount: -50.00 };

      await expect(transactionService.create(data)).rejects.toThrow('Amount must be positive');
    });

    it('should reject transaction with zero amount (Requirement 13.1)', async () => {
      const data = { ...validData, amount: 0 };

      await expect(transactionService.create(data)).rejects.toThrow('Amount must be positive');
    });

    it('should reject transaction with missing description (Requirement 13.5)', async () => {
      const data = { ...validData, description: undefined as any };

      await expect(transactionService.create(data)).rejects.toThrow('Description is required');
    });

    it('should reject transaction with empty description (Requirement 13.5)', async () => {
      const data = { ...validData, description: '   ' };

      await expect(transactionService.create(data)).rejects.toThrow('Description is required');
    });

    it('should reject transaction with missing ledger account (Requirement 2.2)', async () => {
      const data = { ...validData, ledgerAccountId: undefined as any };

      await expect(transactionService.create(data)).rejects.toThrow('Ledger account is required');
    });

    it('should reject transaction with empty ledger account (Requirement 2.2)', async () => {
      const data = { ...validData, ledgerAccountId: '' };

      await expect(transactionService.create(data)).rejects.toThrow('Ledger account is required');
    });

    it('should reject transaction with missing location (Requirement 13.5)', async () => {
      const data = { ...validData, locationId: undefined as any };

      await expect(transactionService.create(data)).rejects.toThrow('Location is required');
    });

    it('should reject transaction with empty location (Requirement 13.5)', async () => {
      const data = { ...validData, locationId: '' };

      await expect(transactionService.create(data)).rejects.toThrow('Location is required');
    });

    it('should reject transaction with missing fiscal year (Requirement 13.5)', async () => {
      const data = { ...validData, fiscalYearId: undefined as any };

      await expect(transactionService.create(data)).rejects.toThrow('Fiscal year is required');
    });

    it('should reject transaction with empty fiscal year (Requirement 13.5)', async () => {
      const data = { ...validData, fiscalYearId: '' };

      await expect(transactionService.create(data)).rejects.toThrow('Fiscal year is required');
    });

    it('should reject transaction with missing createdBy', async () => {
      const data = { ...validData, createdBy: undefined as any };

      await expect(transactionService.create(data)).rejects.toThrow('Created by user is required');
    });

    it('should reject transaction with empty createdBy', async () => {
      const data = { ...validData, createdBy: '' };

      await expect(transactionService.create(data)).rejects.toThrow('Created by user is required');
    });

    it('should reject transaction with non-existent ledger account', async () => {
      mockQuery.mockResolvedValueOnce({ rows: [] }); // Ledger account not found

      await expect(transactionService.create(validData)).rejects.toThrow('Ledger account not found');
    });

    it('should reject transaction with non-existent location', async () => {
      mockQuery
        .mockResolvedValueOnce({ rows: [{ id: validData.ledgerAccountId }] }) // Ledger account exists
        .mockResolvedValueOnce({ rows: [] }); // Location not found

      await expect(transactionService.create(validData)).rejects.toThrow('Location not found');
    });

    it('should reject transaction with non-existent fiscal year', async () => {
      mockQuery
        .mockResolvedValueOnce({ rows: [{ id: validData.ledgerAccountId }] }) // Ledger account exists
        .mockResolvedValueOnce({ rows: [{ id: validData.locationId }] }) // Location exists
        .mockResolvedValueOnce({ rows: [] }); // Fiscal year not found

      await expect(transactionService.create(validData)).rejects.toThrow('Fiscal year not found');
    });

    it('should reject transaction in closed fiscal year', async () => {
      mockQuery
        .mockResolvedValueOnce({ rows: [{ id: validData.ledgerAccountId }] }) // Ledger account exists
        .mockResolvedValueOnce({ rows: [{ id: validData.locationId }] }) // Location exists
        .mockResolvedValueOnce({ rows: [{ id: validData.fiscalYearId, is_closed: true }] }); // Fiscal year closed

      await expect(transactionService.create(validData)).rejects.toThrow('Cannot create transaction in closed fiscal year');
    });

    it('should create transaction with valid data', async () => {
      const createdTransaction = {
        id: '123e4567-e89b-12d3-a456-426614174004',
        ...validData,
        createdAt: new Date(),
        updatedAt: new Date()
      };

      mockQuery
        .mockResolvedValueOnce({ rows: [{ id: validData.ledgerAccountId }] }) // Ledger account exists
        .mockResolvedValueOnce({ rows: [{ id: validData.locationId }] }) // Location exists
        .mockResolvedValueOnce({ rows: [{ id: validData.fiscalYearId, is_closed: false }] }) // Fiscal year open
        .mockResolvedValueOnce({ rows: [createdTransaction] }) // Create transaction
        .mockResolvedValueOnce({ rows: [{ id: 'audit-log-id' }] }); // Audit log created

      const result = await transactionService.create(validData);

      expect(result).toBeDefined();
      expect(result.id).toBe(createdTransaction.id);
      expect(result.amount).toBe(validData.amount);
      expect(result.description).toBe(validData.description);
    });
  });

  describe('update - validation', () => {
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

    it('should reject update for non-existent transaction', async () => {
      mockQuery.mockResolvedValueOnce({ rows: [] }); // Transaction not found

      await expect(
        transactionService.update('non-existent-id', { amount: 200 }, 'user-123')
      ).rejects.toThrow('Transaction not found');
    });

    it('should reject update with negative amount', async () => {
      mockQuery.mockResolvedValueOnce({ rows: [existingTransaction] }); // Transaction exists

      await expect(
        transactionService.update(existingTransaction.id, { amount: -100 }, 'user-123')
      ).rejects.toThrow('Amount must be positive');
    });

    it('should reject update with zero amount', async () => {
      mockQuery.mockResolvedValueOnce({ rows: [existingTransaction] }); // Transaction exists

      await expect(
        transactionService.update(existingTransaction.id, { amount: 0 }, 'user-123')
      ).rejects.toThrow('Amount must be positive');
    });

    it('should reject update with empty description', async () => {
      mockQuery.mockResolvedValueOnce({ rows: [existingTransaction] }); // Transaction exists

      await expect(
        transactionService.update(existingTransaction.id, { description: '   ' }, 'user-123')
      ).rejects.toThrow('Description cannot be empty');
    });

    it('should reject update with empty ledger account', async () => {
      mockQuery.mockResolvedValueOnce({ rows: [existingTransaction] }); // Transaction exists

      await expect(
        transactionService.update(existingTransaction.id, { ledgerAccountId: '' }, 'user-123')
      ).rejects.toThrow('Ledger account cannot be empty');
    });

    it('should reject update with empty location', async () => {
      mockQuery.mockResolvedValueOnce({ rows: [existingTransaction] }); // Transaction exists

      await expect(
        transactionService.update(existingTransaction.id, { locationId: '' }, 'user-123')
      ).rejects.toThrow('Location cannot be empty');
    });

    it('should reject update in closed fiscal year (Requirement 2.4)', async () => {
      mockQuery
        .mockResolvedValueOnce({ rows: [existingTransaction] }) // Transaction exists
        .mockResolvedValueOnce({ 
          rows: [{ 
            id: existingTransaction.fiscalYearId, 
            is_closed: true,
            start_date: new Date('2024-01-01'),
            end_date: new Date('2024-12-31')
          }] 
        }); // Fiscal year closed

      await expect(
        transactionService.update(existingTransaction.id, { amount: 200 }, 'user-123')
      ).rejects.toThrow('Cannot edit transaction in closed fiscal year');
    });

    it('should reject update in non-current fiscal year (Requirement 2.4)', async () => {
      mockQuery
        .mockResolvedValueOnce({ rows: [existingTransaction] }) // Transaction exists
        .mockResolvedValueOnce({ 
          rows: [{ 
            id: existingTransaction.fiscalYearId, 
            is_closed: false,
            start_date: new Date('2020-01-01'),
            end_date: new Date('2020-12-31')
          }] 
        }); // Fiscal year not current

      await expect(
        transactionService.update(existingTransaction.id, { amount: 200 }, 'user-123')
      ).rejects.toThrow('Can only edit transactions in the current fiscal year');
    });

    it('should update transaction with valid data in current fiscal year', async () => {
      const today = new Date();
      const currentYearStart = new Date(today.getFullYear(), 0, 1);
      const currentYearEnd = new Date(today.getFullYear(), 11, 31);

      const updatedTransaction = {
        ...existingTransaction,
        amount: 200,
        updatedAt: new Date()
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
        .mockResolvedValueOnce({ rows: [{ id: 'audit-log-id' }] }); // Audit log created

      const result = await transactionService.update(
        existingTransaction.id, 
        { amount: 200 },
        existingTransaction.createdBy
      );

      expect(result).toBeDefined();
      expect(result.amount).toBe(200);
    });
  });

  describe('delete - validation', () => {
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

    it('should reject delete for non-existent transaction', async () => {
      mockQuery.mockResolvedValueOnce({ rows: [] }); // Transaction not found

      await expect(
        transactionService.delete('non-existent-id', 'user-123')
      ).rejects.toThrow('Transaction not found');
    });

    it('should reject delete in closed fiscal year', async () => {
      mockQuery
        .mockResolvedValueOnce({ rows: [existingTransaction] }) // Transaction exists
        .mockResolvedValueOnce({ 
          rows: [{ 
            id: existingTransaction.fiscalYearId, 
            is_closed: true,
            start_date: new Date('2024-01-01'),
            end_date: new Date('2024-12-31')
          }] 
        }); // Fiscal year closed

      await expect(
        transactionService.delete(existingTransaction.id, 'user-123')
      ).rejects.toThrow('Cannot edit transaction in closed fiscal year');
    });

    it('should reject delete in non-current fiscal year', async () => {
      mockQuery
        .mockResolvedValueOnce({ rows: [existingTransaction] }) // Transaction exists
        .mockResolvedValueOnce({ 
          rows: [{ 
            id: existingTransaction.fiscalYearId, 
            is_closed: false,
            start_date: new Date('2020-01-01'),
            end_date: new Date('2020-12-31')
          }] 
        }); // Fiscal year not current

      await expect(
        transactionService.delete(existingTransaction.id, 'user-123')
      ).rejects.toThrow('Can only edit transactions in the current fiscal year');
    });

    it('should delete transaction in current fiscal year', async () => {
      const today = new Date();
      const currentYearStart = new Date(today.getFullYear(), 0, 1);
      const currentYearEnd = new Date(today.getFullYear(), 11, 31);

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
        .mockResolvedValueOnce({ rows: [{ id: 'audit-log-id' }] }); // Audit log created

      await expect(
        transactionService.delete(existingTransaction.id, 'user-123')
      ).resolves.not.toThrow();
    });
  });

  describe('query operations', () => {
    it('should get transaction by ID', async () => {
      const transaction = {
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

      mockQuery.mockResolvedValueOnce({ rows: [transaction] });

      const result = await transactionService.getById(transaction.id);

      expect(result).toBeDefined();
      expect(result.id).toBe(transaction.id);
    });

    it('should throw error for non-existent transaction', async () => {
      mockQuery.mockResolvedValueOnce({ rows: [] });

      await expect(
        transactionService.getById('non-existent-id')
      ).rejects.toThrow('Transaction not found');
    });
  });
});
