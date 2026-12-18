import express from 'express';
import bcrypt from 'bcrypt';
import jwt from 'jsonwebtoken';
import db from '../config/db.js';

const router = express.Router();


// ==========================================
// REGISTER PASSENGER
// ==========================================

router.post('/register', async (req, res, next) => {

    let connection;

    try {

        const {
            full_name,
            email,
            password,
            phone_number = null
        } = req.body ?? {};

        // INPUT VALIDATION

        if (
            typeof full_name !== 'string' ||
            full_name.trim() === '' ||
            full_name.trim().length > 150 ||
            typeof email !== 'string' ||
            email.trim().length > 150 ||
            !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim()) ||
            typeof password !== 'string' ||
            password.length < 8 ||
            Buffer.byteLength(password, 'utf8') > 72 ||
            (
                phone_number !== null &&
                (
                    typeof phone_number !== 'string' ||
                    phone_number.trim().length > 20
                )
            )
        ) {

            return res.status(400).json({
                success: false,
                message: 'Please provide valid registration details.'
            });

        }

        const normalizedEmail =
            email.trim().toLowerCase();

        // CHECK EXISTING EMAIL

        const [existing] = await db.query(
            'SELECT user_id FROM users WHERE email = ?',
            [normalizedEmail]
        );

        if (existing.length > 0) {

            return res.status(409).json({
                success: false,
                message: 'Email is already registered.'
            });

        }

        // HASH PASSWORD

        const passwordHash =
            await bcrypt.hash(password, 12);

        // DATABASE TRANSACTION

        connection = await db.getConnection();

        await connection.beginTransaction();

        const [result] = await connection.query(
            `INSERT INTO users
            (
                full_name,
                email,
                password_hash,
                phone_number,
                role,
                account_status
            )
            VALUES (?, ?, ?, ?, 'passenger', 'active')`,
            [
                full_name.trim(),
                normalizedEmail,
                passwordHash,
                phone_number?.trim() || null
            ]
        );

        const userId = result.insertId;

        // CREATE PASSENGER PROFILE

        const [passenger] = await connection.query(
            'INSERT INTO passengers (user_id) VALUES (?)',
            [userId]
        );

        await connection.commit();

        res.status(201).json({
            success: true,
            message: 'Registration successful!',
            data: {
                user_id: userId,
                passenger_id: passenger.insertId,
                full_name: full_name.trim(),
                email: normalizedEmail,
                role: 'passenger'
            }
        });

    } catch (error) {

        if (connection) {
            await connection.rollback();
        }

        if (error.code === 'ER_DUP_ENTRY') {

            return res.status(409).json({
                success: false,
                message: 'Email is already registered.'
            });

        }

        next(error);

    } finally {

        if (connection) {
            connection.release();
        }

    }

});


// ==========================================
// LOGIN USER
// ==========================================

router.post('/login', async (req, res, next) => {

    try {

        const {
            email,
            password
        } = req.body ?? {};

        if (
            typeof email !== 'string' ||
            email.trim() === '' ||
            email.trim().length > 150 ||
            typeof password !== 'string' ||
            password === '' ||
            Buffer.byteLength(password, 'utf8') > 72
        ) {

            return res.status(400).json({
                success: false,
                message: 'Email and password are required.'
            });

        }

        const [rows] = await db.query(
            `SELECT
                user_id,
                full_name,
                email,
                password_hash,
                role,
                account_status
             FROM users
             WHERE email = ?
             LIMIT 1`,
            [email.trim().toLowerCase()]
        );

        if (rows.length === 0) {

            return res.status(401).json({
                success: false,
                message: 'Invalid email or password.'
            });

        }

        const user = rows[0];

        // SUPPORT EXISTING PHP BCRYPT HASHES

        const compatibleHash =
            user.password_hash.replace(/^\$2y\$/, '$2b$');

        const validPassword = await bcrypt.compare(
            password,
            compatibleHash
        );

        if (!validPassword) {

            return res.status(401).json({
                success: false,
                message: 'Invalid email or password.'
            });

        }

        // CHECK ACCOUNT STATUS

        if (user.account_status !== 'active') {

            return res.status(403).json({
                success: false,
                message: 'Your account is not active.'
            });

        }

        // GENERATE JWT

        const token = jwt.sign(
            {
                user_id: user.user_id,
                role: user.role
            },
            process.env.JWT_SECRET,
            {
                algorithm: 'HS256',
                expiresIn: process.env.JWT_EXPIRES_IN || '1h'
            }
        );

        res.status(200).json({
            success: true,
            message: 'Login successful!',
            token,
            user: {
                user_id: user.user_id,
                full_name: user.full_name,
                email: user.email,
                role: user.role
            }
        });

    } catch (error) {

        next(error);

    }

});


export default router;