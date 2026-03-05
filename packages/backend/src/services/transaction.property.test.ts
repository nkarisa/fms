/**
 * Transaction Service Property-Based Tests
 * 
 * Property-based tests using fast-check to verify universal correctness properties
 * across a wide range of inputs.
 */

import * as fc from 'fast-check';
import { Pool } from 'pg';
import { TransactionService } from './transaction.service';
import { CreateTransactionDTO, Transaction } from '../types/transaction.types';

describe('TransactionService - Property-Based Tests', () => {
  let pool: Pool;
  let transactionService: TransactionService;
  let mockQuery: jest.Mock;

  beforeEach(() => {
    mockQuery = jest.fn();
    pool = { query: mockQuery } as unknown as Pool;
    transactionService = new TransactionService(pool);
  });

  /**
   * Property 1: Location Association Invariant
   * 
   * **Validates: Requirements 1.2**
   * 
   * For any transaction created in the system, that transaction must be 
   * associated with exactly one location.
   * 
   * This property verifies that:
   * 1. Every created transaction has a locationId field
   * 2. The locationId is not null or undefined
   * 3. The locationId is a non-empty string
   * 4. The transaction is rejected if locationId is missing or empty
   */
  describe('Property 1: Location Association Invariant', () => {
    // Arbitrary for generating valid UUIDs
    const uuidArbitrary = fc.uuid();

    // Arbitrary for generating valid dates
    const dateArbitrary = fc.date({
      min: new Date('2020-01-01'),
      max: new Date('2030-12-31')
    });

    // Arbitrary for generating positive amounts
    const positiveAmountArbitrary = fc.float({
      min: Math.fround(0.01),
      max: Math.fround(1000000),
      noNaN: true
    });

    // Arbitrary for generating non-empty descriptions
    const descriptionArbitrary = fc.string({
      minLength: 1,
      maxLength: 500
    }).filter(s => s.trim().length > 0);

    // Arbitrary for generating valid transaction data WITH location
    const validTransactionArbitrary = fc.record({
      date: dateArbitrary,
      amount: positiveAmountArbitrary,
      description: descriptionArbitrary,
      ledgerAccountId: uuidArbitrary,
      locationId: uuidArbitrary,
      fiscalYearId: uuidArbitrary,
      createdBy: uuidArbitrary
    });

    it('should ensure all created transactions have exactly one location association', async () => {
      await fc.assert(
        fc.asyncProperty(
          validTransactionArbitrary,
          async (transactionData: CreateTransactionDTO) => {
            // Mock successful validation responses
            const createdTransaction = {
              id: 'generated-uuid',
              ...transactionData,
              createdAt: new Date(),
              updatedAt: new Date()
            };

            mockQuery
              .mockResolvedValueOnce({ rows: [{ id: transactionData.ledgerAccountId }] }) // Ledger account exists
              .mockResolvedValueOnce({ rows: [{ id: transactionData.locationId }] }) // Location exists
              .mockResolvedValueOnce({ rows: [{ id: transactionData.fiscalYearId, is_closed: false }] }) // Fiscal year open
              .mockResolvedValueOnce({ rows: [createdTransaction] }) // Create transaction
              .mockResolvedValueOnce({ rows: [{ id: 'audit-log-id' }] }); // Audit log created

            const result = await transactionService.create(transactionData);

            // Property assertions:
            // 1. Transaction has a locationId field
            expect(result).toHaveProperty('locationId');
            
            // 2. locationId is not null or undefined
            expect(result.locationId).toBeDefined();
            expect(result.locationId).not.toBeNull();
            
            // 3. locationId is a non-empty string
            expect(typeof result.locationId).toBe('string');
            expect(result.locationId.length).toBeGreaterThan(0);
            
            // 4. locationId matches the input locationId (exactly one association)
            expect(result.locationId).toBe(transactionData.locationId);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should reject transactions without location (missing locationId)', async () => {
      await fc.assert(
        fc.asyncProperty(
          validTransactionArbitrary,
          async (transactionData: CreateTransactionDTO) => {
            // Remove locationId to test rejection
            const invalidData = {
              ...transactionData,
              locationId: undefined as any
            };

            // Should reject before making any database queries
            await expect(transactionService.create(invalidData))
              .rejects
              .toThrow(/Location is required/i);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should reject transactions with empty location string', async () => {
      await fc.assert(
        fc.asyncProperty(
          validTransactionArbitrary,
          async (transactionData: CreateTransactionDTO) => {
            // Set locationId to empty string
            const invalidData = {
              ...transactionData,
              locationId: ''
            };

            // Should reject before making any database queries
            await expect(transactionService.create(invalidData))
              .rejects
              .toThrow(/Location is required/i);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should reject transactions with whitespace-only location string', async () => {
      await fc.assert(
        fc.asyncProperty(
          validTransactionArbitrary,
          fc.stringMatching(/^\s+$/), // Generate whitespace-only strings
          async (transactionData: CreateTransactionDTO, whitespace: string) => {
            // Set locationId to whitespace-only string
            const invalidData = {
              ...transactionData,
              locationId: whitespace
            };

            // Should reject before making any database queries
            await expect(transactionService.create(invalidData))
              .rejects
              .toThrow(/Location is required/i);
          }
        ),
        { numRuns: 50 }
      );
    });

    it('should verify location exists before creating transaction', async () => {
      await fc.assert(
        fc.asyncProperty(
          validTransactionArbitrary,
          async (transactionData: CreateTransactionDTO) => {
            // Mock ledger account exists but location does not exist
            mockQuery
              .mockResolvedValueOnce({ rows: [{ id: transactionData.ledgerAccountId }] }) // Ledger account exists
              .mockResolvedValueOnce({ rows: [] }); // Location NOT found

            // Should reject with location not found error
            await expect(transactionService.create(transactionData))
              .rejects
              .toThrow(/Location not found/i);
          }
        ),
        { numRuns: 100 }
      );
    });
  });

  /**
   * Property 4: Ledger Account Assignment Constraint
   * 
   * **Validates: Requirements 2.2**
   * 
   * For any transaction, the transaction must be assigned to exactly one ledger 
   * account, and transactions without a ledger account assignment must be rejected.
   * 
   * This property verifies that:
   * 1. Every created transaction has a ledgerAccountId field
   * 2. The ledgerAccountId is not null or undefined
   * 3. The ledgerAccountId is a non-empty string
   * 4. The transaction is rejected if ledgerAccountId is missing or empty
   * 5. The ledgerAccountId field is always populated and valid
   */
  describe('Property 4: Ledger Account Assignment Constraint', () => {
    // Arbitrary for generating valid UUIDs
    const uuidArbitrary = fc.uuid();

    // Arbitrary for generating valid dates
    const dateArbitrary = fc.date({
      min: new Date('2020-01-01'),
      max: new Date('2030-12-31')
    });

    // Arbitrary for generating positive amounts
    const positiveAmountArbitrary = fc.float({
      min: Math.fround(0.01),
      max: Math.fround(1000000),
      noNaN: true
    });

    // Arbitrary for generating non-empty descriptions
    const descriptionArbitrary = fc.string({
      minLength: 1,
      maxLength: 500
    }).filter(s => s.trim().length > 0);

    // Arbitrary for generating valid transaction data WITH ledger account
    const validTransactionArbitrary = fc.record({
      date: dateArbitrary,
      amount: positiveAmountArbitrary,
      description: descriptionArbitrary,
      ledgerAccountId: uuidArbitrary,
      locationId: uuidArbitrary,
      fiscalYearId: uuidArbitrary,
      createdBy: uuidArbitrary
    });

    it('should ensure all created transactions have exactly one ledger account assignment', async () => {
      await fc.assert(
        fc.asyncProperty(
          validTransactionArbitrary,
          async (transactionData: CreateTransactionDTO) => {
            // Mock successful validation responses
            const createdTransaction = {
              id: 'generated-uuid',
              ...transactionData,
              createdAt: new Date(),
              updatedAt: new Date()
            };

            mockQuery
              .mockResolvedValueOnce({ rows: [{ id: transactionData.ledgerAccountId }] }) // Ledger account exists
              .mockResolvedValueOnce({ rows: [{ id: transactionData.locationId }] }) // Location exists
              .mockResolvedValueOnce({ rows: [{ id: transactionData.fiscalYearId, is_closed: false }] }) // Fiscal year open
              .mockResolvedValueOnce({ rows: [createdTransaction] }) // Create transaction
              .mockResolvedValueOnce({ rows: [{ id: 'audit-log-id' }] }); // Audit log created

            const result = await transactionService.create(transactionData);

            // Property assertions:
            // 1. Transaction has a ledgerAccountId field
            expect(result).toHaveProperty('ledgerAccountId');
            
            // 2. ledgerAccountId is not null or undefined
            expect(result.ledgerAccountId).toBeDefined();
            expect(result.ledgerAccountId).not.toBeNull();
            
            // 3. ledgerAccountId is a non-empty string
            expect(typeof result.ledgerAccountId).toBe('string');
            expect(result.ledgerAccountId.length).toBeGreaterThan(0);
            
            // 4. ledgerAccountId matches the input ledgerAccountId (exactly one assignment)
            expect(result.ledgerAccountId).toBe(transactionData.ledgerAccountId);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should reject transactions without ledger account (missing ledgerAccountId)', async () => {
      await fc.assert(
        fc.asyncProperty(
          validTransactionArbitrary,
          async (transactionData: CreateTransactionDTO) => {
            // Remove ledgerAccountId to test rejection
            const invalidData = {
              ...transactionData,
              ledgerAccountId: undefined as any
            };

            // Should reject before making any database queries
            await expect(transactionService.create(invalidData))
              .rejects
              .toThrow(/Ledger account is required/i);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should reject transactions with empty ledger account string', async () => {
      await fc.assert(
        fc.asyncProperty(
          validTransactionArbitrary,
          async (transactionData: CreateTransactionDTO) => {
            // Set ledgerAccountId to empty string
            const invalidData = {
              ...transactionData,
              ledgerAccountId: ''
            };

            // Should reject before making any database queries
            await expect(transactionService.create(invalidData))
              .rejects
              .toThrow(/Ledger account is required/i);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should reject transactions with whitespace-only ledger account string', async () => {
      await fc.assert(
        fc.asyncProperty(
          validTransactionArbitrary,
          fc.stringMatching(/^\s+$/), // Generate whitespace-only strings
          async (transactionData: CreateTransactionDTO, whitespace: string) => {
            // Set ledgerAccountId to whitespace-only string
            const invalidData = {
              ...transactionData,
              ledgerAccountId: whitespace
            };

            // Should reject before making any database queries
            await expect(transactionService.create(invalidData))
              .rejects
              .toThrow(/Ledger account is required/i);
          }
        ),
        { numRuns: 50 }
      );
    });

    it('should verify ledger account exists before creating transaction', async () => {
      await fc.assert(
        fc.asyncProperty(
          validTransactionArbitrary,
          async (transactionData: CreateTransactionDTO) => {
            // Mock ledger account does not exist
            mockQuery
              .mockResolvedValueOnce({ rows: [] }); // Ledger account NOT found

            // Should reject with ledger account not found error
            await expect(transactionService.create(transactionData))
              .rejects
              .toThrow(/Ledger account not found/i);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should reject transactions with null ledgerAccountId', async () => {
      await fc.assert(
        fc.asyncProperty(
          validTransactionArbitrary,
          async (transactionData: CreateTransactionDTO) => {
            // Set ledgerAccountId to null
            const invalidData = {
              ...transactionData,
              ledgerAccountId: null as any
            };

            // Should reject before making any database queries
            await expect(transactionService.create(invalidData))
              .rejects
              .toThrow(/Ledger account is required/i);
          }
        ),
        { numRuns: 100 }
      );
    });

    it('should ensure ledgerAccountId is always populated in created transactions', async () => {
      await fc.assert(
        fc.asyncProperty(
          fc.array(validTransactionArbitrary, { minLength: 1, maxLength: 20 }),
          async (transactionsData: CreateTransactionDTO[]) => {
            // Create multiple transactions and verify all have ledgerAccountId
            const createdTransactions: Transaction[] = [];

            for (const transactionData of transactionsData) {
              const createdTransaction = {
                id: `generated-uuid-${Math.random()}`,
                ...transactionData,
                createdAt: new Date(),
                updatedAt: new Date()
              };

              mockQuery
                .mockResolvedValueOnce({ rows: [{ id: transactionData.ledgerAccountId }] }) // Ledger account exists
                .mockResolvedValueOnce({ rows: [{ id: transactionData.locationId }] }) // Location exists
                .mockResolvedValueOnce({ rows: [{ id: transactionData.fiscalYearId, is_closed: false }] }) // Fiscal year open
                .mockResolvedValueOnce({ rows: [createdTransaction] }) // Create transaction
                .mockResolvedValueOnce({ rows: [{ id: 'audit-log-id' }] }); // Audit log created

              const result = await transactionService.create(transactionData);
              createdTransactions.push(result);
            }

            // Verify all transactions have valid ledgerAccountId
            createdTransactions.forEach((transaction, index) => {
              expect(transaction.ledgerAccountId).toBeDefined();
              expect(transaction.ledgerAccountId).not.toBeNull();
              expect(typeof transaction.ledgerAccountId).toBe('string');
              expect(transaction.ledgerAccountId.length).toBeGreaterThan(0);
              expect(transaction.ledgerAccountId).toBe(transactionsData[index].ledgerAccountId);
            });
          }
        ),
        { numRuns: 50 }
      );
    });
  });
});
