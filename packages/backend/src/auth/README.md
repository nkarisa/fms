# Authentication and Authorization Infrastructure

This directory contains the authentication and authorization infrastructure for the Financial Management System.

## Overview

The authentication system uses JWT (JSON Web Tokens) for stateless authentication and bcrypt for secure password hashing. Role-based access control (RBAC) is implemented through middleware to restrict access to endpoints based on user roles.

## Components

### 1. User Types (`types/user.types.ts`)

Defines TypeScript interfaces and enums for user-related data:

- `UserRole`: Enum defining available roles (ADMINISTRATOR, ACCOUNTANT, PAYROLL_ADMINISTRATOR, ASSET_MANAGER, EMPLOYEE)
- `User`: Complete user entity interface
- `CreateUserDTO`: Data transfer object for user creation
- `LoginDTO`: Login credentials interface
- `JWTPayload`: JWT token payload structure
- `AuthResponse`: Authentication response structure

### 2. Password Utilities (`utils/password.utils.ts`)

Provides bcrypt-based password hashing and comparison:

- `hashPassword(password: string)`: Hash a plain text password
- `comparePassword(password: string, hash: string)`: Compare password with hash

**Security Features:**
- Uses bcrypt with 10 salt rounds
- Generates unique salt for each password
- Resistant to rainbow table attacks

### 3. JWT Utilities (`utils/jwt.utils.ts`)

Handles JWT token generation and validation:

- `generateToken(payload)`: Generate a signed JWT token
- `verifyToken(token)`: Verify and decode a JWT token
- `decodeToken(token)`: Decode token without verification (debugging)

**Configuration:**
- `JWT_SECRET`: Secret key for signing tokens (from environment)
- `JWT_EXPIRES_IN`: Token expiration time (default: 24h)

### 4. User Model (`models/user.model.ts`)

Database operations for user management:

- `create(data)`: Create a new user
- `findByUsername(username)`: Find user by username
- `findById(id)`: Find user by ID
- `updateLastLogin(id)`: Update last login timestamp
- `updateRole(id, role)`: Update user role
- `deactivate(id)`: Deactivate a user account

### 5. Authentication Service (`services/auth.service.ts`)

Business logic for authentication:

- `login(credentials)`: Authenticate user and return JWT token
- `register(data)`: Register a new user
- `getUserById(id)`: Get user information

**Features:**
- Validates credentials
- Checks if user account is active
- Updates last login timestamp
- Returns user info without password hash

### 6. Authentication Middleware (`middleware/auth.middleware.ts`)

Express middleware for protecting routes:

- `authenticate`: Verify JWT token and attach user to request
- `authorize(...roles)`: Check if user has required role(s)
- `hasRole(userRole, ...allowedRoles)`: Helper to check roles
- `isAdmin(userRole)`: Helper to check admin role

**Usage Example:**
```typescript
// Protect route with authentication
router.get('/protected', authenticate, handler);

// Protect route with role-based authorization
router.post('/admin-only', authenticate, authorize(UserRole.ADMINISTRATOR), handler);

// Multiple allowed roles
router.get('/reports', authenticate, authorize(UserRole.ADMINISTRATOR, UserRole.ACCOUNTANT), handler);
```

### 7. Authentication Routes (`routes/auth.routes.ts`)

API endpoints for authentication:

- `POST /api/auth/login`: Authenticate and get JWT token
- `POST /api/auth/register`: Register new user (admin only)
- `GET /api/auth/me`: Get current user information

## User Roles

The system supports five user roles with different permissions:

1. **ADMINISTRATOR**: Full system access, can manage users
2. **ACCOUNTANT**: Manage transactions, ledgers, and financial reports
3. **PAYROLL_ADMINISTRATOR**: Manage payroll processing and employee data
4. **ASSET_MANAGER**: Manage assets and depreciation
5. **EMPLOYEE**: Limited access to personal information and leave requests

## API Usage

### Login

```bash
POST /api/auth/login
Content-Type: application/json

{
  "username": "john.doe",
  "password": "securePassword123"
}

Response:
{
  "token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
  "user": {
    "id": "123e4567-e89b-12d3-a456-426614174000",
    "username": "john.doe",
    "email": "john@example.com",
    "role": "ACCOUNTANT"
  }
}
```

