
import 'dotenv/config';
import bcrypt from 'bcrypt';
import db from './config/db.js';


// ==========================================
// CREATE OR RETRIEVE DEMO USER
// ==========================================

async function createDemoUser(
    connection,
    fullName,
    email,
    password,
    role
) {

    const [existing] = await connection.query(
        `SELECT user_id, role
         FROM users
         WHERE email = ?`,
        [email]
    );

    if (existing.length > 0) {

        if (existing[0].role !== role) {
            throw new Error(
                `Account role mismatch: ${email}`
            );
        }

        console.log(`Already exists: ${email}`);

        return existing[0].user_id;

    }

    const passwordHash = await bcrypt.hash(password, 12);

    const accountStatus =
        role === 'driver' ? 'pending' : 'active';

    const [result] = await connection.query(
        `INSERT INTO users
        (
            full_name,
            email,
            password_hash,
            role,
            account_status
        )
        VALUES (?, ?, ?, ?, ?)`,
        [
            fullName,
            email,
            passwordHash,
            role,
            accountStatus
        ]
    );

    console.log(`Created account: ${email}`);

    return result.insertId;

}


// ==========================================
// GENERATE TRIP STOP TIMES
// ==========================================

async function generateStopTimes(
    connection,
    tripId
) {

    await connection.query(
        `INSERT INTO trip_stop_times
        (
            trip_id,
            stop_id,
            stop_order,
            arrival_datetime,
            departure_datetime
        )
        SELECT
            t.trip_id,
            rs.stop_id,
            rs.stop_order,

            TIMESTAMPADD(
                MINUTE,
                ROUND(
                    TIMESTAMPDIFF(
                        MINUTE,
                        TIMESTAMP(
                            t.departure_date,
                            t.departure_time
                        ),
                        t.estimated_arrival
                    )
                    * (rs.stop_order - bounds.first_order)
                    / NULLIF(
                        bounds.last_order - bounds.first_order,
                        0
                    )
                ),
                TIMESTAMP(
                    t.departure_date,
                    t.departure_time
                )
            ),

            TIMESTAMPADD(
                MINUTE,
                ROUND(
                    TIMESTAMPDIFF(
                        MINUTE,
                        TIMESTAMP(
                            t.departure_date,
                            t.departure_time
                        ),
                        t.estimated_arrival
                    )
                    * (rs.stop_order - bounds.first_order)
                    / NULLIF(
                        bounds.last_order - bounds.first_order,
                        0
                    )
                ),
                TIMESTAMP(
                    t.departure_date,
                    t.departure_time
                )
            )

        FROM trips t

        JOIN route_stops rs
            ON rs.route_id = t.route_id

        JOIN (
            SELECT
                route_id,
                MIN(stop_order) AS first_order,
                MAX(stop_order) AS last_order
            FROM route_stops
            GROUP BY route_id
        ) bounds
            ON bounds.route_id = t.route_id

        WHERE t.trip_id = ?

          AND t.estimated_arrival IS NOT NULL

          AND bounds.last_order > bounds.first_order

          AND NOT EXISTS (
              SELECT 1
              FROM trip_stop_times tst
              WHERE tst.trip_id = t.trip_id
                AND tst.stop_id = rs.stop_id
          )`,
        [tripId]
    );

    console.log('Demo trip stop times checked.');

}


// ==========================================
// DATABASE SEEDER
// ==========================================

