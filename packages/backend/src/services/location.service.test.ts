import { Pool } from 'pg';
import { LocationService } from './location.service';
import { CreateLocationDTO, UpdateLocationDTO } from '../types/location.types';

describe('LocationService', () => {
  let pool: Pool;
  let locationService: LocationService;

  beforeAll(() => {
    // Create a mock pool for validation tests
    pool = {} as Pool;
    locationService = new LocationService(pool);
  });

  describe('validateLocation', () => {
    it('should validate a valid CreateLocationDTO', () => {
      const data: CreateLocationDTO = {
        name: 'Main Office',
        address: '123 Main St',
        city: 'New York',
        country: 'USA'
      };

      const result = locationService.validateLocation(data);
      expect(result.isValid).toBe(true);
      expect(result.errors).toHaveLength(0);
    });

    it('should reject location with missing name', () => {
      const data = {
        address: '123 Main St',
        city: 'New York',
        country: 'USA'
      } as CreateLocationDTO;

      const result = locationService.validateLocation(data);
      expect(result.isValid).toBe(false);
      expect(result.errors).toContain('Name is required');
    });

    it('should reject location with empty name', () => {
      const data: CreateLocationDTO = {
        name: '',
        address: '123 Main St',
        city: 'New York',
        country: 'USA'
      };

      const result = locationService.validateLocation(data);
      expect(result.isValid).toBe(false);
      expect(result.errors).toContain('Name is required and cannot be empty');
    });

    it('should reject location with missing address', () => {
      const data = {
        name: 'Main Office',
        city: 'New York',
        country: 'USA'
      } as CreateLocationDTO;

      const result = locationService.validateLocation(data);
      expect(result.isValid).toBe(false);
      expect(result.errors).toContain('Address is required');
    });

    it('should reject location with empty address', () => {
      const data: CreateLocationDTO = {
        name: 'Main Office',
        address: '   ',
        city: 'New York',
        country: 'USA'
      };

      const result = locationService.validateLocation(data);
      expect(result.isValid).toBe(false);
      expect(result.errors).toContain('Address is required and cannot be empty');
    });

    it('should reject location with missing city', () => {
      const data = {
        name: 'Main Office',
        address: '123 Main St',
        country: 'USA'
      } as CreateLocationDTO;

      const result = locationService.validateLocation(data);
      expect(result.isValid).toBe(false);
      expect(result.errors).toContain('City is required');
    });

    it('should reject location with empty city', () => {
      const data: CreateLocationDTO = {
        name: 'Main Office',
        address: '123 Main St',
        city: '',
        country: 'USA'
      };

      const result = locationService.validateLocation(data);
      expect(result.isValid).toBe(false);
      expect(result.errors).toContain('City is required and cannot be empty');
    });

    it('should reject location with missing country', () => {
      const data = {
        name: 'Main Office',
        address: '123 Main St',
        city: 'New York'
      } as CreateLocationDTO;

      const result = locationService.validateLocation(data);
      expect(result.isValid).toBe(false);
      expect(result.errors).toContain('Country is required');
    });

    it('should reject location with empty country', () => {
      const data: CreateLocationDTO = {
        name: 'Main Office',
        address: '123 Main St',
        city: 'New York',
        country: ''
      };

      const result = locationService.validateLocation(data);
      expect(result.isValid).toBe(false);
      expect(result.errors).toContain('Country is required and cannot be empty');
    });

    it('should reject location with multiple missing fields', () => {
      const data = {
        name: 'Main Office'
      } as CreateLocationDTO;

      const result = locationService.validateLocation(data);
      expect(result.isValid).toBe(false);
      expect(result.errors.length).toBeGreaterThan(1);
    });

    it('should validate UpdateLocationDTO with partial fields', () => {
      const data: UpdateLocationDTO = {
        name: 'Updated Office'
      };

      const result = locationService.validateLocation(data, true);
      expect(result.isValid).toBe(true);
      expect(result.errors).toHaveLength(0);
    });

    it('should reject UpdateLocationDTO with empty name', () => {
      const data: UpdateLocationDTO = {
        name: ''
      };

      const result = locationService.validateLocation(data, true);
      expect(result.isValid).toBe(false);
      expect(result.errors).toContain('Name is required and cannot be empty');
    });
  });

  // CRUD tests require a properly configured database
  // These tests should be run in an integration test environment
  describe.skip('CRUD operations (requires database)', () => {
    let realPool: Pool;
    let realLocationService: LocationService;
    let createdLocationId: string;

    beforeAll(() => {
      realPool = new Pool({
        host: process.env.DB_HOST || 'localhost',
        port: parseInt(process.env.DB_PORT || '5432', 10),
        database: process.env.DB_NAME || 'financial_management',
        user: process.env.DB_USER || 'postgres',
        password: process.env.DB_PASSWORD || 'postgres',
      });
      realLocationService = new LocationService(realPool);
    });

    afterAll(async () => {
      await realPool.end();
    });

    it('should create a new location', async () => {
      const data: CreateLocationDTO = {
        name: 'Test Location',
        address: '456 Test Ave',
        city: 'Test City',
        country: 'Test Country'
      };

      const location = await realLocationService.createLocation(data);
      
      expect(location).toBeDefined();
      expect(location.id).toBeDefined();
      expect(location.name).toBe(data.name);
      expect(location.address).toBe(data.address);
      expect(location.city).toBe(data.city);
      expect(location.country).toBe(data.country);
      expect(location.isActive).toBe(true);
      expect(location.createdAt).toBeDefined();
      expect(location.updatedAt).toBeDefined();

      createdLocationId = location.id;
    });

    it('should throw error when creating location with invalid data', async () => {
      const data = {
        name: '',
        address: '456 Test Ave',
        city: 'Test City',
        country: 'Test Country'
      };

      await expect(realLocationService.createLocation(data)).rejects.toThrow('Validation failed');
    });

    it('should get location by ID', async () => {
      const location = await realLocationService.getLocationById(createdLocationId);
      
      expect(location).toBeDefined();
      expect(location?.id).toBe(createdLocationId);
      expect(location?.name).toBe('Test Location');
    });

    it('should return null for non-existent location', async () => {
      const location = await realLocationService.getLocationById('00000000-0000-0000-0000-000000000000');
      expect(location).toBeNull();
    });

    it('should get all locations', async () => {
      const locations = await realLocationService.getAllLocations();
      
      expect(Array.isArray(locations)).toBe(true);
      expect(locations.length).toBeGreaterThan(0);
      expect(locations.some(loc => loc.id === createdLocationId)).toBe(true);
    });

    it('should update a location', async () => {
      const updateData: UpdateLocationDTO = {
        name: 'Updated Test Location',
        city: 'Updated City'
      };

      const updatedLocation = await realLocationService.updateLocation(createdLocationId, updateData);
      
      expect(updatedLocation.name).toBe(updateData.name);
      expect(updatedLocation.city).toBe(updateData.city);
      expect(updatedLocation.address).toBe('456 Test Ave'); // Unchanged
      expect(updatedLocation.country).toBe('Test Country'); // Unchanged
    });

    it('should throw error when updating with invalid data', async () => {
      const updateData: UpdateLocationDTO = {
        name: ''
      };

      await expect(
        realLocationService.updateLocation(createdLocationId, updateData)
      ).rejects.toThrow('Validation failed');
    });

    it('should deactivate a location', async () => {
      const deactivatedLocation = await realLocationService.deactivateLocation(createdLocationId);
      
      expect(deactivatedLocation.isActive).toBe(false);
    });

    it('should not include inactive locations by default', async () => {
      const locations = await realLocationService.getAllLocations(false);
      
      expect(locations.some(loc => loc.id === createdLocationId)).toBe(false);
    });

    it('should include inactive locations when requested', async () => {
      const locations = await realLocationService.getAllLocations(true);
      
      expect(locations.some(loc => loc.id === createdLocationId)).toBe(true);
    });

    it('should delete a location', async () => {
      await realLocationService.deleteLocation(createdLocationId);
      
      const location = await realLocationService.getLocationById(createdLocationId);
      expect(location).toBeNull();
    });
  });
});
