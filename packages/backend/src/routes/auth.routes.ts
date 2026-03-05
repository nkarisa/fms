import { Router, Request, Response } from 'express';
import { Pool } from 'pg';
import { AuthService } from '../services/auth.service';
import { LoginDTO, CreateUserDTO, UserRole } from '../types/user.types';
import { authenticate, authorize } from '../middleware/auth.middleware';

export function createAuthRouter(db: Pool): Router {
  const router = Router();
  const authService = new AuthService(db);

  /**
   * POST /api/auth/login
   * Authenticate user and return JWT token
   */
  router.post('/login', async (req: Request, res: Response) => {
    try {
      const credentials: LoginDTO = req.body;
      
      if (!credentials.username || !credentials.password) {
        res.status(400).json({
          error: {
            code: 'VALIDATION_ERROR',
            message: 'Username and password are required',
            timestamp: new Date().toISOString()
          }
        });
        return;
      }
      
      const authResponse = await authService.login(credentials);
      
      res.json(authResponse);
    } catch (error) {
      if (error instanceof Error) {
        res.status(401).json({
          error: {
            code: 'AUTHENTICATION_FAILED',
            message: error.message,
            timestamp: new Date().toISOString()
          }
        });
      } else {
        res.status(500).json({
          error: {
            code: 'INTERNAL_ERROR',
            message: 'An unexpected error occurred',
            timestamp: new Date().toISOString()
          }
        });
      }
    }
  });

  /**
   * POST /api/auth/register
   * Register a new user (admin only)
   */
  router.post(
    '/register',
    authenticate,
    authorize(UserRole.ADMINISTRATOR),
    async (req: Request, res: Response) => {
      try {
        const userData: CreateUserDTO = req.body;
        
        // Validate required fields
        if (!userData.username || !userData.password || !userData.email || !userData.role) {
          res.status(400).json({
            error: {
              code: 'VALIDATION_ERROR',
              message: 'Username, password, email, and role are required',
              timestamp: new Date().toISOString()
            }
          });
          return;
        }
        
        // Validate role
        if (!Object.values(UserRole).includes(userData.role)) {
          res.status(400).json({
            error: {
              code: 'VALIDATION_ERROR',
              message: 'Invalid role',
              details: {
                validRoles: Object.values(UserRole)
              },
              timestamp: new Date().toISOString()
            }
          });
          return;
        }
        
        const user = await authService.register(userData);
        
        res.status(201).json(user);
      } catch (error) {
        if (error instanceof Error) {
          res.status(400).json({
            error: {
              code: 'REGISTRATION_FAILED',
              message: error.message,
              timestamp: new Date().toISOString()
            }
          });
        } else {
          res.status(500).json({
            error: {
              code: 'INTERNAL_ERROR',
              message: 'An unexpected error occurred',
              timestamp: new Date().toISOString()
            }
          });
        }
      }
    }
  );

  /**
   * GET /api/auth/me
   * Get current authenticated user's information
   */
  router.get('/me', authenticate, async (req: Request, res: Response) => {
    try {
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
      
      const user = await authService.getUserById(req.user.userId);
      
      if (!user) {
        res.status(404).json({
          error: {
            code: 'USER_NOT_FOUND',
            message: 'User not found',
            timestamp: new Date().toISOString()
          }
        });
        return;
      }
      
      res.json(user);
    } catch (error) {
      res.status(500).json({
        error: {
          code: 'INTERNAL_ERROR',
          message: 'An unexpected error occurred',
          timestamp: new Date().toISOString()
        }
      });
    }
  });

  return router;
}
