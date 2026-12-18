
# ACTIVITY 5: Node.js and Express REST API

## Project
SAKAYTA - Pickup Request API

## Objective
To develop a REST API using Node.js and Express that connects to the existing MySQL database of the SAKAYTA system.

## Technologies Used
- Node.js
- Express.js
- MySQL
- mysql2
- Visual Studio Code
- REST Client extension

## Database Connection
The API connects to the existing sakayta_db database using the mysql2/promise package and a MySQL connection pool.

## API Endpoints

| Method | Endpoint | Purpose |
|---|---|---|
| GET | /api/pickup-requests | Retrieve all pickup requests |
| GET | /api/pickup-requests/:id | Retrieve one pickup request |
| POST | /api/pickup-requests | Create a pickup request |
| PUT | /api/pickup-requests/:id | Update a pending pickup request |
| DELETE | /api/pickup-requests/:id | Delete a pending pickup request |

## HTTP Status Codes Tested

    - 200 OK - Successful retrieval and update.
    - 201 Created - Successful creation.
    - 204 No Content - Successful deletion.
    - 400 Bad Request - Invalid or incomplete input.
    - 404 Not Found - Pickup request does not exist.
    - 409 Conflict - Request cannot be updated or deleted due to its status.

## Validation and Error Handling
The API validates request IDs, required fields, coordinates, and number of seats. It uses parameterized SQL queries to help prevent SQL injection.

## Testing Results
All tested GET, POST, PUT, and DELETE operations returned their expected HTTP status codes.

The API successfully connected to the existing sakayta_db database.

## Conclusion
The activity demonstrated how to build a REST API using Node.js and Express, perform CRUD operations, connect to MySQL, validate incoming data, and handle HTTP responses.
