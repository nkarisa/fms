/**
 * Ledger Service Unit Tests
 */

import { Pool } from 'pg';
import { LedgerService } from './ledger.service';
import { LedgerType, CreateLedgerDTO, CreateLedgerAccountDTO } from '../types/ledger.types';

describe('LedgerService', () => {
  let service: LedgerService;
  let pool: Pool;

  beforeAll(() => {
    // Create a mock pool for validation tests
    pool = {} as Pool;
    service = new LedgerService(pool);
  });

  describe('Ledger Validation', () => {
    it('should reject ledger with missing name', async () => {
      const ledgerData: CreateLedgerDTO = {
        name: '',
        type: LedgerType.CASH,
        description: 'Test'
      };

      await expect(service.createLedger(ledgerData)).rejects.toThrow('Ledger name is required');
    });

    it('should reject ledger with invalid type', async () => {
      const ledgerData: any = {
        name: 'Test Ledger',
        type: 'INVALID_TYPE',
        description: 'Test'
      };

      await expect(service.createLedger(ledgerData)).rejects.toThrow('Invalid ledger type');
    });

    it('should reject ledger with missing type', async () => {
      const ledgerData: any = {
        name: 'Test Ledger',
        description: 'Test'
      };

      await expect(service.createLedger(ledgerData)).rejects.toThrow('Ledger type is required');
    });
  });

  describe('Ledger Account Validation', () => {
    it('should reject account with missing ledger ID', async () => {
      const accountData: CreateLedgerAccountDTO = {
        ledgerId: '',
        accountCode: 'CASH-001',
        accountName: 'Petty Cash',
        description: 'Test'
      };

      await expect(service.createLedgerAccount(accountData)).rejects.toThrow('Ledger ID is required');
    });

    it('should reject account with missing account code', async () => {
      const accountData: CreateLedgerAccountDTO = {
        ledgerId: '123e4567-e89b-12d3-a456-426614174000',
        accountCode: '',
        accountName: 'Petty Cash',
        description: 'Test'
      };

      await expect(service.createLedgerAccount(accountData)).rejects.toThrow('Account code is required');
    });

    it('should reject account with missing account name', async () => {
      const accountData: CreateLedgerAccountDTO = {
        ledgerId: '123e4567-e89b-12d3-a456-426614174000',
        accountCode: 'CASH-001',
        accountName: '',
        description: 'Test'
      };

      await expect(service.createLedgerAccount(accountData)).rejects.toThrow('Account name is required');
    });
  });

  // Database operations require a properly configured database
  // These tests should be run in an integration test environment
  describe.skip('CRUD operations (requires database)', () => {
    // Integration tests would go here
  });

  describe('Balance Calculation', () => {
    it('should throw error when calculating balance for non-existent account', async () => {
      const mockPool = {
        query: jest.fn().mockResolvedValue({ rows: [] })
      } as any;
      
      const testService = new LedgerService(mockPool);
      
      await expect(testService.calculateAccountBalance('non-existent-id'))
        .rejects.toThrow('Ledger account with ID non-existent-id not found');
    });

    it('should return 0 for account with no transactions', async () => {
      const mockPool = {
        query: jest.fn()
          .mockResolvedValueOnce({ 
            rows: [{ 
              id: 'account-1',
              ledgerId: 'ledger-1',
              accountCode: 'CASH-001',
              accountName: 'Petty Cash',
              description: 'Test account',
              isActive: true,
              createdAt: new Date(),
              updatedAt: new Date()
            }] 
          })
          .mockResolvedValueOnce({ rows: [{ balance: '0' }] })
      } as any;
      
      const testService = new LedgerService(mockPool);
      const balance = await testService.calculateAccountBalance('account-1');
      
      expect(balance).toBe(0);
    });

    it('should calculate correct balance from multiple transactions', async () => {
      const mockPool = {
        query: jest.fn()
          .mockResolvedValueOnce({ 
            rows: [{ 
              id: 'account-1',
              ledgerId: 'ledger-1',
              accountCode: 'CASH-001',
              accountName: 'Petty Cash',
              description: 'Test account',
              isActive: true,
              createdAt: new Date(),
              updatedAt: new Date()
            }] 
          })
          .mockResolvedValueOnce({ rows: [{ balance: '1500.50' }] })
      } as any;
      
      const testService = new LedgerService(mockPool);
      const balance = await testService.calculateAccountBalance('account-1');
      
      expect(balance).toBe(1500.50);
    });
  });

  describe('Referential Integrity', () => {
    it('should allow deletion of account without transactions', async () => {
      const mockPool = {
        query: jest.fn()
          .mockResolvedValueOnce({ 
            rows: [{ 
              id: 'account-1',
              ledgerId: 'ledger-1',
              accountCode: 'CASH-001',
              accountName: 'Petty Cash',
              description: 'Test account',
              isActive: true,
              createdAt: new Date(),
              updatedAt: new Date()
            }] 
          })
          .mockResolvedValueOnce({ rows: [{ has_transactions: false }] })
          .mockResolvedValueOnce({ rowCount: 1 })
      } as any;
      
      const testService = new LedgerService(mockPool);
      await expect(testService.deleteLedgerAccount('account-1')).resolves.not.toThrow();
    });

    it('should prevent deletion of account with transactions', async () => {
      const mockPool = {
        query: jest.fn()
          .mockResolvedValueOnce({ 
            rows: [{ 
              id: 'account-1',
              ledgerId: 'ledger-1',
              accountCode: 'CASH-001',
              accountName: 'Petty Cash',
              description: 'Test account',
              isActive: true,
              createdAt: new Date(),
              updatedAt: new Date()
            }] 
          })
          .mockResolvedValueOnce({ rows: [{ has_transactions: true }] })
      } as any;
      
      const testService = new LedgerService(mockPool);
      
      await expect(testService.deleteLedgerAccount('account-1'))
        .rejects.toThrow('Cannot delete ledger account with existing transactions');
    });

    it('should return true when account can be deleted', async () => {
      const mockPool = {
        query: jest.fn()
          .mockResolvedValueOnce({ rows: [{ has_transactions: false }] })
      } as any;
      
      const testService = new LedgerService(mockPool);
      const canDelete = await testService.canDeleteAccount('account-1');
      
      expect(canDelete).toBe(true);
    });

    it('should return false when account cannot be deleted', async () => {
      const mockPool = {
        query: jest.fn()
          .mockResolvedValueOnce({ rows: [{ has_transactions: true }] })
      } as any;
      
      const testService = new LedgerService(mockPool);
      const canDelete = await testService.canDeleteAccount('account-1');
      
      expect(canDelete).toBe(false);
    });
  });
});
