import { Pool } from 'pg';
import { Location, CreateLocationDTO, UpdateLocationDTO } from '../types/location.types';

/**
 * Location Model
 * 
 * Handles database operations for business locations.
 */
export class LocationModel {
  constructor(private db: Pool) {}

  /**
   * Create a new location
   * @param data - Location creation data
   * @returns Created location
   */
  async create(data: CreateLocationDTO): Promise<Location> {
    const query = `
      INSERT INTO locations (name, address, city, country, is_active)
      VALUES ($1, $2, $3, $4, true)
      RETURNING id, name, address, city, country, is_active, created_at, updated_at
    `;
    
    const values = [
      data.name,
      data.address,
      data.city,
      data.country
    ];
    
    const result = await this.db.query(query, values);
    return this.mapRowToLocation(result.rows[0]);
  }

  /**
   * Find a location by ID
   * @param id - Location ID
   * @returns Location or null if not found
   */
  async findById(id: string): Promise<Location | null> {
    const query = `
      SELECT id, name, address, city, country, is_active, created_at, updated_at
      FROM locations
      WHERE id = $1
    `;
    
    const result = await this.db.query(query, [id]);
    
    if (result.rows.length === 0) {
      return null;
    }
    
    return this.mapRowToLocation(result.rows[0]);
  }

  /**
   * Find all locations
   * @param includeInactive - Whether to include inactive locations
   * @returns Array of locations
   */
  async findAll(includeInactive: boolean = false): Promise<Location[]> {
    const query = includeInactive
      ? `SELECT id, name, address, city, country, is_active, created_at, updated_at
         FROM locations
         ORDER BY name`
      : `SELECT id, name, address, city, country, is_active, created_at, updated_at
         FROM locations
         WHERE is_active = true
         ORDER BY name`;
    
    const result = await this.db.query(query);
    return result.rows.map(row => this.mapRowToLocation(row));
  }

  /**
   * Update a location
   * @param id - Location ID
   * @param data - Update data
   * @returns Updated location
   */
  async update(id: string, data: UpdateLocationDTO): Promise<Location> {
    const updates: string[] = [];
    const values: any[] = [];
    let paramCount = 1;

    if (data.name !== undefined) {
      updates.push(`name = $${paramCount++}`);
      values.push(data.name);
    }
    if (data.address !== undefined) {
      updates.push(`address = $${paramCount++}`);
      values.push(data.address);
    }
    if (data.city !== undefined) {
      updates.push(`city = $${paramCount++}`);
      values.push(data.city);
    }
    if (data.country !== undefined) {
      updates.push(`country = $${paramCount++}`);
      values.push(data.country);
    }
    if (data.isActive !== undefined) {
      updates.push(`is_active = $${paramCount++}`);
      values.push(data.isActive);
    }

    if (updates.length === 0) {
      throw new Error('No fields to update');
    }

    updates.push(`updated_at = CURRENT_TIMESTAMP`);
    values.push(id);

    const query = `
      UPDATE locations
      SET ${updates.join(', ')}
      WHERE id = $${paramCount}
      RETURNING id, name, address, city, country, is_active, created_at, updated_at
    `;

    const result = await this.db.query(query, values);
    
    if (result.rows.length === 0) {
      throw new Error('Location not found');
    }
    
    return this.mapRowToLocation(result.rows[0]);
  }

  /**
   * Delete a location
   * @param id - Location ID
   */
  async delete(id: string): Promise<void> {
    const query = `DELETE FROM locations WHERE id = $1`;
    await this.db.query(query, [id]);
  }

  /**
   * Deactivate a location (soft delete)
   * @param id - Location ID
   */
  async deactivate(id: string): Promise<Location> {
    return this.update(id, { isActive: false });
  }

  /**
   * Map database row to Location object
   */
  private mapRowToLocation(row: any): Location {
    return {
      id: row.id,
      name: row.name,
      address: row.address,
      city: row.city,
      country: row.country,
      isActive: row.is_active,
      createdAt: row.created_at,
      updatedAt: row.updated_at
    };
  }
}
