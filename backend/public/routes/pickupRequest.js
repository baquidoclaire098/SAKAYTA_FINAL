
import express from 'express';
import db from '../config/db.js';

import {
    authenticateToken,
    requirePassenger
} from '../middleware/auth.js';

const router = express.Router();


// ==========================================
// AUTHENTICATION AND AUTHORIZATION
// ==========================================

router.use(authenticateToken);
router.use(requirePassenger);


// ==========================================
// OWNERSHIP VALIDATION
// ==========================================

async function checkOwnership(req, res, next) {

    try {

        const id = Number(req.params.id);

        if (!Number.isInteger(id) || id <= 0) {

            return res.status(400).json({
                success: false,
                message: 'Invalid request ID.'
            });

        }

        const [rows] = await db.query(
            'SELECT * FROM pickup_requests WHERE request_id = ?',
            [id]
        );

        if (rows.length === 0) {

            return res.status(404).json({
                success: false,
                message: 'Pickup request not found.'
            });

        }

        if (
            Number(rows[0].passenger_id) !==
            Number(req.user.passenger_id)
        ) {

            return res.status(403).json({
                success: false,
                message: 'You do not own this pickup request.'
            });

        }

        req.pickupRequest = rows[0];

        next();

    } catch (error) {

        next(error);

    }

}


// ==========================================
// GET OWN PICKUP REQUESTS
// ==========================================

router.get('/', async (req, res, next) => {

    try {

        const [rows] = await db.query(
            `SELECT *
             FROM pickup_requests
             WHERE passenger_id = ?
             ORDER BY requested_at DESC`,
            [req.user.passenger_id]
        );

        res.status(200).json({
            success: true,
            count: rows.length,
            data: rows
        });

    } catch (error) {

        next(error);

    }

});


// ==========================================
// GET SINGLE PICKUP REQUEST
// ==========================================

router.get('/:id', checkOwnership, async (req, res) => {

    res.status(200).json({
        success: true,
        data: req.pickupRequest
    });

});


// ==========================================
// CREATE PICKUP REQUEST
// ==========================================

router.post('/', async (req, res, next) => {

    try {

        const {
            trip_id,
            pickup_address,
            pickup_latitude,
            pickup_longitude,
            number_of_seats = 1,
            passenger_notes = null
        } = req.body ?? {};

        const passengerId = req.user.passenger_id;

        const latitude = Number(pickup_latitude);
        const longitude = Number(pickup_longitude);

        if (
            !Number.isInteger(Number(trip_id)) ||
            Number(trip_id) <= 0 ||
            typeof pickup_address !== 'string' ||
            pickup_address.trim() === '' ||
            pickup_address.trim().length > 255 ||
            pickup_latitude == null ||
            pickup_longitude == null ||
            String(pickup_latitude).trim() === '' ||
            String(pickup_longitude).trim() === '' ||
            !Number.isFinite(latitude) ||
            !Number.isFinite(longitude) ||
            latitude < -90 ||
            latitude > 90 ||
            longitude < -180 ||
            longitude > 180 ||
            !Number.isInteger(Number(number_of_seats)) ||
            Number(number_of_seats) < 1 ||
            (
                passenger_notes !== null &&
                typeof passenger_notes !== 'string'
            )
        ) {

            return res.status(400).json({
                success: false,
                message: 'Please provide valid pickup request details.'
            });

        }

        const [trips] = await db.query(
            'SELECT trip_id FROM trips WHERE trip_id = ?',
            [Number(trip_id)]
        );

        if (trips.length === 0) {

            return res.status(404).json({
                success: false,
                message: 'Trip not found.'
            });

        }

        const [result] = await db.query(
            `INSERT INTO pickup_requests
            (
                trip_id,
                passenger_id,
                pickup_address,
                pickup_latitude,
                pickup_longitude,
                number_of_seats,
                passenger_notes
            )
            VALUES (?, ?, ?, ?, ?, ?, ?)`,
            [
                Number(trip_id),
                passengerId,
                pickup_address.trim(),
                latitude,
                longitude,
                Number(number_of_seats),
                passenger_notes
            ]
        );

        res.status(201).json({
            success: true,
            message: 'Pickup request created successfully.',
            request_id: result.insertId
        });

    } catch (error) {

        next(error);

    }

});


// ==========================================
// UPDATE OWN PICKUP REQUEST
// ==========================================

router.put('/:id', checkOwnership, async (req, res, next) => {

    try {

        const {
            pickup_address,
            number_of_seats,
            passenger_notes = null
        } = req.body ?? {};

        if (
            typeof pickup_address !== 'string' ||
            pickup_address.trim() === '' ||
            pickup_address.trim().length > 255 ||
            !Number.isInteger(Number(number_of_seats)) ||
            Number(number_of_seats) < 1 ||
            (
                passenger_notes !== null &&
                typeof passenger_notes !== 'string'
            )
        ) {

            return res.status(400).json({
                success: false,
                message: 'Please provide valid pickup request details.'
            });

        }

        if (req.pickupRequest.request_status !== 'pending') {

            return res.status(409).json({
                success: false,
                message: 'Only pending pickup requests can be updated.'
            });

        }

        const [result] = await db.query(
            `UPDATE pickup_requests
             SET pickup_address = ?,
                 number_of_seats = ?,
                 passenger_notes = ?
             WHERE request_id = ?
             AND passenger_id = ?
             AND request_status = 'pending'`,
            [
                pickup_address.trim(),
                Number(number_of_seats),
                passenger_notes,
                Number(req.params.id),
                req.user.passenger_id
            ]
        );

        if (result.affectedRows === 0) {

            return res.status(409).json({
                success: false,
                message: 'Pickup request could not be updated.'
            });

        }

        res.status(200).json({
            success: true,
            message: 'Pickup request updated successfully.'
        });

    } catch (error) {

        next(error);

    }

});


// ==========================================
// DELETE OWN PICKUP REQUEST
// ==========================================

router.delete('/:id', checkOwnership, async (req, res, next) => {

    try {

        if (req.pickupRequest.request_status !== 'pending') {

            return res.status(409).json({
                success: false,
                message: 'Only pending pickup requests can be deleted.'
            });

        }

        const [result] = await db.query(
            `DELETE FROM pickup_requests
             WHERE request_id = ?
             AND passenger_id = ?
             AND request_status = 'pending'`,
            [
                Number(req.params.id),
                req.user.passenger_id
            ]
        );

        if (result.affectedRows === 0) {

            return res.status(409).json({
                success: false,
                message: 'Pickup request could not be deleted.'
            });

        }

        res.status(204).send();

    } catch (error) {

        next(error);

    }

});


export default router;
