
<?php

require_once __DIR__ . '/config/database.php';

$pdo = Database::getInstance()->getConnection();

$stmt = $pdo->query("
    SELECT destination_id, destination_name
    FROM destinations
    WHERE is_active = 1
    ORDER BY destination_name ASC
");

$destinations = $stmt->fetchAll();

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>SAKAYTA | Your Journey Starts Here</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet"
          href="assets/css/landing.css">
</head>

<body>

<!-- NAVIGATION -->

<header class="header">

    <nav class="navbar container">

        <a href="index.php" class="logo">
            <i class="bi bi-bus-front-fill"></i>
            SAKAYTA
        </a>

        <div class="nav-links">
            <a href="index.php">Home</a>
            <a href="#transportation">Transportation</a>
            <a href="#how-it-works">How It Works</a>
            <a href="#about">About</a>
        </div>

        <div class="nav-actions">
            <a href="auth/login.php"
               class="btn btn-outline">
                Login
            </a>

            <a href="auth/register.php"
               class="btn btn-primary">
                Register
            </a>
        </div>

    </nav>

</header>


<!-- HERO SECTION -->

<section class="hero">

    <div class="container hero-content">

        <span class="hero-label">
            YOUR JOURNEY STARTS HERE
        </span>

        <h1>
            Travel smarter.<br>
            Ride easier.
        </h1>

        <p>
            Discover available buses and vans across
            Davao Oriental. Find your preferred trip,
            check available seats, and coordinate
            your pickup location with ease.
        </p>

        <a href="#search-trip" class="btn btn-white">
            <i class="bi bi-search"></i>
            Find a Ride
        </a>

    </div>

</section>


<!-- TRIP SEARCH -->

<section class="search-section container"
         id="search-trip">

    <div class="search-card">

        <h2>
            <i class="bi bi-search"></i>
            Find Your Next Ride
        </h2>

        <p>
            Select your travel details to find
            available transportation.
        </p>

        <form action="auth/login.php" method="GET">

            <div class="search-grid">

                <div class="form-group">

                    <label for="origin">
                        Origin
                    </label>

                    <select name="origin"
                            id="origin" required>

                        <option value="">
                            Select origin
                        </option>

                        <?php foreach ($destinations as $destination): ?>

                            <option value="<?= e($destination['destination_id']) ?>">
                                <?= e($destination['destination_name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label for="destination">
                        Destination
                    </label>

                    <select name="destination"
                            id="destination" required>

                        <option value="">
                            Select destination
                        </option>

                        <?php foreach ($destinations as $destination): ?>

                            <option value="<?= e($destination['destination_id']) ?>">
                                <?= e($destination['destination_name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label for="travel_date">
                        Travel Date
                    </label>

                    <input type="date"
                           name="travel_date"
                           id="travel_date"
                           min="<?= date('Y-m-d') ?>"
                           required>

                </div>


                <div class="form-group">

                    <label for="vehicle_type">
                        Vehicle Type
                    </label>

                    <select name="vehicle_type"
                            id="vehicle_type">

                        <option value="all">
                            All Vehicles
                        </option>

                        <option value="bus">
                            Bus
                        </option>

                        <option value="van">
                            Van
                        </option>

                    </select>

                </div>

            </div>

            <button type="submit"
                    class="btn btn-primary search-btn">

                <i class="bi bi-search"></i>
                Search Available Trips

            </button>

        </form>

    </div>

</section>


<!-- TRANSPORTATION -->

<section class="section container"
         id="transportation">

    <div class="section-heading">

        <span>TRANSPORTATION OPTIONS</span>

        <h2>Choose Your Ride</h2>

        <p>
            Find the right transportation
            for your next journey.
        </p>

    </div>

    <div class="transport-grid">

        <article class="transport-card">

            <div class="transport-icon">
                <i class="bi bi-bus-front-fill"></i>
            </div>

            <h3>Bus Transportation</h3>

            <p>
                Comfortable and affordable
                transportation for long-distance
                journeys across Davao Oriental.
            </p>

            <a href="#search-trip">
                Find Buses
                <i class="bi bi-arrow-right"></i>
            </a>

        </article>


        <article class="transport-card">

            <div class="transport-icon">
                <i class="bi bi-car-front-fill"></i>
            </div>

            <h3>Van Transportation</h3>

            <p>
                Convenient transportation with
                flexible pickup coordination
                along assigned travel routes.
            </p>

            <a href="#search-trip">
                Find Vans
                <i class="bi bi-arrow-right"></i>
            </a>

        </article>

    </div>

</section>


<!-- HOW IT WORKS -->

<section class="section how-section"
         id="how-it-works">

    <div class="container">

        <div class="section-heading">

            <span>SIMPLE AND CONVENIENT</span>

            <h2>How SAKAYTA Works</h2>

            <p>
                Your next journey in four simple steps.
            </p>

        </div>

        <div class="steps-grid">

            <div class="step-card">

                <div class="step-icon">
                    <i class="bi bi-search"></i>
                </div>

                <h3>1. Find a Trip</h3>

                <p>
                    Search available buses and vans
                    based on your destination.
                </p>

            </div>


            <div class="step-card">

                <div class="step-icon">
                    <i class="bi bi-geo-alt-fill"></i>
                </div>

                <h3>2. Pin Your Pickup</h3>

                <p>
                    Select your preferred pickup
                    location using the interactive map.
                </p>

            </div>


            <div class="step-card">

                <div class="step-icon">
                    <i class="bi bi-check-circle-fill"></i>
                </div>

                <h3>3. Get Confirmed</h3>

                <p>
                    Wait for the driver to confirm
                    your pickup request.
                </p>

            </div>


            <div class="step-card">

                <div class="step-icon">
                    <i class="bi bi-bus-front-fill"></i>
                </div>

                <h3>4. Enjoy Your Ride</h3>

                <p>
                    Be ready at your confirmed
                    pickup location and travel.
                </p>

            </div>

        </div>

    </div>

</section>


<!-- ABOUT -->

<section class="section container about-section"
         id="about">

    <div class="section-heading">

        <span>ABOUT US</span>

        <h2>Connecting Davao Oriental</h2>

        <p>
            SAKAYTA is a web-based bus and van trip
            availability and route coordination system
            designed to make transportation information
            more accessible and improve communication
            between passengers and drivers.
        </p>

    </div>

    <a href="auth/register.php"
       class="btn btn-primary">
        Get Started
        <i class="bi bi-arrow-right"></i>
    </a>

</section>


<!-- FOOTER -->

<footer class="footer">

    <div class="container footer-content">

        <div>

            <a href="index.php" class="footer-logo">
                <i class="bi bi-bus-front-fill"></i>
                SAKAYTA
            </a>

            <p>
                Connecting passengers and transportation
                across Davao Oriental.
            </p>

        </div>

        <div class="footer-links">

            <a href="index.php">Home</a>
            <a href="#about">About</a>
            <a href="#how-it-works">How It Works</a>

        </div>

    </div>

    <div class="footer-bottom">

        &copy; <?= date('Y') ?> SAKAYTA.
        All rights reserved.

    </div>

</footer>

</body>
</html>
