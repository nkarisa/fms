/**
 * Report Types
 * 
 * Type definitions for financial reports in the Financial Management System.
 */

/**
 * Report filters for date range and location filtering
 * Used across all financial reports
 */
export interface ReportFilters {
  startDate?: Date;
  endDate?: Date;
  locationIds?: string[];
}

/**
 * Validation result for report filters
 */
export interface ReportFilterValidationResult {
  isValid: boolean;
  errors: string[];
}

/**
 * Report metadata containing applied filters
 */
export interface ReportMetadata {
  generatedAt: Date;
  filters: {
    startDate: Date;
    endDate: Date;
    locationIds: string[];
    locationNames?: string[];
  };
}

/**
 * Base report interface
 */
export interface Report {
  metadata: ReportMetadata;
}