async function seedDatabase() {

    let connection;

    let tripStatus = 'Not created';
    let vehicleStatus = 'Not assigned';

    try {

        connection = await db.getConnection();

        await connection.beginTransaction();


        // ==================================
        // DEMO ADMINISTRATOR
        // ==================================

        await createDemoUser(
            connection,
            'SAKAYTA Demo Administrator',
            'demo.admin@example.com',
            'DemoAdmin@2026',
            'admin'
        );


        // ==================================
        // DEMO PASSENGER
        // ==================================

        const passengerUserId = await createDemoUser(
            connection,
            'SAKAYTA Demo Passenger',
            'demo.passenger@example.com',
            'DemoPassenger@2026',
            'passenger'
        );

        const [passengers] = await connection.query(
            `SELECT passenger_id
             FROM passengers
             WHERE user_id = ?`,
            [passengerUserId]
        );

        if (passengers.length === 0) {

            await connection.query(
                `INSERT INTO passengers (user_id)
                 VALUES (?)`,
                [passengerUserId]
            );

            console.log('Created demo passenger profile.');

        }


        // ==================================
        // DEMO DRIVER
        // ==================================

        const driverUserId = await createDemoUser(
            connection,
            'SAKAYTA Demo Driver',
            'demo.driver@example.com',
            'DemoDriver@2026',
            'driver'
        );

        const [drivers] = await connection.query(
            `SELECT driver_id
             FROM drivers
             WHERE user_id = ?`,
            [driverUserId]
        );

        let driverId;

        if (drivers.length > 0) {

            driverId = drivers[0].driver_id;

        } else {

            const [driver] = await connection.query(
                `INSERT INTO drivers
                (
                    user_id,
                    availability_status
                )
                VALUES (?, 'unavailable')`,
                [driverUserId]
            );

            driverId = driver.insertId;

            console.log('Created demo driver profile.');

        }


        // ==================================
        // FIND APPROVED VEHICLE
        // ==================================

        const [vehicles] = await connection.query(
            `SELECT
                v.vehicle_id,
                v.vehicle_name,
                v.plate_number,
                v.seating_capacity,
                vt.type_name

             FROM driver_vehicle_verifications dv

             JOIN drivers d
                ON dv.driver_id = d.driver_id

             JOIN users u
                ON d.user_id = u.user_id

             JOIN vehicles v
                ON dv.vehicle_id = v.vehicle_id

             JOIN vehicle_types vt
                ON v.type_id = vt.type_id

             WHERE dv.driver_id = ?
               AND dv.verification_status = 'approved'
               AND u.account_status = 'active'
               AND u.role = 'driver'
               AND v.vehicle_status = 'available'
               AND d.availability_status = 'available'
               AND v.seating_capacity > 0

             ORDER BY dv.reviewed_at DESC,
                      dv.verification_id DESC

             LIMIT 1`,
            [driverId]
        );


        // ==================================
        // CREATE DEMO TRIP IF VERIFIED
        // ==================================

        if (vehicles.length === 0) {

            vehicleStatus = 'Awaiting approved vehicle';

            tripStatus = 'Skipped: verification required';

            console.log(
                'No approved and available demo vehicle found.'
            );

            console.log(
                'Complete driver verification before creating a demo trip.'
            );

        } else {

            const vehicle = vehicles[0];

            vehicleStatus =
                `${vehicle.vehicle_name} - ${vehicle.plate_number}`;

            console.log(
                `Approved vehicle found: ${vehicleStatus}`
            );


            // ==================================
            // FIND DEMO ROUTE
            // ==================================

            const [routes] = await connection.query(
                `SELECT
                    r.route_id,
                    r.estimated_duration_minutes

                 FROM routes r

                 JOIN destinations o
                    ON r.origin_id = o.destination_id

                 JOIN destinations ds
                    ON r.destination_id = ds.destination_id

                 WHERE o.destination_name = 'Mati City'
                   AND ds.destination_name = 'Banaybanay'
                   AND r.route_status = 'active'

                 ORDER BY r.route_id

                 LIMIT 1`
            );

            if (routes.length === 0) {

                tripStatus = 'Skipped: demo route missing';

                console.log(
                    'Required Mati City - Banaybanay route not found.'
                );

            } else {

                const route = routes[0];


                // ==================================
                // GET ROUTE TERMINALS
                // ==================================

                const [stops] = await connection.query(
                    `SELECT
                        rs.stop_id,
                        rs.terminal_id,
                        rs.stop_order

                     FROM route_stops rs

                     JOIN terminals tm
                        ON rs.terminal_id = tm.terminal_id

                     WHERE rs.route_id = ?

                     ORDER BY rs.stop_order ASC`,
                    [route.route_id]
                );

                const duration = Number(
                    route.estimated_duration_minutes
                );

                if (
                    stops.length < 2 ||
                    !Number.isInteger(duration) ||
                    duration <= 0
                ) {

                    tripStatus =
                        'Skipped: incomplete route information';

                    console.log(
                        'Route stops or duration are invalid.'
                    );

                } else {

                    const departureTerminalId =
                        stops[0].terminal_id;

                    const destinationTerminalId =
                        stops[stops.length - 1].terminal_id;


                    // ==================================
                    // CHECK EXISTING DEMO TRIP
                    // ==================================

                    const [trips] = await connection.query(
                        `SELECT trip_id
                         FROM trips

                         WHERE route_id = ?
                           AND vehicle_id = ?
                           AND driver_id = ?

                           AND TIMESTAMP(
                               departure_date,
                               departure_time
                           ) >= NOW()

                           AND trip_status IN (
                               'scheduled',
                               'boarding'
                           )

                         ORDER BY departure_date,
                                  departure_time

                         LIMIT 1`,
                        [
                            route.route_id,
                            vehicle.vehicle_id,
                            driverId
                        ]
                    );

                    if (trips.length > 0) {

                        const tripId = trips[0].trip_id;

                        console.log(
                            'Upcoming demo trip already exists.'
                        );

                        console.log(
                            'Demo Trip ID:', tripId
                        );

                        await generateStopTimes(
                            connection,
                            tripId
                        );

                        tripStatus =
                            `Existing trip ID ${tripId}`;

                    } else {


                        // ==================================
                        // CHECK SCHEDULE CONFLICT
                        // ==================================

                        const [conflicts] =
                            await connection.query(
                                `SELECT trip_id
                                 FROM trips

                                 WHERE departure_date =
                                     DATE_ADD(
                                         CURDATE(),
                                         INTERVAL 1 DAY
                                     )

                                   AND trip_status IN (
                                       'scheduled',
                                       'boarding',
                                       'departed'
                                   )

                                   AND (
                                       vehicle_id = ?
                                       OR driver_id = ?
                                   )

                                 LIMIT 1`,
                                [
                                    vehicle.vehicle_id,
                                    driverId
                                ]
                            );

                        if (conflicts.length > 0) {

                            tripStatus =
                                'Skipped: schedule conflict';

                            console.log(
                                'Driver or vehicle already has a trip tomorrow.'
                            );

                        } else {


                            // ==================================
                            // INSERT DEMO TRIP
                            // ==================================

                            const [trip] =
                                await connection.query(
                                    `INSERT INTO trips
                                    (
                                        route_id,
                                        departure_terminal_id,
                                        destination_terminal_id,
                                        vehicle_id,
                                        driver_id,
                                        departure_date,
                                        departure_time,
                                        estimated_arrival,
                                        fare,
                                        total_seats,
                                        trip_status
                                    )
                                    VALUES
                                    (
                                        ?,
                                        ?,
                                        ?,
                                        ?,
                                        ?,

                                        DATE_ADD(
                                            CURDATE(),
                                            INTERVAL 1 DAY
                                        ),

                                        '08:00:00',

                                        TIMESTAMPADD(
                                            MINUTE,
                                            ?,
                                            TIMESTAMP(
                                                DATE_ADD(
                                                    CURDATE(),
                                                    INTERVAL 1 DAY
                                                ),
                                                '08:00:00'
                                            )
                                        ),

                                        ?,
                                        ?,
                                        'scheduled'
                                    )`,
                                    [
                                        route.route_id,
                                        departureTerminalId,
                                        destinationTerminalId,
                                        vehicle.vehicle_id,
                                        driverId,
                                        duration,
                                        150.00,
                                        vehicle.seating_capacity
                                    ]
                                );

                            const tripId = trip.insertId;

                            console.log('Created demo trip.');

                            console.log(
                                'Demo Trip ID:', tripId
                            );

                            await generateStopTimes(
                                connection,
                                tripId
                            );

                            tripStatus =
                                `Created trip ID ${tripId}`;

                        }

                    }

                }

            }

        }


        // ==================================
        // SAVE ALL RECORDS
        // ==================================

        await connection.commit();

        console.log('');
        console.log('====================================');
        console.log('DATABASE SEEDING SUCCESSFUL');
        console.log('====================================');
        console.log('Demo administrator: Account exists');
        console.log('Demo passenger: Account exists');
        console.log('Demo driver: Account exists');
        console.log(`Demo vehicle: ${vehicleStatus}`);
        console.log(`Demo trip: ${tripStatus}`);
        console.log('====================================');

    } catch (error) {

        if (connection) {
            await connection.rollback();
        }

        console.error(
            'Seeding failed:',
            error.message
        );

        process.exitCode = 1;

    } finally {

        if (connection) {
            connection.release();
        }

        await db.end();

    }

}

seedDatabase();