### Register User (Admin Only)

```bash
POST /api/auth/register
Authorization: Bearer <admin-token>
Content-Type: application/json

{
  "username": "jane.smith",
  "password": "securePassword456",
  "email": "jane@example.com",
  "role": "ACCOUNTANT",
  "employeeId": "emp-123" // optional
}

Response:
{
  "id": "456e7890-e89b-12d3-a456-426614174001",
  "username": "jane.smith",
  "email": "jane@example.com",
  "role": "ACCOUNTANT",
  "employeeId": "emp-123",
  "isActive": true,
  "createdAt": "2024-01-15T10:30:00Z",
  "updatedAt": "2024-01-15T10:30:00Z"
}
```

### Get Current User

```bash
GET /api/auth/me
Authorization: Bearer <token>

Response:
{
  "id": "123e4567-e89b-12d3-a456-426614174000",
  "username": "john.doe",
  "email": "john@example.com",
  "role": "ACCOUNTANT",
  "isActive": true,
  "lastLoginAt": "2024-01-15T10:30:00Z",
  "createdAt": "2024-01-14T08:00:00Z",
  "updatedAt": "2024-01-15T10:30:00Z"
}
```

### Using Protected Endpoints

Include the JWT token in the Authorization header:

```bash
GET /api/protected-endpoint
Authorization: Bearer <token>
```

## Error Responses

### Authentication Errors (401)

```json
{
  "error": {
    "code": "AUTHENTICATION_REQUIRED",
    "message": "Authentication required",
    "timestamp": "2024-01-15T10:30:00Z"
  }
}
```

### Authorization Errors (403)

```json
{
  "error": {
    "code": "INSUFFICIENT_PERMISSIONS",
    "message": "You do not have permission to access this resource",
    "details": {
      "requiredRoles": ["ADMINISTRATOR"],
      "userRole": "EMPLOYEE"
    },
    "timestamp": "2024-01-15T10:30:00Z"
  }
}
```

### Invalid Credentials (401)

```json
{
  "error": {
    "code": "AUTHENTICATION_FAILED",
    "message": "Invalid username or password",
    "timestamp": "2024-01-15T10:30:00Z"
  }
}
```

## Security Best Practices

1. **JWT Secret**: Always use a strong, random secret in production (set via `JWT_SECRET` environment variable)
2. **Password Requirements**: Implement password complexity requirements in your application
3. **Token Expiration**: Tokens expire after 24 hours by default (configurable via `JWT_EXPIRES_IN`)
4. **HTTPS**: Always use HTTPS in production to protect tokens in transit
5. **Token Storage**: Store tokens securely on the client (e.g., httpOnly cookies or secure storage)
6. **Rate Limiting**: Implement rate limiting on login endpoints to prevent brute force attacks
7. **Account Lockout**: Consider implementing account lockout after multiple failed login attempts

## Testing

Unit tests are provided for all authentication components:

- `password.utils.test.ts`: Password hashing and comparison tests
- `jwt.utils.test.ts`: JWT token generation and validation tests
- `auth.middleware.test.ts`: Authentication and authorization middleware tests

Run tests:
```bash
npm run test:unit
```

## Environment Variables

Required environment variables:

```env
JWT_SECRET=your-secret-key-change-in-production
JWT_EXPIRES_IN=24h
```

## Database Schema

The authentication system uses the `users` table:

```sql
CREATE TABLE users (
  id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
  username VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  email VARCHAR(255) NOT NULL,
  role VARCHAR(50) NOT NULL,
  employee_id UUID REFERENCES employees(id),
  is_active BOOLEAN DEFAULT true,
  last_login_at TIMESTAMP,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_user_role CHECK (role IN ('ADMINISTRATOR', 'ACCOUNTANT', 'PAYROLL_ADMINISTRATOR', 'ASSET_MANAGER', 'EMPLOYEE'))
);
```

## Future Enhancements

- Refresh token mechanism for long-lived sessions
- Two-factor authentication (2FA)
- Password reset functionality
- Session management and token revocation
- OAuth2 integration for third-party authentication
- Audit logging for authentication events
