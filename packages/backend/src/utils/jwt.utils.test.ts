import { generateToken, verifyToken, decodeToken } from './jwt.utils';
import { UserRole } from '../types/user.types';

describe('JWT Utils', () => {
  const mockPayload = {
    userId: '123e4567-e89b-12d3-a456-426614174000',
    username: 'testuser',
    role: UserRole.ACCOUNTANT
  };

  describe('generateToken', () => {
    it('should generate a valid JWT token', () => {
      const token = generateToken(mockPayload);
      
      expect(token).toBeDefined();
      expect(typeof token).toBe('string');
      expect(token.split('.').length).toBe(3); // JWT has 3 parts
    });

    it('should generate tokens with valid structure', () => {
      const token1 = generateToken(mockPayload);
      const token2 = generateToken(mockPayload);
      
      // Both tokens should have valid JWT structure
      expect(token1.split('.').length).toBe(3);
      expect(token2.split('.').length).toBe(3);
      
      // Tokens may be the same if generated in the same second
      // but both should decode to the same payload
      const decoded1 = verifyToken(token1);
      const decoded2 = verifyToken(token2);
      
      expect(decoded1.userId).toBe(mockPayload.userId);
      expect(decoded2.userId).toBe(mockPayload.userId);
    });
  });

  describe('verifyToken', () => {
    it('should verify and decode a valid token', () => {
      const token = generateToken(mockPayload);
      const decoded = verifyToken(token);
      
      expect(decoded.userId).toBe(mockPayload.userId);
      expect(decoded.username).toBe(mockPayload.username);
      expect(decoded.role).toBe(mockPayload.role);
      expect(decoded.iat).toBeDefined();
      expect(decoded.exp).toBeDefined();
    });

    it('should throw error for invalid token', () => {
      const invalidToken = 'invalid.token.here';
      
      expect(() => verifyToken(invalidToken)).toThrow('Invalid token');
    });

    it('should throw error for malformed token', () => {
      const malformedToken = 'not-a-jwt-token';
      
      expect(() => verifyToken(malformedToken)).toThrow('Invalid token');
    });

    it('should throw error for empty token', () => {
      expect(() => verifyToken('')).toThrow();
    });
  });

  describe('decodeToken', () => {
    it('should decode a valid token without verification', () => {
      const token = generateToken(mockPayload);
      const decoded = decodeToken(token);
      
      expect(decoded).not.toBeNull();
      expect(decoded?.userId).toBe(mockPayload.userId);
      expect(decoded?.username).toBe(mockPayload.username);
      expect(decoded?.role).toBe(mockPayload.role);
    });

    it('should return null for invalid token', () => {
      const invalidToken = 'invalid.token.here';
      const decoded = decodeToken(invalidToken);
      
      expect(decoded).toBeNull();
    });

    it('should decode token even if signature is invalid', () => {
      const token = generateToken(mockPayload);
      // Tamper with the token by changing the last character
      const tamperedToken = token.slice(0, -1) + 'X';
      
      // decodeToken doesn't verify signature, so it should still decode
      const decoded = decodeToken(tamperedToken);
      
      expect(decoded).not.toBeNull();
    });
  });

  describe('Token expiration', () => {
    it('should include expiration time in token', () => {
      const token = generateToken(mockPayload);
      const decoded = verifyToken(token);
      
      expect(decoded.exp).toBeDefined();
      expect(decoded.iat).toBeDefined();
      expect(decoded.exp).toBeGreaterThan(decoded.iat!);
    });
  });
});
