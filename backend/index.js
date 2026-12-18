import authRouter from './routes/auth.js';
import 'dotenv/config';
import express from 'express';
import db from './config/db.js';
import pickupRequestsRouter from './routes/pickupRequests.js';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const app = express();
const PORT = Number(process.env.PORT || 3000);
if (
    !process.env.JWT_SECRET ||
    process.env.JWT_SECRET.length < 64
) {
    throw new Error('A secure JWT_SECRET is required.');
}
const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

// ==========================================
// LOGGER MIDDLEWARE
// ==========================================

app.use((req, res, next) => {

    console.log(
        `[${new Date().toISOString()}] ${req.method} ${req.originalUrl}`
    );

    next();

});


// ==========================================
// JSON MIDDLEWARE
// ==========================================

app.use(express.json());

// ==========================================
// STATIC FRONTEND MIDDLEWARE
// ==========================================

app.use(
    '/frontend',
    express.static(path.join(__dirname, 'public'))
);
// ==========================================
// WELCOME ROUTE
// ==========================================

app.get('/', (req, res) => {

    res.status(200).json({
        success: true,
        message: 'Welcome to SAKAYTA API!',
        status: 'Server is running'
    });

});


// ==========================================
// TEST API
// ==========================================

app.get('/api/test', (req, res) => {

    res.status(200).json({
        success: true,
        message: 'SAKAYTA API is working!'
    });

});


// ==========================================
// TEST MYSQL CONNECTION
// ==========================================

app.get('/api/db-test', async (req, res, next) => {

    try {

        const [rows] = await db.query(
            'SELECT DATABASE() AS database_name'
        );

        res.status(200).json({
            success: true,
            message: 'MySQL connection successful!',
            database: rows[0].database_name
        });

    } catch (error) {

        next(error);

    }

});

// ==========================================
// AUTHENTICATION ROUTER
// ==========================================

app.use('/api/auth', authRouter);

app.use('/api/pickup-requests', pickupRequestsRouter);


// ==========================================
// 404 NOT FOUND MIDDLEWARE
// ==========================================

app.use((req, res) => {

    res.status(404).json({
        success: false,
        message: 'Endpoint not found.'
    });

});


// ==========================================
// CENTRALIZED ERROR MIDDLEWARE
// ==========================================

app.use((error, req, res, next) => {

    console.error(error.message);

    if (res.headersSent) {

        return next(error);

    }

    const status =
        Number.isInteger(error.status) &&
        error.status >= 400 &&
        error.status <= 599
            ? error.status
            : 500;

    res.status(status).json({
        success: false,
        message: status === 400
            ? 'Invalid request data.'
            : status >= 500
                ? 'Internal server error.'
                : 'Request failed.'
    });

});


// ==========================================
// START SERVER
// ==========================================

app.listen(PORT, '127.0.0.1', () => {

    console.log(
        `SAKAYTA API running at http://localhost:${PORT}`
    );

});