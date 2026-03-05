import { Pool } from 'pg';
import { ReportService } from './report.service';
import { ReportFilters } from '../types/report.types';

describe('ReportService', () => {
  let reportService: ReportService;
  let mockDb: jest.Mocked<Pool>;
  let mockQuery: jest.Mock;

  beforeEach(() => {
    mockQuery = jest.fn();
    mockDb = {
      query: mockQuery
    } as any;
    reportService = new ReportService(mockDb);
  });

  describe('validateFilters', () => {
    it('should validate filters with valid date range', () => {
      const filters: ReportFilters = {
        startDate: new Date('2024-01-01'),
        endDate: new Date('2024-12-31')
      };

      const result = reportService.validateFilters(filters);

      expect(result.isValid).toBe(true);
      expect(result.errors).toHaveLength(0);
    });

    it('should reject filters with start date after end date (Requirement 15.1)', () => {
      const filters: ReportFilters = {
        startDate: new Date('2024-12-31'),
        endDate: new Date('2024-01-01')
      };

      const result = reportService.validateFilters(filters);

      expect(result.isValid).toBe(false);
      expect(result.errors).toContain('Start date must be before or equal to end date');
    });

    it('should accept filters with equal start and end dates', () => {
      const filters: ReportFilters = {
        startDate: new Date('2024-06-15'),
        endDate: new Date('2024-06-15')
      };

      const result = reportService.validateFilters(filters);

      expect(result.isValid).toBe(true);
      expect(result.errors).toHaveLength(0);
    });

    it('should validate location ID format', () => {
      const filters: ReportFilters = {
        locationIds: ['123e4567-e89b-12d3-a456-426614174000']
      };

      const result = reportService.validateFilters(filters);

      expect(result.isValid).toBe(true);
      expect(result.errors).toHaveLength(0);
    });

    it('should reject invalid location ID format', () => {
      const filters: ReportFilters = {
        locationIds: ['invalid-id', 'another-bad-id']
      };

      const result = reportService.validateFilters(filters);

      expect(result.isValid).toBe(false);
      expect(result.errors[0]).toContain('Invalid location ID format');
    });

    it('should accept empty filters', () => {
      const filters: ReportFilters = {};

      const result = reportService.validateFilters(filters);

      expect(result.isValid).toBe(true);
      expect(result.errors).toHaveLength(0);
    });
  });

  describe('applyDefaultFilters', () => {
    it('should default to current fiscal year when no dates specified (Requirement 15.3)', async () => {
      const fiscalYearStart = new Date('2024-01-01');
      const fiscalYearEnd = new Date('2024-12-31');

      mockQuery
        .mockResolvedValueOnce({
          rows: [{
            start_date: fiscalYearStart,
            end_date: fiscalYearEnd
          }]
        })
        .mockResolvedValueOnce({
          rows: [
            { id: 'loc-1' },
            { id: 'loc-2' }
          ]
        });

      const filters: ReportFilters = {};
      const result = await reportService.applyDefaultFilters(filters);

      expect(result.startDate).toEqual(fiscalYearStart);
      expect(result.endDate).toEqual(fiscalYearEnd);
    });

    it('should include all active locations when none specified (Requirement 15.4)', async () => {
      mockQuery
        .mockResolvedValueOnce({
          rows: [{
            start_date: new Date('2024-01-01'),
            end_date: new Date('2024-12-31')
          }]
        })
        .mockResolvedValueOnce({
          rows: [
            { id: 'loc-1' },
            { id: 'loc-2' },
            { id: 'loc-3' }
          ]
        });

      const filters: ReportFilters = {};
      const result = await reportService.applyDefaultFilters(filters);

      expect(result.locationIds).toEqual(['loc-1', 'loc-2', 'loc-3']);
    });

    it('should preserve provided date range', async () => {
      const customStart = new Date('2024-03-01');
      const customEnd = new Date('2024-06-30');

      mockQuery.mockResolvedValueOnce({
        rows: [
          { id: 'loc-1' }
        ]
      });

      const filters: ReportFilters = {
        startDate: customStart,
        endDate: customEnd
      };
      const result = await reportService.applyDefaultFilters(filters);

      expect(result.startDate).toEqual(customStart);
      expect(result.endDate).toEqual(customEnd);
    });

    it('should preserve provided location IDs', async () => {
      mockQuery.mockResolvedValueOnce({
        rows: [{
          start_date: new Date('2024-01-01'),
          end_date: new Date('2024-12-31')
        }]
      });

      const filters: ReportFilters = {
        locationIds: ['specific-loc-1', 'specific-loc-2']
      };
      const result = await reportService.applyDefaultFilters(filters);

      expect(result.locationIds).toEqual(['specific-loc-1', 'specific-loc-2']);
    });

    it('should fallback to current calendar year if no fiscal year exists', async () => {
      mockQuery
        .mockResolvedValueOnce({ rows: [] }) // No fiscal year
        .mockResolvedValueOnce({
          rows: [{ id: 'loc-1' }]
        });

      const filters: ReportFilters = {};
      const result = await reportService.applyDefaultFilters(filters);

      const now = new Date();
      expect(result.startDate.getFullYear()).toBe(now.getFullYear());
      expect(result.startDate.getMonth()).toBe(0); // January
      expect(result.endDate.getFullYear()).toBe(now.getFullYear());
      expect(result.endDate.getMonth()).toBe(11); // December
    });
  });

  describe('getCurrentFiscalYear', () => {
    it('should return current open fiscal year', async () => {
      const fiscalYearStart = new Date('2024-01-01');
      const fiscalYearEnd = new Date('2024-12-31');

      mockQuery.mockResolvedValueOnce({
        rows: [{
          start_date: fiscalYearStart,
          end_date: fiscalYearEnd
        }]
      });

      const result = await reportService.getCurrentFiscalYear();

      expect(result.startDate).toEqual(fiscalYearStart);
      expect(result.endDate).toEqual(fiscalYearEnd);
      expect(mockQuery).toHaveBeenCalledWith(
        expect.stringContaining('WHERE is_closed = false')
      );
    });

    it('should fallback to current calendar year if no fiscal year defined', async () => {
      mockQuery.mockResolvedValueOnce({ rows: [] });

      const result = await reportService.getCurrentFiscalYear();

      const now = new Date();
      expect(result.startDate.getFullYear()).toBe(now.getFullYear());
      expect(result.endDate.getFullYear()).toBe(now.getFullYear());
    });
  });

  describe('getAllActiveLocationIds', () => {
    it('should return all active location IDs', async () => {
      mockQuery.mockResolvedValueOnce({
        rows: [
          { id: 'loc-1' },
          { id: 'loc-2' },
          { id: 'loc-3' }
        ]
      });

      const result = await reportService.getAllActiveLocationIds();

      expect(result).toEqual(['loc-1', 'loc-2', 'loc-3']);
      expect(mockQuery).toHaveBeenCalledWith(
        expect.stringContaining('WHERE is_active = true')
      );
    });

    it('should return empty array if no active locations', async () => {
      mockQuery.mockResolvedValueOnce({ rows: [] });

      const result = await reportService.getAllActiveLocationIds();

      expect(result).toEqual([]);
    });
  });

  describe('getLocationNames', () => {
    it('should return location names for given IDs', async () => {
      mockQuery.mockResolvedValueOnce({
        rows: [
          { name: 'Location A' },
          { name: 'Location B' }
        ]
      });

      const result = await reportService.getLocationNames(['loc-1', 'loc-2']);

      expect(result).toEqual(['Location A', 'Location B']);
    });

    it('should return empty array for empty input', async () => {
      const result = await reportService.getLocationNames([]);

      expect(result).toEqual([]);
      expect(mockQuery).not.toHaveBeenCalled();
    });
  });

  describe('createReportMetadata', () => {
    it('should create metadata with filters and location names (Requirement 15.5)', async () => {
      const filters = {
        startDate: new Date('2024-01-01'),
        endDate: new Date('2024-12-31'),
        locationIds: ['loc-1', 'loc-2']
      };

      mockQuery.mockResolvedValueOnce({
        rows: [
          { name: 'Main Office' },
          { name: 'Branch Office' }
        ]
      });

      const result = await reportService.createReportMetadata(filters);

      expect(result.generatedAt).toBeInstanceOf(Date);
      expect(result.filters.startDate).toEqual(filters.startDate);
      expect(result.filters.endDate).toEqual(filters.endDate);
      expect(result.filters.locationIds).toEqual(filters.locationIds);
      expect(result.filters.locationNames).toEqual(['Main Office', 'Branch Office']);
    });
  });

  describe('buildFilterWhereClause', () => {
    it('should build WHERE clause with date range and locations', () => {
      const filters = {
        startDate: new Date('2024-01-01'),
        endDate: new Date('2024-12-31'),
        locationIds: ['loc-1', 'loc-2']
      };

      const result = reportService.buildFilterWhereClause(filters);

      expect(result.whereClause).toContain('WHERE');
      expect(result.whereClause).toContain('t.date >= $1');
      expect(result.whereClause).toContain('t.date <= $2');
      expect(result.whereClause).toContain('t.location_id = ANY($3)');
      expect(result.values).toEqual([
        filters.startDate,
        filters.endDate,
        filters.locationIds
      ]);
    });

    it('should build WHERE clause with date range only when no locations', () => {
      const filters = {
        startDate: new Date('2024-01-01'),
        endDate: new Date('2024-12-31'),
        locationIds: []
      };

      const result = reportService.buildFilterWhereClause(filters);

      expect(result.whereClause).toContain('WHERE');
      expect(result.whereClause).toContain('t.date >= $1');
      expect(result.whereClause).toContain('t.date <= $2');
      expect(result.whereClause).not.toContain('location_id');
      expect(result.values).toEqual([
        filters.startDate,
        filters.endDate
      ]);
    });

    it('should support custom parameter offset', () => {
      const filters = {
        startDate: new Date('2024-01-01'),
        endDate: new Date('2024-12-31'),
        locationIds: ['loc-1']
      };

      const result = reportService.buildFilterWhereClause(filters, 5);

      expect(result.whereClause).toContain('$5');
      expect(result.whereClause).toContain('$6');
      expect(result.whereClause).toContain('$7');
    });
  });
});
