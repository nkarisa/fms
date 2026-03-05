import express from 'express';
import cors from 'cors';
import dotenv from 'dotenv';
import { pool } from './db/connection';
import { createAuthRouter } from './routes/auth.routes';

dotenv.config();

const app = express();
const PORT = process.env.PORT || 5000;

app.use(cors());
app.use(express.json());

// Health check endpoint
app.get('/api/health', (req, res) => {
  res.json({ status: 'ok', message: 'Financial Management System API' });
});

// Authentication routes
app.use('/api/auth', createAuthRouter(pool));

app.listen(PORT, () => {
  console.log(`Server running on port ${PORT}`);
});

export default app;
