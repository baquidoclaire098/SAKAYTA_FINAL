document.addEventListener('DOMContentLoaded', function () {

    const dashboard =
        document.querySelector('.driver-dashboard');

    if (!dashboard) {
        return;
    }

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;


    // ==========================================
    // WELCOME BANNER ILLUSTRATION
    // ==========================================

    function createBannerArtwork() {

        const welcomeContent =
            dashboard.querySelector(
                '.driver-welcome-content'
            );

        if (
            !welcomeContent ||
            welcomeContent.querySelector('.dd-banner-art')
        ) {
            return;
        }

        const artwork = document.createElement('div');

        artwork.className = 'dd-banner-art';

        artwork.setAttribute('aria-hidden', 'true');

        artwork.innerHTML = `

            <svg viewBox="0 0 340 155"
                 xmlns="http://www.w3.org/2000/svg">

                <circle cx="170"
                        cy="75"
                        r="70"
                        fill="#ffffff"
                        opacity=".04"/>

                <circle class="dd-art-orbit"
                        cx="170"
                        cy="75"
                        r="65"
                        fill="none"
                        stroke="#80c9b3"
                        stroke-width="1.5"
                        stroke-dasharray="5 8"
                        opacity=".5"/>

                <path d="M10 140 H330"
                      stroke="#ffffff"
                      stroke-width="1"
                      opacity=".15"/>

                <path class="dd-art-road"
                      d="M10 132 H330"
                      stroke="#a7f3d0"
                      stroke-width="2"
                      stroke-dasharray="10 8"
                      opacity=".7"/>


                <!-- BUS -->

                <g class="dd-art-bus">

                    <rect x="20" y="28"
                          width="190" height="86"
                          rx="15"
                          fill="#49b89b"
                          stroke="#a7f3d0"
                          stroke-width="1.5"/>

                    <rect x="30" y="39"
                          width="38" height="37"
                          rx="5"
                          fill="#d1fae5"/>

                    <rect x="74" y="39"
                          width="38" height="37"
                          rx="5"
                          fill="#d1fae5"/>

                    <rect x="118" y="39"
                          width="38" height="37"
                          rx="5"
                          fill="#d1fae5"/>

                    <rect x="162" y="39"
                          width="38" height="37"
                          rx="5"
                          fill="#d1fae5"/>

                    <rect x="25" y="86"
                          width="180" height="9"
                          rx="3"
                          fill="#eaf5f0"/>

                    <rect x="30" y="99"
                          width="20" height="7"
                          rx="2"
                          fill="#fef3c7"/>

                    <rect x="184" y="99"
                          width="20" height="7"
                          rx="2"
                          fill="#fef3c7"/>

                    <circle cx="58" cy="113"
                            r="15"
                            fill="#142d28"
                            stroke="#91b8ad"
                            stroke-width="3"/>

                    <circle cx="174" cy="113"
                            r="15"
                            fill="#142d28"
                            stroke="#91b8ad"
                            stroke-width="3"/>

                    <circle cx="58" cy="113"
                            r="5"
                            fill="#d1e5de"/>

                    <circle cx="174" cy="113"
                            r="5"
                            fill="#d1e5de"/>

                    <text x="115"
                          y="84"
                          text-anchor="middle"
                          font-size="8"
                          font-weight="700"
                          fill="#142d28">

                        SAKAYTA

                    </text>

                </g>


                <!-- VAN -->

                <g class="dd-art-van">

                    <path d="
                        M205 72
                        Q205 61 219 61
                        H275
                        L310 88
                        V116
                        H205
                        Z
                    "
                    fill="#eaf5f0"
                    stroke="#87b9a9"
                    stroke-width="1.5"/>

                    <rect x="214" y="69"
                          width="26" height="22"
                          rx="3"
                          fill="#327967"/>

                    <rect x="245" y="69"
                          width="24" height="22"
                          rx="3"
                          fill="#327967"/>

                    <path d="
                        M275 70
                        L300 89
                        H275
                        Z
                    "
                    fill="#327967"/>

                    <rect x="210" y="99"
                          width="94" height="5"
                          rx="2"
                          fill="#49b89b"/>

                    <circle cx="228" cy="116"
                            r="12"
                            fill="#142d28"
                            stroke="#91b8ad"
                            stroke-width="2"/>

                    <circle cx="287" cy="116"
                            r="12"
                            fill="#142d28"
                            stroke="#91b8ad"
                            stroke-width="2"/>

                    <circle cx="228" cy="116"
                            r="4"
                            fill="#d1e5de"/>

                    <circle cx="287" cy="116"
                            r="4"
                            fill="#d1e5de"/>

                </g>

            </svg>

        `;

        welcomeContent.appendChild(artwork);

    }


    // ==========================================
    // SECTION HEADING
    // ==========================================

    function createSectionHeading() {

        const stats =
            dashboard.querySelector('.driver-stats');

        if (
            !stats ||
            dashboard.querySelector('.dd-section-heading')
        ) {
            return;
        }

        const heading = document.createElement('div');

        heading.className = 'dd-section-heading';

        heading.innerHTML = `

            <h2>Operations Overview</h2>

            <p>
                Monitor your assigned trips and
                passenger activity.
            </p>

        `;

        stats.before(heading);

    }


    // ==========================================
    // ANIMATED STATISTICS COUNTERS
    // ==========================================

    function animateCounters() {

        const counters = dashboard.querySelectorAll(
            '.driver-stat-info h2'
        );

        const formatter = new Intl.NumberFormat('en-US');

        counters.forEach(function (counter, index) {

            const originalText =
                counter.textContent.trim();

            const target = Number(
                originalText.replace(/,/g, '')
            );

            if (
                !Number.isSafeInteger(target) ||
                target < 0
            ) {
                return;
            }

            if (reduceMotion || target === 0) {
                return;
            }

            const duration = 1800;

            counter.textContent = '0';

            counter.setAttribute(
                'aria-label',
                originalText
            );

            setTimeout(function () {

                let startTime = null;

                function updateCounter(timestamp) {

                    if (startTime === null) {
                        startTime = timestamp;
                    }

                    const progress = Math.min(
                        (timestamp - startTime) / duration,
                        1
                    );

                    const easedProgress =
                        1 - Math.pow(1 - progress, 3);

                    const value = Math.round(
                        target * easedProgress
                    );

                    counter.textContent =
                        formatter.format(value);

                    if (progress < 1) {

                        requestAnimationFrame(
                            updateCounter
                        );

                    } else {

                        counter.textContent =
                            originalText;

                    }

                }

                requestAnimationFrame(updateCounter);

            }, index * 120);

        });

    }


    // ==========================================
    // SEAT AVAILABILITY PROGRESS BAR
    // ==========================================

    function createSeatProgress() {

        const tripCard = dashboard.querySelector(
            '.upcoming-trip-card'
        );

        if (
            !tripCard ||
            tripCard.querySelector('.dd-seat-panel')
        ) {
            return;
        }

        const detailItems = tripCard.querySelectorAll(
            '.trip-detail-item'
        );

        let availableSeats = null;
        let totalSeats = null;

        detailItems.forEach(function (item) {

            const label = item.querySelector('span');

            const value = item.querySelector('strong');

            if (!label || !value) {
                return;
            }

            if (
                label.textContent.trim().toLowerCase()
                !== 'available seats'
            ) {
                return;
            }

            const matches = value.textContent.match(
                /^\s*(\d+)\s*\/\s*(\d+)\s*$/
            );

            if (!matches) {
                return;
            }

            availableSeats = Number(matches[1]);

            totalSeats = Number(matches[2]);

        });

        if (
            availableSeats === null ||
            totalSeats === null ||
            !Number.isSafeInteger(availableSeats) ||
            !Number.isSafeInteger(totalSeats) ||
            totalSeats <= 0 ||
            availableSeats < 0 ||
            availableSeats > totalSeats
        ) {
            return;
        }

        const occupiedOrReservedSeats =
            totalSeats - availableSeats;

        const percentage =
            (availableSeats / totalSeats) * 100;

        const panel = document.createElement('div');

        panel.className = 'dd-seat-panel';

        panel.innerHTML = `

            <div class="dd-seat-heading">

                <strong>
                    <i class="bi bi-people"></i>
                    Seat Availability
                </strong>

                <span>
                    ${availableSeats} / ${totalSeats}
                    available
                </span>

            </div>

            <div class="dd-seat-track"
                 role="progressbar"
                 aria-label="Available seats"
                 aria-valuemin="0"
                 aria-valuemax="${totalSeats}"
                 aria-valuenow="${availableSeats}">

                <div class="dd-seat-fill"></div>

            </div>

            <div class="dd-seat-summary">

                <span>
                    ${occupiedOrReservedSeats}
                    occupied or reserved
                </span>

                <span>
                    ${totalSeats} total seats
                </span>

            </div>

        `;

        const details = tripCard.querySelector(
            '.upcoming-trip-details'
        );

        if (!details) {
            return;
        }

        details.after(panel);

        const fill = panel.querySelector(
            '.dd-seat-fill'
        );

        if (reduceMotion) {

            fill.style.width = percentage + '%';

        } else {

            requestAnimationFrame(function () {

                requestAnimationFrame(function () {

                    fill.style.width =
                        percentage + '%';

                });

            });

        }

    }


    // ==========================================
    // INITIALIZE DASHBOARD DESIGN
    // ==========================================

    createBannerArtwork();

    createSectionHeading();

    createSeatProgress();

    animateCounters();

});
