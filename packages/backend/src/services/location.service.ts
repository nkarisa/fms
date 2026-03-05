import { Pool } from 'pg';
import { LocationModel } from '../models/location.model';
import { 
  Location, 
  CreateLocationDTO, 
  UpdateLocationDTO,
  LocationValidationResult 
} from '../types/location.types';

/**
 * Location Service
 * 
 * Business logic layer for location management.
 * Handles validation and orchestrates location operations.
 */
export class LocationService {
  private locationModel: LocationModel;

  constructor(db: Pool) {
    this.locationModel = new LocationModel(db);
  }

  /**
   * Validate location data for required fields
   * Validates: Requirements 1.1, 13.5
   * @param data - Location data to validate
   * @param isUpdate - Whether this is an update operation (partial validation)
   * @returns Validation result
   */
  validateLocation(data: CreateLocationDTO | UpdateLocationDTO, isUpdate: boolean = false): LocationValidationResult {
    const errors: string[] = [];

    // Check if this is an update by looking for optional fields
    const isUpdateOperation = isUpdate || 'isActive' in data;

    // For CreateLocationDTO, all fields are required
    if ('name' in data) {
      if (data.name !== undefined && (!data.name || data.name.trim().length === 0)) {
        errors.push('Name is required and cannot be empty');
      }
    } else if (!isUpdateOperation) {
      errors.push('Name is required');
    }

    if ('address' in data) {
      if (data.address !== undefined && (!data.address || data.address.trim().length === 0)) {
        errors.push('Address is required and cannot be empty');
      }
    } else if (!isUpdateOperation) {
      errors.push('Address is required');
    }

    if ('city' in data) {
      if (data.city !== undefined && (!data.city || data.city.trim().length === 0)) {
        errors.push('City is required and cannot be empty');
      }
    } else if (!isUpdateOperation) {
      errors.push('City is required');
    }

    if ('country' in data) {
      if (data.country !== undefined && (!data.country || data.country.trim().length === 0)) {
        errors.push('Country is required and cannot be empty');
      }
    } else if (!isUpdateOperation) {
      errors.push('Country is required');
    }

    return {
      isValid: errors.length === 0,
      errors
    };
  }

  /**
   * Create a new location
   * @param data - Location creation data
   * @returns Created location
   * @throws Error if validation fails
   */
  async createLocation(data: CreateLocationDTO): Promise<Location> {
    // Validate required fields
    const validation = this.validateLocation(data);
    if (!validation.isValid) {
      throw new Error(`Validation failed: ${validation.errors.join(', ')}`);
    }

    return await this.locationModel.create(data);
  }

  /**
   * Get location by ID
   * @param id - Location ID
   * @returns Location or null if not found
   */
  async getLocationById(id: string): Promise<Location | null> {
    return await this.locationModel.findById(id);
  }

  /**
   * Get all locations
   * @param includeInactive - Whether to include inactive locations
   * @returns Array of locations
   */
  async getAllLocations(includeInactive: boolean = false): Promise<Location[]> {
    return await this.locationModel.findAll(includeInactive);
  }

  /**
   * Update a location
   * @param id - Location ID
   * @param data - Update data
   * @returns Updated location
   * @throws Error if validation fails or location not found
   */
  async updateLocation(id: string, data: UpdateLocationDTO): Promise<Location> {
    // Validate provided fields (partial validation for updates)
    const validation = this.validateLocation(data, true);
    if (!validation.isValid) {
      throw new Error(`Validation failed: ${validation.errors.join(', ')}`);
    }

    return await this.locationModel.update(id, data);
  }

  /**
   * Delete a location
   * @param id - Location ID
   */
  async deleteLocation(id: string): Promise<void> {
    await this.locationModel.delete(id);
  }

  /**
   * Deactivate a location (soft delete)
   * @param id - Location ID
   * @returns Deactivated location
   */
  async deactivateLocation(id: string): Promise<Location> {
    return await this.locationModel.deactivate(id);
  }
}
