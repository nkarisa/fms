import { Request, Response, NextFunction } from 'express';
import { verifyToken } from '../utils/jwt.utils';
import { JWTPayload, UserRole } from '../types/user.types';

// Extend Express Request to include user information
declare global {
  namespace Express {
    interface Request {
      user?: JWTPayload;
    }
  }
}

/**
 * Middleware to authenticate requests using JWT token
 * Extracts token from Authorization header and verifies it
 */
export function authenticate(req: Request, res: Response, next: NextFunction): void {
  try {
    const authHeader = req.headers.authorization;
    
    if (!authHeader) {
      res.status(401).json({
        error: {
          code: 'AUTHENTICATION_REQUIRED',
          message: 'Authentication required',
          timestamp: new Date().toISOString()
        }
      });
      return;
    }
    
    // Extract token from "Bearer <token>" format
    const parts = authHeader.split(' ');
    
    if (parts.length !== 2 || parts[0] !== 'Bearer') {
      res.status(401).json({
        error: {
          code: 'INVALID_TOKEN_FORMAT',
          message: 'Invalid token format. Expected: Bearer <token>',
          timestamp: new Date().toISOString()
        }
      });
      return;
    }
    
    const token = parts[1];
    
    // Verify token
    const payload = verifyToken(token);
    
    // Attach user info to request
    req.user = payload;
    
    next();
  } catch (error) {
    if (error instanceof Error) {
      res.status(401).json({
        error: {
          code: 'INVALID_TOKEN',
          message: error.message,
          timestamp: new Date().toISOString()
        }
      });
    } else {
      res.status(401).json({
        error: {
          code: 'AUTHENTICATION_FAILED',
          message: 'Authentication failed',
          timestamp: new Date().toISOString()
        }
      });
    }
  }
}

/**
 * Middleware factory to authorize requests based on user roles
 * @param allowedRoles - Array of roles that are allowed to access the endpoint
 * @returns Express middleware function
 */
export function authorize(...allowedRoles: UserRole[]) {
  return (req: Request, res: Response, next: NextFunction): void => {
    if (!req.user) {
      res.status(401).json({
        error: {
          code: 'AUTHENTICATION_REQUIRED',
          message: 'Authentication required',
          timestamp: new Date().toISOString()
        }
      });
      return;
    }
    
    if (!allowedRoles.includes(req.user.role)) {
      res.status(403).json({
        error: {
          code: 'INSUFFICIENT_PERMISSIONS',
          message: 'You do not have permission to access this resource',
          details: {
            requiredRoles: allowedRoles,
            userRole: req.user.role
          },
          timestamp: new Date().toISOString()
        }
      });
      return;
    }
    
    next();
  };
}

/**
 * Check if user has any of the specified roles
 * @param userRole - User's role
 * @param allowedRoles - Array of allowed roles
 * @returns True if user has one of the allowed roles
 */
export function hasRole(userRole: UserRole, ...allowedRoles: UserRole[]): boolean {
  return allowedRoles.includes(userRole);
}

/**
 * Check if user is an administrator
 * @param userRole - User's role
 * @returns True if user is an administrator
 */
export function isAdmin(userRole: UserRole): boolean {
  return userRole === UserRole.ADMINISTRATOR;
}
