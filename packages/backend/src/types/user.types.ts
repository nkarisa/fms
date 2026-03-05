export enum UserRole {
  ADMINISTRATOR = 'ADMINISTRATOR',
  ACCOUNTANT = 'ACCOUNTANT',
  PAYROLL_ADMINISTRATOR = 'PAYROLL_ADMINISTRATOR',
  ASSET_MANAGER = 'ASSET_MANAGER',
  EMPLOYEE = 'EMPLOYEE'
}

export interface User {
  id: string;
  username: string;
  passwordHash: string;
  email: string;
  role: UserRole;
  employeeId?: string;
  isActive: boolean;
  lastLoginAt?: Date;
  createdAt: Date;
  updatedAt: Date;
}

export interface CreateUserDTO {
  username: string;
  password: string;
  email: string;
  role: UserRole;
  employeeId?: string;
}

export interface LoginDTO {
  username: string;
  password: string;
}

export interface JWTPayload {
  userId: string;
  username: string;
  role: UserRole;
  iat?: number;
  exp?: number;
}

export interface AuthResponse {
  token: string;
  user: {
    id: string;
    username: string;
    email: string;
    role: UserRole;
  };
}
