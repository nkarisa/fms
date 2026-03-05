import { Pool } from 'pg';
import * as fs from 'fs';
import * as path from 'path';

/**
 * Database Migration Runner
 * 
 * This utility runs SQL migration scripts against the PostgreSQL database.
 * It supports both forward migrations and rollbacks.
 */

interface MigrationConfig {
  host: string;
  port: number;
  database: string;
  user: string;
  password: string;
}

class MigrationRunner {
  private pool: Pool;
  private migrationsDir: string;

  constructor(config: MigrationConfig) {
    this.pool = new Pool(config);
    this.migrationsDir = path.join(__dirname, 'migrations');
  }

  /**
   * Run a specific migration file
   */
  async runMigration(migrationFile: string): Promise<void> {
    const migrationPath = path.join(this.migrationsDir, migrationFile);
    
    if (!fs.existsSync(migrationPath)) {
      throw new Error(`Migration file not found: ${migrationFile}`);
    }

    const sql = fs.readFileSync(migrationPath, 'utf-8');
    
    console.log(`Running migration: ${migrationFile}`);
    
    try {
      await this.pool.query(sql);
      console.log(`✓ Migration completed: ${migrationFile}`);
    } catch (error) {
      console.error(`✗ Migration failed: ${migrationFile}`);
      throw error;
    }
  }

  /**
   * Run all migrations in order
   */
  async runAllMigrations(): Promise<void> {
    const files = fs.readdirSync(this.migrationsDir)
      .filter(f => f.endsWith('.sql') && !f.includes('rollback'))
      .sort();

    console.log(`Found ${files.length} migration(s) to run`);

    for (const file of files) {
      await this.runMigration(file);
    }

    console.log('All migrations completed successfully');
  }

  /**
   * Rollback a specific migration
   */
  async rollbackMigration(migrationNumber: string): Promise<void> {
    const rollbackFile = `${migrationNumber}_rollback.sql`;
    const rollbackPath = path.join(this.migrationsDir, rollbackFile);

    if (!fs.existsSync(rollbackPath)) {
      throw new Error(`Rollback file not found: ${rollbackFile}`);
    }

    const sql = fs.readFileSync(rollbackPath, 'utf-8');
    
    console.log(`Rolling back migration: ${rollbackFile}`);
    
    try {
      await this.pool.query(sql);
      console.log(`✓ Rollback completed: ${rollbackFile}`);
    } catch (error) {
      console.error(`✗ Rollback failed: ${rollbackFile}`);
      throw error;
    }
  }

  /**
   * Test database connection
   */
  async testConnection(): Promise<void> {
    try {
      const result = await this.pool.query('SELECT NOW()');
      console.log('✓ Database connection successful');
      console.log(`  Server time: ${result.rows[0].now}`);
    } catch (error) {
      console.error('✗ Database connection failed');
      throw error;
    }
  }

  /**
   * Close database connection pool
   */
  async close(): Promise<void> {
    await this.pool.end();
  }
}

/**
 * Load configuration from environment variables
 */
function loadConfig(): MigrationConfig {
  return {
    host: process.env.DB_HOST || 'localhost',
    port: parseInt(process.env.DB_PORT || '5432', 10),
    database: process.env.DB_NAME || 'financial_management',
    user: process.env.DB_USER || 'postgres',
    password: process.env.DB_PASSWORD || 'postgres',
  };
}

/**
 * Main CLI entry point
 */
async function main() {
  const command = process.argv[2];
  const arg = process.argv[3];

  const config = loadConfig();
  const runner = new MigrationRunner(config);

  try {
    console.log('Financial Management System - Database Migration Tool');
    console.log('=====================================================\n');
    console.log(`Database: ${config.database}@${config.host}:${config.port}\n`);

    await runner.testConnection();
    console.log();

    switch (command) {
      case 'up':
        if (arg) {
          await runner.runMigration(arg);
        } else {
          await runner.runAllMigrations();
        }
        break;

      case 'down':
        if (!arg) {
          console.error('Error: Migration number required for rollback');
          console.log('Usage: npm run migrate down <migration_number>');
          process.exit(1);
        }
        await runner.rollbackMigration(arg);
        break;

      case 'test':
        console.log('Connection test completed successfully');
        break;

      default:
        console.log('Usage:');
        console.log('  npm run migrate up [migration_file]  - Run all or specific migration');
        console.log('  npm run migrate down <migration_num> - Rollback specific migration');
        console.log('  npm run migrate test                 - Test database connection');
        console.log('\nExamples:');
        console.log('  npm run migrate up                   - Run all migrations');
        console.log('  npm run migrate up 001_create_schema.sql');
        console.log('  npm run migrate down 001');
        process.exit(1);
    }

    await runner.close();
    console.log('\nDone.');
    process.exit(0);
  } catch (error) {
    console.error('\nError:', error instanceof Error ? error.message : error);
    await runner.close();
    process.exit(1);
  }
}

// Run if called directly
if (require.main === module) {
  main();
}

export { MigrationRunner, MigrationConfig };
