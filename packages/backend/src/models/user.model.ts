import { Pool } from 'pg';
import { User, CreateUserDTO, UserRole } from '../types/user.types';
import { hashPassword } from '../utils/password.utils';

export class UserModel {
  constructor(private db: Pool) {}

  /**
   * Create a new user
   * @param data - User creation data
   * @returns Created user
   */
  async create(data: CreateUserDTO): Promise<User> {
    const passwordHash = await hashPassword(data.password);
    
    const query = `
      INSERT INTO users (username, password_hash, email, role, employee_id, is_active)
      VALUES ($1, $2, $3, $4, $5, true)
      RETURNING id, username, password_hash, email, role, employee_id, is_active, 
                last_login_at, created_at, updated_at
    `;
    
    const values = [
      data.username,
      passwordHash,
      data.email,
      data.role,
      data.employeeId || null
    ];
    
    const result = await this.db.query(query, values);
    return this.mapRowToUser(result.rows[0]);
  }

  /**
   * Find a user by username
   * @param username - Username to search for
   * @returns User or null if not found
   */
  async findByUsername(username: string): Promise<User | null> {
    const query = `
      SELECT id, username, password_hash, email, role, employee_id, is_active,
             last_login_at, created_at, updated_at
      FROM users
      WHERE username = $1
    `;
    
    const result = await this.db.query(query, [username]);
    
    if (result.rows.length === 0) {
      return null;
    }
    
    return this.mapRowToUser(result.rows[0]);
  }

  /**
   * Find a user by ID
   * @param id - User ID
   * @returns User or null if not found
   */
  async findById(id: string): Promise<User | null> {
    const query = `
      SELECT id, username, password_hash, email, role, employee_id, is_active,
             last_login_at, created_at, updated_at
      FROM users
      WHERE id = $1
    `;
    
    const result = await this.db.query(query, [id]);
    
    if (result.rows.length === 0) {
      return null;
    }
    
    return this.mapRowToUser(result.rows[0]);
  }

  /**
   * Update user's last login timestamp
   * @param id - User ID
   */
  async updateLastLogin(id: string): Promise<void> {
    const query = `
      UPDATE users
      SET last_login_at = CURRENT_TIMESTAMP
      WHERE id = $1
    `;
    
    await this.db.query(query, [id]);
  }

  /**
   * Update user role
   * @param id - User ID
   * @param role - New role
   */
  async updateRole(id: string, role: UserRole): Promise<User> {
    const query = `
      UPDATE users
      SET role = $1, updated_at = CURRENT_TIMESTAMP
      WHERE id = $2
      RETURNING id, username, password_hash, email, role, employee_id, is_active,
                last_login_at, created_at, updated_at
    `;
    
    const result = await this.db.query(query, [role, id]);
    
    if (result.rows.length === 0) {
      throw new Error('User not found');
    }
    
    return this.mapRowToUser(result.rows[0]);
  }

  /**
   * Deactivate a user
   * @param id - User ID
   */
  async deactivate(id: string): Promise<void> {
    const query = `
      UPDATE users
      SET is_active = false, updated_at = CURRENT_TIMESTAMP
      WHERE id = $1
    `;
    
    await this.db.query(query, [id]);
  }

  /**
   * Map database row to User object
   */
  private mapRowToUser(row: any): User {
    return {
      id: row.id,
      username: row.username,
      passwordHash: row.password_hash,
      email: row.email,
      role: row.role as UserRole,
      employeeId: row.employee_id,
      isActive: row.is_active,
      lastLoginAt: row.last_login_at,
      createdAt: row.created_at,
      updatedAt: row.updated_at
    };
  }
}
