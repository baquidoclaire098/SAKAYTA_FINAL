
document.addEventListener('DOMContentLoaded', function () {

    const dashboard = document.querySelector(
        '.admin-dashboard'
    );

    if (!dashboard) {
        return;
    }

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;


    // ==========================================
    // TRANSPORTATION ILLUSTRATION
    // ==========================================

    const welcome = dashboard.querySelector(
        '.admin-welcome'
    );

    if (welcome) {

        const illustration = document.createElement('div');

        illustration.className = 'transport-art';

        illustration.setAttribute(
            'aria-hidden',
            'true'
        );

        illustration.innerHTML = `
            <svg viewBox="0 0 420 260"
                 xmlns="http://www.w3.org/2000/svg">

                <defs>

                    <linearGradient id="sakaytaBusBody"
                                    x1="0" y1="0"
                                    x2="0" y2="1">

                        <stop offset="0%"
                              stop-color="#FFFFFF"/>

                        <stop offset="100%"
                              stop-color="#CFE8DE"/>

                    </linearGradient>

                    <linearGradient id="sakaytaWindow"
                                    x1="0" y1="0"
                                    x2="1" y2="1">

                        <stop offset="0%"
                              stop-color="#387C68"/>

                        <stop offset="100%"
                              stop-color="#142D28"/>

                    </linearGradient>

                </defs>

                <!-- DECORATIVE CIRCLES -->

                <circle cx="220" cy="125" r="115"
                        fill="none"
                        stroke="#8CD9BD"
                        stroke-opacity=".13"/>

                <circle cx="220" cy="125" r="90"
                        fill="none"
                        stroke="#8CD9BD"
                        stroke-opacity=".13"/>

                <circle cx="220" cy="125" r="65"
                        fill="none"
                        stroke="#8CD9BD"
                        stroke-opacity=".13"/>

                <!-- DECORATIVE ROUTE -->

                <path class="transport-route"
                      d="M0 185
                         C65 100 85 230 160 190
                         S290 110 420 165"
                      fill="none"
                      stroke="#8CD9BD"
                      stroke-width="2"
                      opacity=".6"/>

                <!-- LOCATION MARKER -->

                <g transform="translate(320 22)">

                    <path d="M0 18
                             C0 -5 34 -5 34 18
                             C34 33 17 47 17 47
                             C17 47 0 33 0 18Z"
                          fill="#8CD9BD"/>

                    <circle cx="17" cy="17" r="6"
                            fill="#17483D"/>

                </g>

                <!-- GROUND SHADOW -->

                <ellipse cx="215" cy="222"
                         rx="160" ry="13"
                         fill="#071D16"
                         opacity=".35"/>

                <!-- BUS -->

                <g class="transport-bus">

                    <!-- BODY -->

                    <rect x="55" y="75"
                          width="310" height="132"
                          rx="23"
                          fill="url(#sakaytaBusBody)"/>

                    <!-- ROOF -->

                    <rect x="88" y="66"
                          width="220" height="13"
                          rx="6"
                          fill="#D6EDE3"/>

                    <!-- WINDOWS -->

                    <rect x="69" y="89"
                          width="54" height="61"
                          rx="7"
                          fill="url(#sakaytaWindow)"/>

                    <rect x="130" y="89"
                          width="54" height="61"
                          rx="7"
                          fill="url(#sakaytaWindow)"/>

                    <rect x="191" y="89"
                          width="54" height="61"
                          rx="7"
                          fill="url(#sakaytaWindow)"/>

                    <rect x="252" y="89"
                          width="43" height="61"
                          rx="7"
                          fill="url(#sakaytaWindow)"/>

                    <!-- FRONT WINDSHIELD -->

                    <path d="M303 89
                             H337
                             Q351 89 351 103
                             V150 H303 Z"
                          fill="url(#sakaytaWindow)"/>

                    <!-- WINDOW REFLECTIONS -->

                    <path d="M75 96 L105 96 L75 127Z"
                          fill="#FFFFFF"
                          opacity=".13"/>

                    <path d="M136 96 L166 96 L136 127Z"
                          fill="#FFFFFF"
                          opacity=".13"/>

                    <path d="M197 96 L227 96 L197 127Z"
                          fill="#FFFFFF"
                          opacity=".13"/>

                    <!-- GREEN BODY STRIPE -->

                    <path d="M55 163 H365 V184
                             Q365 207 342 207
                             H78
                             Q55 207 55 184Z"
                          fill="#087F68"/>

                    <!-- BRAND -->

                    <text x="206" y="187"
                          text-anchor="middle"
                          fill="#FFFFFF"
                          font-size="16"
                          font-weight="700"
                          letter-spacing="5">
                        SAKAYTA
                    </text>

                    <!-- FRONT LIGHT -->

                    <rect x="350" y="165"
                          width="15" height="10"
                          rx="3"
                          fill="#FFF2BC"/>

                    <!-- REAR LIGHT -->

                    <rect x="55" y="165"
                          width="8" height="13"
                          rx="2"
                          fill="#EF4444"/>

                    <!-- WHEELS -->

                    <circle cx="112" cy="205" r="23"
                            fill="#10231F"/>

                    <circle cx="112" cy="205" r="12"
                            fill="#A7C9BA"/>

                    <circle cx="112" cy="205" r="5"
                            fill="#42685A"/>

                    <circle cx="310" cy="205" r="23"
                            fill="#10231F"/>

                    <circle cx="310" cy="205" r="12"
                            fill="#A7C9BA"/>

                    <circle cx="310" cy="205" r="5"
                            fill="#42685A"/>

                </g>

                <!-- DECORATIVE POINTS -->

                <circle cx="35" cy="65" r="4"
                        fill="#8CD9BD"/>

                <circle cx="380" cy="100" r="3"
                        fill="#8CD9BD"/>

                <circle cx="80" cy="35" r="3"
                        fill="#8CD9BD"
                        opacity=".6"/>

            </svg>
        `;

        welcome.appendChild(illustration);

    }


    // ==========================================
    // SECTION HEADING
    // ==========================================

    const statsGrid = dashboard.querySelector(
        '.admin-stats'
    );

    if (statsGrid) {

        const heading = document.createElement('div');

        heading.className =
            'dashboard-section-heading';

        heading.innerHTML = `
            <div>
                <h2>Operations Overview</h2>
                <p>Monitor key transportation statistics.</p>
            </div>

            <span class="section-indicator">
                Current Records
            </span>
        `;

        statsGrid.before(heading);

    }


    // ==========================================
    // ANIMATED NUMBER COUNTERS
    // ==========================================

    function animateNumber(
        element,
        target,
        duration = 1600,
        delay = 0
    ) {

        if (
            !element ||
            !Number.isSafeInteger(target) ||
            target < 0
        ) {
            return;
        }

        const formattedTarget =
            target.toLocaleString('en-US');

        if (reducedMotion || target === 0) {

            element.textContent = formattedTarget;

            return;

        }

        element.textContent = '0';

        setTimeout(function () {

            let startTime = null;

            function animate(timestamp) {

                if (startTime === null) {
                    startTime = timestamp;
                }

                const progress = Math.min(
                    (timestamp - startTime) / duration,
                    1
                );

                const eased =
                    1 - Math.pow(1 - progress, 3);

                element.textContent = Math.floor(
                    target * eased
                ).toLocaleString('en-US');

                if (progress < 1) {

                    requestAnimationFrame(animate);

                } else {

                    element.textContent =
                        formattedTarget;

                }

            }

            requestAnimationFrame(animate);

        }, delay);

    }


    const counters = dashboard.querySelectorAll(
        '.admin-stat-card h2'
    );

    counters.forEach(function (counter, index) {

        const target = Number(
            counter.textContent.trim().replace(/,/g, '')
        );

        animateNumber(
            counter,
            target,
            1600,
            150 + index * 100
        );

    });


    // ==========================================
    // STATUS COLORS
    // ==========================================

    const statusColors = {

        available: '#087F68',

        unavailable: '#94A3B8',

        maintenance: '#D97706',

        scheduled: '#087F68',

        boarding: '#0891B2',

        departed: '#7C3AED',

        completed: '#16A34A',

        cancelled: '#DC2626'

    };


    // ==========================================
    // READ ACTUAL DASHBOARD DATA
    // ==========================================

    function readOverviewData(card) {

        const rows = card.querySelectorAll(
            '.overview-item'
        );

        return Array.from(rows).map(function (row) {

            const label = row.querySelector(
                '.overview-label'
            );

            const value = row.querySelector(
                'strong'
            );

            const name = label
                ? label.textContent.trim()
                : '';

            const count = value
                ? Number(
                    value.textContent
                        .trim()
                        .replace(/,/g, '')
                )
                : 0;

            return {

                row: row,

                name: name,

                status: name.toLowerCase(),

                value:
                    Number.isSafeInteger(count) &&
                    count >= 0
                        ? count
                        : 0

            };

        });

    }


    // ==========================================
    // VEHICLE DONUT CHART
    // ==========================================

    const overviewCards = dashboard.querySelectorAll(
        '.admin-overview-grid .admin-card'
    );

    const vehicleCard = overviewCards[0];

    if (vehicleCard) {

        const data = readOverviewData(vehicleCard);

        const total = data.reduce(
            function (sum, item) {
                return sum + item.value;
            },
            0
        );

        const chart = document.createElement('div');

        chart.className = 'vehicle-chart';

        chart.setAttribute('aria-hidden', 'true');

        const svgNS =
            'http://www.w3.org/2000/svg';

        const svg = document.createElementNS(
            svgNS,
            'svg'
        );

        svg.setAttribute(
            'viewBox',
            '0 0 180 180'
        );

        const radius = 72;

        const circumference =
            2 * Math.PI * radius;


        // CHART BACKGROUND

        const track = document.createElementNS(
            svgNS,
            'circle'
        );

        track.setAttribute('cx', '90');

        track.setAttribute('cy', '90');

        track.setAttribute('r', String(radius));

        track.setAttribute('fill', 'none');

        track.setAttribute('stroke', '#EAF0ED');

        track.setAttribute('stroke-width', '16');

        svg.appendChild(track);


        // CHART SEGMENTS

        let offset = 0;

        const segments = [];

        data.forEach(function (item) {

            if (item.value === 0 || total === 0) {
                return;
            }

            const length =
                (item.value / total) * circumference;

            const circle = document.createElementNS(
                svgNS,
                'circle'
            );

            circle.setAttribute(
                'class',
                'vehicle-chart-segment'
            );

            circle.setAttribute('cx', '90');

            circle.setAttribute('cy', '90');

            circle.setAttribute(
                'r',
                String(radius)
            );

            circle.setAttribute(
                'stroke',
                statusColors[item.status] ||
                '#94A3B8'
            );

            circle.setAttribute(
                'transform',
                'rotate(-90 90 90)'
            );

            circle.setAttribute(
                'stroke-dashoffset',
                String(-offset)
            );

            circle.setAttribute(
                'stroke-dasharray',
                `0 ${circumference}`
            );

            svg.appendChild(circle);

            segments.push({
                element: circle,
                length: length
            });

            offset += length;

        });

        chart.appendChild(svg);


        // CHART CENTER

        const center = document.createElement('div');

        center.className =
            'vehicle-chart-center';

        const centerNumber =
            document.createElement('strong');

        centerNumber.textContent =
            total.toLocaleString('en-US');

        const centerLabel =
            document.createElement('span');

        centerLabel.textContent =
            'Total Vehicles';

        center.appendChild(centerNumber);

        center.appendChild(centerLabel);

        chart.appendChild(center);

        const overviewList =
            vehicleCard.querySelector(
                '.overview-list'
            );

        if (overviewList) {

            overviewList.before(chart);

        }

        animateNumber(
            centerNumber,
            total,
            1600,
            400
        );


        // ANIMATE CHART SEGMENTS

        function showDonut() {

            segments.forEach(function (segment) {

                segment.element.setAttribute(
                    'stroke-dasharray',
                    `${segment.length} ${circumference}`
                );

            });

        }

        if (reducedMotion) {

            showDonut();

        } else {

            setTimeout(showDonut, 400);

        }

    }


    // ==========================================
    // TRIP STATUS BAR CHART
    // ==========================================

    const tripCard = overviewCards[1];

    if (tripCard) {

        const data = readOverviewData(tripCard);

        const total = data.reduce(
            function (sum, item) {
                return sum + item.value;
            },
            0
        );

        const summary = document.createElement('div');

        summary.className =
            'trip-chart-summary';

        const totalNumber =
            document.createElement('strong');

        totalNumber.textContent =
            total.toLocaleString('en-US');

        const summaryLabel =
            document.createElement('span');

        summaryLabel.textContent =
            'Total Recorded Trips';

        summary.appendChild(totalNumber);

        summary.appendChild(summaryLabel);

        const overviewList =
            tripCard.querySelector(
                '.overview-list'
            );

        if (overviewList) {

            overviewList.before(summary);

        }

        animateNumber(
            totalNumber,
            total,
            1600,
            400
        );


        // CREATE PROPORTIONAL BARS

        data.forEach(function (item, index) {

            item.row.classList.add(
                'trip-chart-item'
            );

            const percentage = total > 0
                ? (item.value / total) * 100
                : 0;

            const track =
                document.createElement('div');

            track.className =
                'trip-chart-track';

            track.setAttribute(
                'aria-hidden',
                'true'
            );

            const fill =
                document.createElement('div');

            fill.className =
                'trip-chart-fill';

            fill.style.backgroundColor =
                statusColors[item.status] ||
                '#94A3B8';

            track.title =
                `${percentage.toFixed(1)}% of recorded trips`;

            track.appendChild(fill);

            item.row.appendChild(track);

            function showBar() {

                fill.style.width =
                    `${percentage}%`;

            }

            if (reducedMotion) {

                showBar();

            } else {

                setTimeout(
                    showBar,
                    450 + index * 150
                );

            }

        });

    }

});
