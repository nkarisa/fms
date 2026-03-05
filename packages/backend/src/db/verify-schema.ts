import { Pool } from 'pg';
import { loadDatabaseConfig } from './connection';

/**
 * Schema Verification Script
 * 
 * Verifies that all expected tables, indexes, and constraints exist
 * after running migrations.
 */

interface TableInfo {
  table_name: string;
  column_count: number;
}

interface IndexInfo {
  table_name: string;
  index_name: string;
}

interface ConstraintInfo {
  table_name: string;
  constraint_name: string;
  constraint_type: string;
}

const EXPECTED_TABLES = [
  'locations',
  'fiscal_years',
  'users',
  'ledgers',
  'ledger_accounts',
  'transactions',
  'assets',
  'employees',
  'payroll_runs',
  'payroll_run_details',
  'payroll_deductions',
  'employee_deductions',
  'severance_balances',
  'leave_requests',
  'leave_balances',
  'audit_logs',
];

async function verifySchema() {
  const config = loadDatabaseConfig();
  const pool = new Pool(config);

  console.log('Financial Management System - Schema Verification');
  console.log('=================================================\n');
  console.log(`Database: ${config.database}@${config.host}:${config.port}\n`);

  try {
    // Test connection
    await pool.query('SELECT NOW()');
    console.log('✓ Database connection successful\n');

    // Check tables
    console.log('Checking tables...');
    const tablesResult = await pool.query<TableInfo>(`
      SELECT 
        table_name,
        COUNT(column_name) as column_count
      FROM information_schema.columns
      WHERE table_schema = 'public'
      GROUP BY table_name
      ORDER BY table_name
    `);

    const foundTables = tablesResult.rows.map(r => r.table_name);
    const missingTables = EXPECTED_TABLES.filter(t => !foundTables.includes(t));
    const extraTables = foundTables.filter(t => !EXPECTED_TABLES.includes(t));

    console.log(`  Found ${foundTables.length} tables:`);
    tablesResult.rows.forEach(row => {
      console.log(`    - ${row.table_name} (${row.column_count} columns)`);
    });

    if (missingTables.length > 0) {
      console.log(`\n  ✗ Missing tables: ${missingTables.join(', ')}`);
    } else {
      console.log('\n  ✓ All expected tables present');
    }

    if (extraTables.length > 0) {
      console.log(`  ⚠ Extra tables: ${extraTables.join(', ')}`);
    }

    // Check indexes
    console.log('\nChecking indexes...');
    const indexesResult = await pool.query<IndexInfo>(`
      SELECT 
        tablename as table_name,
        indexname as index_name
      FROM pg_indexes
      WHERE schemaname = 'public'
      ORDER BY tablename, indexname
    `);

    console.log(`  Found ${indexesResult.rows.length} indexes`);
    
    // Group by table
    const indexesByTable = indexesResult.rows.reduce((acc, row) => {
      if (!acc[row.table_name]) {
        acc[row.table_name] = [];
      }
      acc[row.table_name].push(row.index_name);
      return acc;
    }, {} as Record<string, string[]>);

    Object.entries(indexesByTable).forEach(([table, indexes]) => {
      console.log(`    ${table}: ${indexes.length} indexes`);
    });

    // Check constraints
    console.log('\nChecking constraints...');
    const constraintsResult = await pool.query<ConstraintInfo>(`
      SELECT 
        tc.table_name,
        tc.constraint_name,
        tc.constraint_type
      FROM information_schema.table_constraints tc
      WHERE tc.table_schema = 'public'
      ORDER BY tc.table_name, tc.constraint_type
    `);

    const constraintsByType = constraintsResult.rows.reduce((acc, row) => {
      if (!acc[row.constraint_type]) {
        acc[row.constraint_type] = 0;
      }
      acc[row.constraint_type]++;
      return acc;
    }, {} as Record<string, number>);

    console.log(`  Found ${constraintsResult.rows.length} constraints:`);
    Object.entries(constraintsByType).forEach(([type, count]) => {
      console.log(`    - ${type}: ${count}`);
    });

    // Check triggers
    console.log('\nChecking triggers...');
    const triggersResult = await pool.query(`
      SELECT 
        event_object_table as table_name,
        trigger_name
      FROM information_schema.triggers
      WHERE trigger_schema = 'public'
      ORDER BY event_object_table
    `);

    console.log(`  Found ${triggersResult.rows.length} triggers`);
    triggersResult.rows.forEach(row => {
      console.log(`    - ${row.table_name}: ${row.trigger_name}`);
    });

    // Check extensions
    console.log('\nChecking extensions...');
    const extensionsResult = await pool.query(`
      SELECT extname FROM pg_extension WHERE extname = 'uuid-ossp'
    `);

    if (extensionsResult.rows.length > 0) {
      console.log('  ✓ uuid-ossp extension installed');
    } else {
      console.log('  ✗ uuid-ossp extension NOT installed');
    }

    // Summary
    console.log('\n=================================================');
    console.log('Schema Verification Summary:');
    console.log(`  Tables: ${foundTables.length}/${EXPECTED_TABLES.length}`);
    console.log(`  Indexes: ${indexesResult.rows.length}`);
    console.log(`  Constraints: ${constraintsResult.rows.length}`);
    console.log(`  Triggers: ${triggersResult.rows.length}`);
    
    if (missingTables.length === 0 && extensionsResult.rows.length > 0) {
      console.log('\n✓ Schema verification PASSED');
    } else {
      console.log('\n✗ Schema verification FAILED');
      process.exit(1);
    }

  } catch (error) {
    console.error('\n✗ Verification failed:', error);
    process.exit(1);
  } finally {
    await pool.end();
  }
}

// Run if called directly
if (require.main === module) {
  verifySchema();
}

export { verifySchema };
