import { Pool } from 'pg';
import { 
  ReportFilters, 
  ReportFilterValidationResult,
  ReportMetadata 
} from '../types/report.types';

/**
 * Report Service
 * 
 * Business logic layer for financial report generation.
 * Provides common utilities for report filtering, validation, and default values.
 * 
 * Validates: Requirements 15.1, 15.3, 15.4
 */
export class ReportService {
  constructor(private db: Pool) {}

  /**
   * Validate report filters
   * Ensures date ranges are valid and locations exist
   * 
   * @param filters - Report filters to validate
   * @returns Validation result
   */
  validateFilters(filters: ReportFilters): ReportFilterValidationResult {
    const errors: string[] = [];

    // Validate date range if both dates are provided
    if (filters.startDate && filters.endDate) {
      if (filters.startDate > filters.endDate) {
        errors.push('Start date must be before or equal to end date');
      }
    }

    // Validate that dates are valid Date objects
    if (filters.startDate) {
      if (!(filters.startDate instanceof Date) || isNaN(filters.startDate.getTime())) {
        errors.push('Start date must be a valid date');
      }
    }

    if (filters.endDate) {
      if (!(filters.endDate instanceof Date) || isNaN(filters.endDate.getTime())) {
        errors.push('End date must be a valid date');
      }
    }

    // Validate location IDs format if provided
    if (filters.locationIds && filters.locationIds.length > 0) {
      const uuidRegex = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
      const invalidIds = filters.locationIds.filter(id => !uuidRegex.test(id));
      if (invalidIds.length > 0) {
        errors.push(`Invalid location ID format: ${invalidIds.join(', ')}`);
      }
    }

    return {
      isValid: errors.length === 0,
      errors
    };
  }

  /**
   * Apply default values to report filters
   * 
   * Requirement 15.3: When no date range is specified, default to current fiscal year
   * Requirement 15.4: When no location is specified, include all locations
   * 
   * @param filters - Report filters (may be partial)
   * @returns Complete filters with defaults applied
   */
  async applyDefaultFilters(filters: ReportFilters): Promise<Required<ReportFilters>> {
    const result: Required<ReportFilters> = {
      startDate: filters.startDate || new Date(),
      endDate: filters.endDate || new Date(),
      locationIds: filters.locationIds || []
    };

    // If no date range specified, default to current fiscal year
    if (!filters.startDate || !filters.endDate) {
      const fiscalYear = await this.getCurrentFiscalYear();
      result.startDate = fiscalYear.startDate;
      result.endDate = fiscalYear.endDate;
    }

    // If no locations specified, include all active locations
    if (!filters.locationIds || filters.locationIds.length === 0) {
      result.locationIds = await this.getAllActiveLocationIds();
    }

    return result;
  }

  /**
   * Get the current fiscal year date range
   * 
   * @returns Object with startDate and endDate of current fiscal year
   */
  async getCurrentFiscalYear(): Promise<{ startDate: Date; endDate: Date }> {
    const query = `
      SELECT start_date, end_date
      FROM fiscal_years
      WHERE is_closed = false
      ORDER BY start_date DESC
      LIMIT 1
    `;

    const result = await this.db.query(query);

    if (result.rows.length === 0) {
      // Fallback: use current calendar year if no fiscal year is defined
      const now = new Date();
      const startDate = new Date(now.getFullYear(), 0, 1); // January 1st
      const endDate = new Date(now.getFullYear(), 11, 31); // December 31st
      return { startDate, endDate };
    }

    return {
      startDate: result.rows[0].start_date,
      endDate: result.rows[0].end_date
    };
  }

  /**
   * Get all active location IDs
   * 
   * @returns Array of active location IDs
   */
  async getAllActiveLocationIds(): Promise<string[]> {
    const query = `
      SELECT id
      FROM locations
      WHERE is_active = true
      ORDER BY name
    `;

    const result = await this.db.query(query);
    return result.rows.map(row => row.id);
  }

  /**
   * Get location names for given IDs
   * Used for report metadata display
   * 
   * @param locationIds - Array of location IDs
   * @returns Array of location names
   */
  async getLocationNames(locationIds: string[]): Promise<string[]> {
    if (locationIds.length === 0) {
      return [];
    }

    const query = `
      SELECT name
      FROM locations
      WHERE id = ANY($1)
      ORDER BY name
    `;

    const result = await this.db.query(query, [locationIds]);
    return result.rows.map(row => row.name);
  }

  /**
   * Create report metadata with applied filters
   * 
   * Requirement 15.5: Display applied filters on all generated reports
   * 
   * @param filters - Applied report filters
   * @returns Report metadata object
   */
  async createReportMetadata(filters: Required<ReportFilters>): Promise<ReportMetadata> {
    const locationNames = await this.getLocationNames(filters.locationIds);

    return {
      generatedAt: new Date(),
      filters: {
        startDate: filters.startDate,
        endDate: filters.endDate,
        locationIds: filters.locationIds,
        locationNames
      }
    };
  }

  /**
   * Build SQL WHERE clause for filtering transactions by date range and locations
   * 
   * @param filters - Report filters
   * @param paramOffset - Starting parameter number for SQL placeholders
   * @returns Object with WHERE clause and parameter values
   */
  buildFilterWhereClause(
    filters: Required<ReportFilters>,
    paramOffset: number = 1
  ): { whereClause: string; values: any[] } {
    const conditions: string[] = [];
    const values: any[] = [];
    let paramCount = paramOffset;

    // Date range filter
    conditions.push(`t.date >= $${paramCount++}`);
    values.push(filters.startDate);

    conditions.push(`t.date <= $${paramCount++}`);
    values.push(filters.endDate);

    // Location filter
    if (filters.locationIds.length > 0) {
      conditions.push(`t.location_id = ANY($${paramCount++})`);
      values.push(filters.locationIds);
    }

    const whereClause = conditions.length > 0 ? `WHERE ${conditions.join(' AND ')}` : '';

    return { whereClause, values };
  }
}
