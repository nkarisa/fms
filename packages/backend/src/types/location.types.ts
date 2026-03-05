/**
 * Location Types
 * 
 * Type definitions for business locations in the Financial Management System.
 */

/**
 * Location entity representing a physical business location
 */
export interface Location {
  id: string;
  name: string;
  address: string;
  city: string;
  country: string;
  isActive: boolean;
  createdAt: Date;
  updatedAt: Date;
}

/**
 * DTO for creating a new location
 */
export interface CreateLocationDTO {
  name: string;
  address: string;
  city: string;
  country: string;
}

/**
 * DTO for updating an existing location
 */
export interface UpdateLocationDTO {
  name?: string;
  address?: string;
  city?: string;
  country?: string;
  isActive?: boolean;
}

/**
 * Validation result for location operations
 */
export interface LocationValidationResult {
  isValid: boolean;
  errors: string[];
}
