import { Pool } from 'pg';
import { UserModel } from '../models/user.model';
import { LoginDTO, AuthResponse, CreateUserDTO, User } from '../types/user.types';
import { comparePassword } from '../utils/password.utils';
import { generateToken } from '../utils/jwt.utils';

export class AuthService {
  private userModel: UserModel;

  constructor(db: Pool) {
    this.userModel = new UserModel(db);
  }

  /**
   * Authenticate a user with username and password
   * @param credentials - Login credentials
   * @returns Authentication response with token and user info
   * @throws Error if authentication fails
   */
  async login(credentials: LoginDTO): Promise<AuthResponse> {
    const user = await this.userModel.findByUsername(credentials.username);
    
    if (!user) {
      throw new Error('Invalid username or password');
    }
    
    if (!user.isActive) {
      throw new Error('User account is inactive');
    }
    
    const isPasswordValid = await comparePassword(credentials.password, user.passwordHash);
    
    if (!isPasswordValid) {
      throw new Error('Invalid username or password');
    }
    
    // Update last login timestamp
    await this.userModel.updateLastLogin(user.id);
    
    // Generate JWT token
    const token = generateToken({
      userId: user.id,
      username: user.username,
      role: user.role
    });
    
    return {
      token,
      user: {
        id: user.id,
        username: user.username,
        email: user.email,
        role: user.role
      }
    };
  }

  /**
   * Register a new user
   * @param data - User registration data
   * @returns Created user (without password hash)
   */
  async register(data: CreateUserDTO): Promise<Omit<User, 'passwordHash'>> {
    // Check if username already exists
    const existingUser = await this.userModel.findByUsername(data.username);
    
    if (existingUser) {
      throw new Error('Username already exists');
    }
    
    const user = await this.userModel.create(data);
    
    // Return user without password hash
    const { passwordHash, ...userWithoutPassword } = user;
    return userWithoutPassword;
  }

  /**
   * Get user by ID
   * @param id - User ID
   * @returns User without password hash
   */
  async getUserById(id: string): Promise<Omit<User, 'passwordHash'> | null> {
    const user = await this.userModel.findById(id);
    
    if (!user) {
      return null;
    }
    
    const { passwordHash, ...userWithoutPassword } = user;
    return userWithoutPassword;
  }
}
