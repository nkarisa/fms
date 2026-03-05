import { Request, Response, NextFunction } from 'express';
import { authenticate, authorize, hasRole, isAdmin } from './auth.middleware';
import { generateToken } from '../utils/jwt.utils';
import { UserRole } from '../types/user.types';

describe('Auth Middleware', () => {
  let mockRequest: Partial<Request>;
  let mockResponse: Partial<Response>;
  let nextFunction: NextFunction;

  beforeEach(() => {
    mockRequest = {
      headers: {}
    };
    mockResponse = {
      status: jest.fn().mockReturnThis(),
      json: jest.fn().mockReturnThis()
    };
    nextFunction = jest.fn();
  });

  describe('authenticate', () => {
    it('should authenticate valid token and attach user to request', () => {
      const token = generateToken({
        userId: '123',
        username: 'testuser',
        role: UserRole.ACCOUNTANT
      });
      
      mockRequest.headers = {
        authorization: `Bearer ${token}`
      };
      
      authenticate(mockRequest as Request, mockResponse as Response, nextFunction);
      
      expect(nextFunction).toHaveBeenCalled();
      expect(mockRequest.user).toBeDefined();
      expect(mockRequest.user?.userId).toBe('123');
      expect(mockRequest.user?.username).toBe('testuser');
      expect(mockRequest.user?.role).toBe(UserRole.ACCOUNTANT);
    });

    it('should reject request without authorization header', () => {
      authenticate(mockRequest as Request, mockResponse as Response, nextFunction);
      
      expect(mockResponse.status).toHaveBeenCalledWith(401);
      expect(mockResponse.json).toHaveBeenCalledWith(
        expect.objectContaining({
          error: expect.objectContaining({
            code: 'AUTHENTICATION_REQUIRED'
          })
        })
      );
      expect(nextFunction).not.toHaveBeenCalled();
    });

    it('should reject request with invalid token format', () => {
      mockRequest.headers = {
        authorization: 'InvalidFormat token123'
      };
      
      authenticate(mockRequest as Request, mockResponse as Response, nextFunction);
      
      expect(mockResponse.status).toHaveBeenCalledWith(401);
      expect(mockResponse.json).toHaveBeenCalledWith(
        expect.objectContaining({
          error: expect.objectContaining({
            code: 'INVALID_TOKEN_FORMAT'
          })
        })
      );
      expect(nextFunction).not.toHaveBeenCalled();
    });

    it('should reject request with missing Bearer prefix', () => {
      const token = generateToken({
        userId: '123',
        username: 'testuser',
        role: UserRole.ACCOUNTANT
      });
      
      mockRequest.headers = {
        authorization: token
      };
      
      authenticate(mockRequest as Request, mockResponse as Response, nextFunction);
      
      expect(mockResponse.status).toHaveBeenCalledWith(401);
      expect(nextFunction).not.toHaveBeenCalled();
    });

    it('should reject request with invalid token', () => {
      mockRequest.headers = {
        authorization: 'Bearer invalid.token.here'
      };
      
      authenticate(mockRequest as Request, mockResponse as Response, nextFunction);
      
      expect(mockResponse.status).toHaveBeenCalledWith(401);
      expect(mockResponse.json).toHaveBeenCalledWith(
        expect.objectContaining({
          error: expect.objectContaining({
            code: 'INVALID_TOKEN'
          })
        })
      );
      expect(nextFunction).not.toHaveBeenCalled();
    });
  });

  describe('authorize', () => {
    it('should allow access for user with correct role', () => {
      mockRequest.user = {
        userId: '123',
        username: 'testuser',
        role: UserRole.ADMINISTRATOR
      };
      
      const middleware = authorize(UserRole.ADMINISTRATOR);
      middleware(mockRequest as Request, mockResponse as Response, nextFunction);
      
      expect(nextFunction).toHaveBeenCalled();
      expect(mockResponse.status).not.toHaveBeenCalled();
    });

    it('should allow access for user with one of multiple allowed roles', () => {
      mockRequest.user = {
        userId: '123',
        username: 'testuser',
        role: UserRole.ACCOUNTANT
      };
      
      const middleware = authorize(UserRole.ADMINISTRATOR, UserRole.ACCOUNTANT);
      middleware(mockRequest as Request, mockResponse as Response, nextFunction);
      
      expect(nextFunction).toHaveBeenCalled();
      expect(mockResponse.status).not.toHaveBeenCalled();
    });

    it('should deny access for user without correct role', () => {
      mockRequest.user = {
        userId: '123',
        username: 'testuser',
        role: UserRole.EMPLOYEE
      };
      
      const middleware = authorize(UserRole.ADMINISTRATOR);
      middleware(mockRequest as Request, mockResponse as Response, nextFunction);
      
      expect(mockResponse.status).toHaveBeenCalledWith(403);
      expect(mockResponse.json).toHaveBeenCalledWith(
        expect.objectContaining({
          error: expect.objectContaining({
            code: 'INSUFFICIENT_PERMISSIONS'
          })
        })
      );
      expect(nextFunction).not.toHaveBeenCalled();
    });

    it('should deny access for unauthenticated request', () => {
      const middleware = authorize(UserRole.ADMINISTRATOR);
      middleware(mockRequest as Request, mockResponse as Response, nextFunction);
      
      expect(mockResponse.status).toHaveBeenCalledWith(401);
      expect(nextFunction).not.toHaveBeenCalled();
    });
  });

  describe('hasRole', () => {
    it('should return true if user has one of the allowed roles', () => {
      expect(hasRole(UserRole.ADMINISTRATOR, UserRole.ADMINISTRATOR)).toBe(true);
      expect(hasRole(UserRole.ACCOUNTANT, UserRole.ADMINISTRATOR, UserRole.ACCOUNTANT)).toBe(true);
    });

    it('should return false if user does not have any of the allowed roles', () => {
      expect(hasRole(UserRole.EMPLOYEE, UserRole.ADMINISTRATOR)).toBe(false);
      expect(hasRole(UserRole.EMPLOYEE, UserRole.ADMINISTRATOR, UserRole.ACCOUNTANT)).toBe(false);
    });
  });

  describe('isAdmin', () => {
    it('should return true for administrator role', () => {
      expect(isAdmin(UserRole.ADMINISTRATOR)).toBe(true);
    });

    it('should return false for non-administrator roles', () => {
      expect(isAdmin(UserRole.ACCOUNTANT)).toBe(false);
      expect(isAdmin(UserRole.PAYROLL_ADMINISTRATOR)).toBe(false);
      expect(isAdmin(UserRole.ASSET_MANAGER)).toBe(false);
      expect(isAdmin(UserRole.EMPLOYEE)).toBe(false);
    });
  });
});
