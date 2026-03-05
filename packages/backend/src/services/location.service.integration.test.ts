/**
 * Integration tests for LocationService
 * 
 * These tests require a properly configured PostgreSQL database.
 * Run these tests with: npm run test:integration
 * 
 * Prerequisites:
 * 1. PostgreSQL database running
 * 2. Database migrations applied
 * 3. .env file configured with correct database credentials
 */

import { Pool } from 'pg';
import { LocationService } from './location.service';
import { CreateLocationDTO, UpdateLocationDTO } from '../types/location.types';

describe('LocationService Integration Tests', () => {
  let pool: Pool;
  let locationService: LocationService;
  let createdLocationId: string;

  beforeAll(() => {
    pool = new Pool({
      host: process.env.DB_HOST || 'localhost',
      port: parseInt(process.env.DB_PORT || '5432', 10),
      database: process.env.DB_NAME || 'financial_management',
      user: process.env.DB_USER || 'postgres',
      password: process.env.DB_PASSWORD || 'postgres',
    });
    locationService = new LocationService(pool);
  });

  afterAll(async () => {
    await pool.end();
  });

  describe('CRUD operations', () => {
    it('should create a new location', async () => {
      const data: CreateLocationDTO = {
        name: 'Test Location',
        address: '456 Test Ave',
        city: 'Test City',
        country: 'Test Country'
      };

      const location = await locationService.createLocation(data);
      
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

      await expect(locationService.createLocation(data)).rejects.toThrow('Validation failed');
    });

    it('should get location by ID', async () => {
      const location = await locationService.getLocationById(createdLocationId);
      
      expect(location).toBeDefined();
      expect(location?.id).toBe(createdLocationId);
      expect(location?.name).toBe('Test Location');
    });

    it('should return null for non-existent location', async () => {
      const location = await locationService.getLocationById('00000000-0000-0000-0000-000000000000');
      expect(location).toBeNull();
    });

    it('should get all locations', async () => {
      const locations = await locationService.getAllLocations();
      
      expect(Array.isArray(locations)).toBe(true);
      expect(locations.length).toBeGreaterThan(0);
      expect(locations.some(loc => loc.id === createdLocationId)).toBe(true);
    });

    it('should update a location', async () => {
      const updateData: UpdateLocationDTO = {
        name: 'Updated Test Location',
        city: 'Updated City'
      };

      const updatedLocation = await locationService.updateLocation(createdLocationId, updateData);
      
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
        locationService.updateLocation(createdLocationId, updateData)
      ).rejects.toThrow('Validation failed');
    });

    it('should deactivate a location', async () => {
      const deactivatedLocation = await locationService.deactivateLocation(createdLocationId);
      
      expect(deactivatedLocation.isActive).toBe(false);
    });

    it('should not include inactive locations by default', async () => {
      const locations = await locationService.getAllLocations(false);
      
      expect(locations.some(loc => loc.id === createdLocationId)).toBe(false);
    });

    it('should include inactive locations when requested', async () => {
      const locations = await locationService.getAllLocations(true);
      
      expect(locations.some(loc => loc.id === createdLocationId)).toBe(true);
    });

    it('should delete a location', async () => {
      await locationService.deleteLocation(createdLocationId);
      
      const location = await locationService.getLocationById(createdLocationId);
      expect(location).toBeNull();
    });
  });
});
