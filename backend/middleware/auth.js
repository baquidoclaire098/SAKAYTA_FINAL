import jwt from 'jsonwebtoken';
import db from '../config/db.js';


// ==========================================
// VERIFY JWT AUTHENTICATION
// ==========================================

export async function authenticateToken(req, res, next) {

    const authorization = req.headers.authorization;

    if (
        typeof authorization !== 'string' ||
        !authorization.startsWith('Bearer ')
    ) {

        return res.status(401).json({
            success: false,
            message: 'Authentication token is required.'
        });

    }

    const token = authorization.slice(7).trim();

    let decoded;

    // VERIFY TOKEN

    try {

        decoded = jwt.verify(
            token,
            process.env.JWT_SECRET,
            {
                algorithms: ['HS256']
            }
        );

        if (
            !decoded ||
            !Number.isSafeInteger(decoded.user_id) ||
            decoded.user_id <= 0
        ) {

            throw new Error('Invalid token payload.');

        }

    } catch (error) {

        return res.status(401).json({
            success: false,
            message: 'Invalid or expired authentication token.'
        });

    }

    // VERIFY CURRENT ACCOUNT STATUS

    try {

        const [rows] = await db.query(
            `SELECT
                u.user_id,
                u.role,
                u.account_status,
                p.passenger_id
             FROM users u
             LEFT JOIN passengers p
                ON p.user_id = u.user_id
             WHERE u.user_id = ?
             LIMIT 1`,
            [decoded.user_id]
        );

        if (rows.length === 0) {

            return res.status(401).json({
                success: false,
                message: 'User account not found.'
            });

        }

        const user = rows[0];

        if (user.account_status !== 'active') {

            return res.status(403).json({
                success: false,
                message: 'Your account is not active.'
            });

        }

        req.user = {
            user_id: user.user_id,
            role: user.role,
            passenger_id: user.passenger_id
        };

        next();

    } catch (error) {

        next(error);

    }

}


// ==========================================
// PASSENGER ROLE AUTHORIZATION
// ==========================================

export function requirePassenger(req, res, next) {

    if (
        !req.user ||
        req.user.role !== 'passenger' ||
        !req.user.passenger_id
    ) {

        return res.status(403).json({
            success: false,
            message: 'Passenger access is required.'
        });

    }

    next();

}