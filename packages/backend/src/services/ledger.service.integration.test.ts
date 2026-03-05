/**
 * Ledger Service Integration Tests
 * 
 * Tests balance calculation and referential integrity with actual database
 */

import { Pool } from 'pg';
import { LedgerService } from './ledger.service';
import { TransactionService } from './transaction.service';
import { LocationService } from './location.service';
import { LedgerType } from '../types/ledger.types';
import { getPool } from '../db';

describe('LedgerService Integration Tests', () => {
  let pool: Pool;
  let ledgerService: LedgerService;
  let transactionService: TransactionService;
  let locationService: LocationService;

  beforeAll(async () => {
    pool = getPool();
    ledgerService = new LedgerService(pool);
    transactionService = new TransactionService(pool);
    locationService = new LocationService(pool);
  });

  afterAll(async () => {
    await pool.end();
  });

  describe('Balance Calculation (Requirement 3.4)', () => {
    it('should calculate balance as sum of all transaction amounts', async () => {
      // Create test location
      const location = await locationService.createLocation({
        name: 'Test Location Balance',
        address: '123 Test St',
        city: 'Test City',
        country: 'Test Country'
      });

      // Create test ledger and account
      const ledger = await ledgerService.createLedger({
        name: 'Test Cash Ledger',
        type: LedgerType.CASH,
        description: 'Test ledger for balance calculation'
      });

      const account = await ledgerService.createLedgerAccount({
        ledgerId: ledger.id,
        accountCode: 'CASH-BAL-001',
        accountName: 'Test Cash Account',
        description: 'Test account for balance calculation'
      });

      // Create multiple transactions
      const transaction1 = await transactionService.createTransaction({
        date: new Date('2024-01-01'),
        amount: 1000.00,
        description: 'Initial deposit',
        ledgerAccountId: account.id,
        locationId: location.id,
        fiscalYearId: '00000000-0000-0000-0000-000000000001', // Assuming a default fiscal year
        createdBy: 'test-user'
      });

      const transaction2 = await transactionService.createTransaction({
        date: new Date('2024-01-02'),
        amount: 500.50,
        description: 'Second deposit',
        ledgerAccountId: account.id,
        locationId: location.id,
        fiscalYearId: '00000000-0000-0000-0000-000000000001',
        createdBy: 'test-user'
      });

      const transaction3 = await transactionService.createTransaction({
        date: new Date('2024-01-03'),
        amount: 250.25,
        description: 'Third deposit',
        ledgerAccountId: account.id,
        locationId: location.id,
        fiscalYearId: '00000000-0000-0000-0000-000000000001',
        createdBy: 'test-user'
      });

      // Calculate balance
      const balance = await ledgerService.calculateAccountBalance(account.id);

      // Expected balance: 1000.00 + 500.50 + 250.25 = 1750.75
      expect(balance).toBe(1750.75);

      // Cleanup
      await transactionService.deleteTransaction(transaction1.id);
      await transactionService.deleteTransaction(transaction2.id);
      await transactionService.deleteTransaction(transaction3.id);
      await ledgerService.deleteLedgerAccount(account.id);
      await ledgerService.deleteLedger(ledger.id);
      await locationService.deleteLocation(location.id);
    });

    it('should return 0 for account with no transactions', async () => {
      // Create test ledger and account
      const ledger = await ledgerService.createLedger({
        name: 'Test Empty Ledger',
        type: LedgerType.BANK,
        description: 'Test ledger with no transactions'
      });

      const account = await ledgerService.createLedgerAccount({
        ledgerId: ledger.id,
        accountCode: 'BANK-EMPTY-001',
        accountName: 'Empty Bank Account',
        description: 'Account with no transactions'
      });

      // Calculate balance
      const balance = await ledgerService.calculateAccountBalance(account.id);

      expect(balance).toBe(0);

      // Cleanup
      await ledgerService.deleteLedgerAccount(account.id);
      await ledgerService.deleteLedger(ledger.id);
    });

    it('should throw error for non-existent account', async () => {
      await expect(
        ledgerService.calculateAccountBalance('00000000-0000-0000-0000-000000000000')
      ).rejects.toThrow('Ledger account with ID 00000000-0000-0000-0000-000000000000 not found');
    });
  });

  describe('Referential Integrity (Requirement 3.5)', () => {
    it('should prevent deletion of account with transactions', async () => {
      // Create test location
      const location = await locationService.createLocation({
        name: 'Test Location Integrity',
        address: '456 Test Ave',
        city: 'Test City',
        country: 'Test Country'
      });

      // Create test ledger and account
      const ledger = await ledgerService.createLedger({
        name: 'Test Integrity Ledger',
        type: LedgerType.RECEIVABLES,
        description: 'Test ledger for referential integrity'
      });

      const account = await ledgerService.createLedgerAccount({
        ledgerId: ledger.id,
        accountCode: 'REC-INT-001',
        accountName: 'Test Receivables Account',
        description: 'Account with transactions'
      });

      // Create a transaction
      const transaction = await transactionService.createTransaction({
        date: new Date('2024-01-01'),
        amount: 1000.00,
        description: 'Test transaction',
        ledgerAccountId: account.id,
        locationId: location.id,
        fiscalYearId: '00000000-0000-0000-0000-000000000001',
        createdBy: 'test-user'
      });

      // Attempt to delete account should fail
      await expect(
        ledgerService.deleteLedgerAccount(account.id)
      ).rejects.toThrow('Cannot delete ledger account with existing transactions');

      // Verify canDeleteAccount returns false
      const canDelete = await ledgerService.canDeleteAccount(account.id);
      expect(canDelete).toBe(false);

      // Cleanup
      await transactionService.deleteTransaction(transaction.id);
      await ledgerService.deleteLedgerAccount(account.id);
      await ledgerService.deleteLedger(ledger.id);
      await locationService.deleteLocation(location.id);
    });

    it('should allow deletion of account without transactions', async () => {
      // Create test ledger and account
      const ledger = await ledgerService.createLedger({
        name: 'Test Deletable Ledger',
        type: LedgerType.PAYABLES,
        description: 'Test ledger for deletion'
      });

      const account = await ledgerService.createLedgerAccount({
        ledgerId: ledger.id,
        accountCode: 'PAY-DEL-001',
        accountName: 'Deletable Payables Account',
        description: 'Account without transactions'
      });

      // Verify canDeleteAccount returns true
      const canDelete = await ledgerService.canDeleteAccount(account.id);
      expect(canDelete).toBe(true);

      // Delete account should succeed
      await expect(
        ledgerService.deleteLedgerAccount(account.id)
      ).resolves.not.toThrow();

      // Verify account is deleted
      const deletedAccount = await ledgerService.getLedgerAccountById(account.id);
      expect(deletedAccount).toBeNull();

      // Cleanup
      await ledgerService.deleteLedger(ledger.id);
    });
  });
});
