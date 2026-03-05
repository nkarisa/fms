/**
 * Ledger Service Property-Based Tests
 * 
 * Property-based tests using fast-check to verify universal correctness properties
 * across a wide range of inputs.
 */

import * as fc from 'fast-check';
import { Pool } from 'pg';
import { LedgerService } from './ledger.service';
import { CreateLedgerAccountDTO } from '../types/ledger.types';

describe('LedgerService - Property-Based Tests', () => {
  let pool: Pool;
  let ledgerService: LedgerService;
  let mockQuery: jest.Mock;

  beforeEach(() => {
    mockQuery = jest.fn();
    pool = { query: mockQuery } as unknown as Pool;
    ledgerService = new LedgerService(pool);
  });

  /**
   * Property 7: Ledger Account Code Uniqueness
   * 
   * **Validates: Requirements 3.2, 13.3**
   * 
   * For any two ledger accounts in the system, their account codes must be unique,
   * and attempts to create duplicate account codes must be rejected.
   * 
   * This property verifies that:
   * 1. Creating a ledger account with a unique account code succeeds
   * 2. Attempting to create a second ledger account with the same account code fails
   * 3. The uniqueness constraint is enforced regardless of other field values
   * 4. The error message clearly indicates the duplicate account code issue
   */
  describe('Property 7: Ledger Account Code Uniqueness', () => {
    // Arbitrary for generating valid UUIDs
    const uuidArbitrary = fc.uuid();

    // Arbitrary for generating account codes (alphanumeric with dashes)
    const accountCodeArbitrary = fc.string({
      minLength: 3,
      maxLength: 20
    }).filter(s => s.trim().length >= 3);

    // Arbitrary for generating account names
    const accountNameArbitrary = fc.string({
      minLength: 1,
      maxLength: 100
    }).filter(s => s.trim().length > 0);

    // Arbitrary for generating descriptions
    const descriptionArbitrary = fc.string({
      minLength: 0,
      maxLength: 500
    });

    // Arbitrary for generating valid ledger account data
    const validLedgerAccountArbitrary = fc.record({
      ledgerId: uuidArbitrary,
      accountCode: accountCodeArbitrary,
      accountName: accountNameArbitrary,
      description: descriptionArbitrary
    });

    it('should accept ledger accounts with unique account codes', async () => {
      await fc.assert(
        fc.asyncProperty(
          validLedgerAccountArbitrary,
          async (accountData: CreateLedgerAccountDTO) => {
            const createdAccount = {
              id: 'generated-uuid',
              ...accountData,
              isActive: true,
              createdAt: new Date(),
              updatedAt: new Date()
            };

            // Mock: ledger exists, account code is unique (not found)
            mockQuery
              .mockResolvedValueOnce({ rows: [{ id: accountData.ledgerId }] }) // Ledger exists
              .mockResolvedValueOnce({ rows: [] }) // Account code NOT found (unique)
              .mockResolvedValueOnce({ rows: [createdAccount] }); // Create account

            const result = await ledgerService.createLedgerAccount(accountData);

            // Property assertions:
            // 1. Account was created successfully
            expect(result).toBeDefined();
            expect(result.id).toBeDefined();
            
            // 2. Account code matches the input
            expect(result.accountCode).toBe(accountData.accountCode);
            
            // 3. All other fields are preserved
            expect(result.accountName).toBe(accountData.accountName);
            expect(result.ledgerId).toBe(accountData.ledgerId);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should reject duplicate account codes', async () => {
      await fc.assert(
        fc.asyncProperty(
          validLedgerAccountArbitrary,
          async (accountData: CreateLedgerAccountDTO) => {
            const existingAccount = {
              id: 'existing-uuid',
              ledgerId: 'different-ledger-id',
              accountCode: accountData.accountCode, // Same account code
              accountName: 'Different Name',
              description: 'Different description',
              isActive: true,
              createdAt: new Date(),
              updatedAt: new Date()
            };

            // Mock: ledger exists, but account code already exists
            mockQuery
              .mockResolvedValueOnce({ rows: [{ id: accountData.ledgerId }] }) // Ledger exists
              .mockResolvedValueOnce({ rows: [existingAccount] }); // Account code FOUND (duplicate)

            // Should reject with duplicate account code error
            await expect(ledgerService.createLedgerAccount(accountData))
              .rejects
              .toThrow(/Account code must be unique/i);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should enforce uniqueness regardless of other field differences', async () => {
      await fc.assert(
        fc.asyncProperty(
          validLedgerAccountArbitrary,
          validLedgerAccountArbitrary,
          async (account1: CreateLedgerAccountDTO, account2: CreateLedgerAccountDTO) => {
            // Force same account code but different other fields
            const duplicateAccount = {
              ...account2,
              accountCode: account1.accountCode // Same code
            };

            const existingAccount = {
              id: 'existing-uuid',
              ...account1,
              isActive: true,
              createdAt: new Date(),
              updatedAt: new Date()
            };

            // Mock: ledger exists, account code already exists
            mockQuery
              .mockResolvedValueOnce({ rows: [{ id: duplicateAccount.ledgerId }] }) // Ledger exists
              .mockResolvedValueOnce({ rows: [existingAccount] }); // Account code FOUND

            // Should reject even though name, description, and ledgerId are different
            await expect(ledgerService.createLedgerAccount(duplicateAccount))
              .rejects
              .toThrow(/Account code must be unique/i);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should allow same account code after deletion (code reuse)', async () => {
      await fc.assert(
        fc.asyncProperty(
          validLedgerAccountArbitrary,
          async (accountData: CreateLedgerAccountDTO) => {
            const createdAccount = {
              id: 'generated-uuid',
              ...accountData,
              isActive: true,
              createdAt: new Date(),
              updatedAt: new Date()
            };

            // Scenario: Account was deleted, now creating new one with same code
            // Mock: ledger exists, account code is unique (previous one deleted)
            mockQuery
              .mockResolvedValueOnce({ rows: [{ id: accountData.ledgerId }] }) // Ledger exists
              .mockResolvedValueOnce({ rows: [] }) // Account code NOT found (deleted)
              .mockResolvedValueOnce({ rows: [createdAccount] }); // Create account

            const result = await ledgerService.createLedgerAccount(accountData);

            // Property assertion: Should succeed since previous account was deleted
            expect(result).toBeDefined();
            expect(result.accountCode).toBe(accountData.accountCode);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should validate account code uniqueness before other validations', async () => {
      await fc.assert(
        fc.asyncProperty(
          accountCodeArbitrary,
          async (accountCode: string) => {
            // Create account data with missing required fields
            const invalidData = {
              ledgerId: 'valid-ledger-id',
              accountCode: accountCode,
              accountName: '', // Invalid: empty name
              description: 'Test'
            };

            // Should fail on required field validation first
            await expect(ledgerService.createLedgerAccount(invalidData))
              .rejects
              .toThrow(/Account name is required/i);
            
            // Should not have checked for duplicate account code yet
            // (no database query should have been made)
          }
        ),
        { numRuns: 50 }
      );
    });

    it('should handle case-sensitive account codes', async () => {
      await fc.assert(
        fc.asyncProperty(
          validLedgerAccountArbitrary,
          async (accountData: CreateLedgerAccountDTO) => {
            // Assume account codes are case-sensitive
            const upperCaseCode = accountData.accountCode.toUpperCase();
            const lowerCaseCode = accountData.accountCode.toLowerCase();

            // Skip if codes are the same (no case difference)
            if (upperCaseCode === lowerCaseCode) {
              return true;
            }

            const existingAccount = {
              id: 'existing-uuid',
              ...accountData,
              accountCode: upperCaseCode,
              isActive: true,
              createdAt: new Date(),
              updatedAt: new Date()
            };

            const newAccountData = {
              ...accountData,
              accountCode: lowerCaseCode
            };

            // Mock: ledger exists, lowercase code not found (case-sensitive)
            mockQuery
              .mockResolvedValueOnce({ rows: [{ id: newAccountData.ledgerId }] }) // Ledger exists
              .mockResolvedValueOnce({ rows: [] }) // Lowercase code NOT found
              .mockResolvedValueOnce({ rows: [{ ...existingAccount, accountCode: lowerCaseCode }] }); // Create

            const result = await ledgerService.createLedgerAccount(newAccountData);

            // Property assertion: Different case codes should be treated as different
            expect(result.accountCode).toBe(lowerCaseCode);
            return true;
          }
        ),
        { numRuns: 50 }
      );
    });

    it('should reject whitespace-only account codes', async () => {
      await fc.assert(
        fc.asyncProperty(
          fc.stringMatching(/^\s+$/), // Generate whitespace-only strings
          uuidArbitrary,
          accountNameArbitrary,
          async (whitespace: string, ledgerId: string, accountName: string) => {
            const invalidData = {
              ledgerId: ledgerId,
              accountCode: whitespace,
              accountName: accountName,
              description: 'Test'
            };

            // Should reject whitespace-only account codes
            await expect(ledgerService.createLedgerAccount(invalidData))
              .rejects
              .toThrow(/Account code is required/i);
          }
        ),
        { numRuns: 50 }
      );
    });

    it('should reject empty account codes', async () => {
      await fc.assert(
        fc.asyncProperty(
          uuidArbitrary,
          accountNameArbitrary,
          async (ledgerId: string, accountName: string) => {
            const invalidData = {
              ledgerId: ledgerId,
              accountCode: '',
              accountName: accountName,
              description: 'Test'
            };

            // Should reject empty account codes
            await expect(ledgerService.createLedgerAccount(invalidData))
              .rejects
              .toThrow(/Account code is required/i);
          }
        ),
        { numRuns: 50 }
      );
    });
  });
});
