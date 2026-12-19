document.addEventListener('DOMContentLoaded', function () {

    const page = document.querySelector(
        '.driver-history-page'
    );

    if (!page) return;

    const API = '../api/driver_trip_history.php';

    const search = document.getElementById('historySearch');
    const status = document.getElementById('historyStatus');
    const dateFrom = document.getElementById('historyDateFrom');
    const dateTo = document.getElementById('historyDateTo');

    const refresh = document.getElementById('refreshHistory');
    const clear = document.getElementById('clearHistoryFilters');

    const empty = document.getElementById('historyEmpty');
    const emptyTitle = document.getElementById('historyEmptyTitle');
    const emptyText = document.getElementById('historyEmptyText');

    const count = document.getElementById('historyCount');
    const message = document.getElementById('historyMessage');

    const modal = document.getElementById('historyDetailsModal');
    const modalContent = document.getElementById('historyDetailsContent');

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    let trips = [];
    let loading = false;
    let detailsVersion = 0;

    const counterAnimations = new Map();

    // ==========================================
    // SAFE OUTPUT
    // ==========================================

    function escapeHtml(value) {

        return String(value ?? '').replace(
            /[&<>"']/g,
            function (character) {

                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                }[character];

            }
        );

    }

    function money(value) {

        return Number(value || 0).toLocaleString(
            'en-PH',
            {
                style: 'currency',
                currency: 'PHP'
            }
        );

    }

    function number(value) {

        return Number(value || 0).toLocaleString('en-US');

    }

    function formatDate(value) {

        if (!value) return 'Not available';

        const date = new Date(
            String(value).slice(0, 10) + 'T00:00:00'
        );

        if (Number.isNaN(date.getTime())) {
            return value;
        }

        return date.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric'
        });

    }

    function formatTime(value) {

        if (!value) return 'Not available';

        const parts = String(value).split(':');

        const hour = Number(parts[0]);

        if (
            parts.length < 2 ||
            !Number.isInteger(hour) ||
            hour < 0 ||
            hour > 23
        ) {
            return value;
        }

        return (
            (hour % 12 || 12) +
            ':' +
            parts[1] +
            (hour >= 12 ? ' PM' : ' AM')
        );

    }

    function formatDateTime(value) {

        if (!value) return 'Not available';

        const parts = String(value).split(/[ T]/);

        return formatDate(parts[0]) +
            (parts[1] ? ' · ' + formatTime(parts[1]) : '');

    }

    function tripCode(id) {

        return '#TRP-' + String(id).padStart(5, '0');

    }

    function statusBadge(value) {

        const labels = {
            completed: 'Completed',
            cancelled: 'Cancelled',
            pending: 'Pending',
            confirmed: 'Confirmed',
            picked_up: 'Picked Up',
            rejected: 'Rejected'
        };

        const safeStatus = Object.prototype.hasOwnProperty.call(
            labels,
            value
        ) ? value : '';

        return `
            <span class="dh-status ${safeStatus}">
                ${escapeHtml(labels[safeStatus] || 'Unknown')}
            </span>
        `;

    }

    // ==========================================
    // API REQUEST
    // ==========================================

    async function request(url) {

        const controller = new AbortController();

        const timeout = setTimeout(function () {
            controller.abort();
        }, 15000);

        try {

            const response = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json'
                },
                signal: controller.signal
            });

            const result = await response.json();

            if (!response.ok || !result.success) {

                throw new Error(
                    result.message ||
                    'Unable to retrieve trip history.'
                );

            }

            return result.data;

        } finally {

            clearTimeout(timeout);

        }

    }

    // ==========================================
    // ANIMATED BANNER
    // ==========================================

    const banner = document.createElement('section');

    banner.className = 'dh-banner';

    banner.innerHTML = `

        <div class="dh-banner-content">

            <span class="dh-banner-label">
                SAKAYTA · JOURNEY RECORDS
            </span>

            <h1>Every journey counts.</h1>

            <p>
                Review your completed journeys, passenger
                records and estimated fares in one organized
                workspace.
            </p>

            <div class="dh-banner-tag">
                <i class="bi bi-clock-history"></i>
                Your journey at a glance
            </div>

        </div>

        <div class="dh-banner-art" aria-hidden="true">

            <svg viewBox="0 0 320 240"
                 xmlns="http://www.w3.org/2000/svg">

                <circle cx="165" cy="120" r="105"
                        fill="#ffffff" opacity=".06"/>

                <g class="dh-art-board">

                    <rect x="90" y="25"
                          width="170" height="195"
                          rx="18" fill="#eaf5f0"/>

                    <rect x="135" y="12"
                          width="80" height="30"
                          rx="10" fill="#49b89b"/>

                    <rect x="110" y="65"
                          width="27" height="27"
                          rx="6" fill="#087f68"/>

                    <path d="M116 78 L122 84 L132 72"
                          stroke="#ffffff"
                          stroke-width="3"
                          fill="none"/>

                    <rect x="150" y="74"
                          width="85" height="9"
                          rx="4" fill="#87b9a9"/>

                    <rect x="110" y="108"
                          width="27" height="27"
                          rx="6" fill="#087f68"/>

                    <path d="M116 121 L122 127 L132 115"
                          stroke="#ffffff"
                          stroke-width="3"
                          fill="none"/>

                    <rect x="150" y="117"
                          width="70" height="9"
                          rx="4" fill="#87b9a9"/>

                    <rect x="110" y="151"
                          width="27" height="27"
                          rx="6" fill="#087f68"/>

                    <path d="M116 164 L122 170 L132 158"
                          stroke="#ffffff"
                          stroke-width="3"
                          fill="none"/>

                    <rect x="150" y="160"
                          width="85" height="9"
                          rx="4" fill="#87b9a9"/>

                </g>

                <g class="dh-art-bus">

                    <rect x="15" y="160"
                          width="145" height="55"
                          rx="12" fill="#087f68"
                          stroke="#a7f3d0"
                          stroke-width="2"/>

                    <rect x="25" y="168"
                          width="32" height="22"
                          rx="4" fill="#eaf5f0"/>

                    <rect x="64" y="168"
                          width="32" height="22"
                          rx="4" fill="#eaf5f0"/>

                    <rect x="103" y="168"
                          width="44" height="22"
                          rx="4" fill="#eaf5f0"/>

                    <circle cx="45" cy="215"
                            r="12" fill="#334155"/>

                    <circle cx="130" cy="215"
                            r="12" fill="#334155"/>

                    <circle cx="45" cy="215"
                            r="5" fill="#cbd5e1"/>

                    <circle cx="130" cy="215"
                            r="5" fill="#cbd5e1"/>

                </g>

            </svg>

        </div>

    `;

    page.prepend(banner);

    // ==========================================
    // PASSENGER BREAKDOWN
    // ==========================================

    const breakdown = document.createElement('section');

    breakdown.className = 'dh-breakdown';

    breakdown.innerHTML = `

        <h2>Passenger Breakdown</h2>

        <p>
            Completed pickup and walk-in passenger totals.
        </p>

        <div class="dh-breakdown-grid">

            <div>

                <div class="dh-breakdown-label">

                    <span>
                        <i class="bi bi-geo-alt"></i>
                        Pickup Passengers
                    </span>

                    <strong id="dhPickupTotal">0</strong>

                </div>

                <div class="dh-progress-track">

                    <div id="dhPickupProgress"
                         class="dh-progress-fill"></div>

                </div>

            </div>

            <div>

                <div class="dh-breakdown-label">

                    <span>
                        <i class="bi bi-person-walking"></i>
                        Walk-in Passengers
                    </span>

                    <strong id="dhWalkinTotal">0</strong>

                </div>

                <div class="dh-progress-track">

                    <div id="dhWalkinProgress"
                         class="dh-progress-fill walkin"></div>

                </div>

            </div>

        </div>

    `;

    page.querySelector('.dh-stats').after(breakdown);

    // ==========================================
    // REPLACE TABLE WITH CARD WORKSPACE
    // ==========================================

    const tableWrapper = page.querySelector(
        '.dh-table-wrapper'
    );

    const grid = document.createElement('div');

    grid.className = 'dh-history-grid';

    grid.id = 'historyCards';

    tableWrapper.replaceWith(grid);

    // ==========================================
    // STATUS TABS
    // ==========================================

    const tabs = document.createElement('div');

    tabs.className = 'dh-filter-tabs';

    tabs.setAttribute('role', 'group');

    tabs.setAttribute(
        'aria-label',
        'Filter trips by status'
    );

    [
        ['', 'All Trips'],
        ['completed', 'Completed'],
        ['cancelled', 'Cancelled']
    ].forEach(function (item) {

        const button = document.createElement('button');

        button.type = 'button';

        button.className = 'dh-filter-tab';

        button.dataset.status = item[0];

        button.textContent = item[1];

        button.addEventListener('click', function () {

            status.value = item[0];

            renderTrips();

        });

        tabs.appendChild(button);

    });

    page.querySelector('.dh-filters').before(tabs);

    function syncTabs() {

        tabs.querySelectorAll('button').forEach(function (button) {

            const active = button.dataset.status === status.value;

            button.classList.toggle('active', active);

            button.setAttribute('aria-pressed', String(active));

        });

    }

    // ==========================================
    // ANIMATED COUNTERS
    // ==========================================

    function animateCounter(id, value, currency = false) {

        const element = document.getElementById(id);

        if (!element) return;

        const target = Number(value || 0);

        const formatter = currency ? money : number;

        if (counterAnimations.has(id)) {

            cancelAnimationFrame(counterAnimations.get(id));

        }

        if (reduceMotion || target <= 0) {

            element.textContent = formatter(target);

            return;

        }

        let start = null;

        function update(timestamp) {

            if (start === null) start = timestamp;

            const progress = Math.min(
                (timestamp - start) / 1800,
                1
            );

            const eased = 1 - Math.pow(1 - progress, 3);

            const current = target * eased;

            element.textContent = formatter(
                currency ? current : Math.round(current)
            );

            if (progress < 1) {

                counterAnimations.set(
                    id,
                    requestAnimationFrame(update)
                );

            } else {

                element.textContent = formatter(target);

                counterAnimations.delete(id);

            }

        }

        counterAnimations.set(
            id,
            requestAnimationFrame(update)
        );

    }

    function updateStatistics(stats) {

        animateCounter(
            'completedTrips',
            stats.completed_trips
        );

        animateCounter(
            'cancelledTrips',
            stats.cancelled_trips
        );

        animateCounter(
            'passengersServed',
            stats.passengers_served
        );

        animateCounter(
            'estimatedTotalFare',
            stats.estimated_total_fare,
            true
        );

        const pickup = Number(
            stats.completed_pickup_seats || 0
        );

        const walkin = Number(
            stats.completed_walk_in_seats || 0
        );

        const total = pickup + walkin;

        animateCounter('dhPickupTotal', pickup);

        animateCounter('dhWalkinTotal', walkin);

        document.getElementById(
            'dhPickupProgress'
        ).style.width = (
            total ? pickup / total * 100 : 0
        ) + '%';

        document.getElementById(
            'dhWalkinProgress'
        ).style.width = (
            total ? walkin / total * 100 : 0
        ) + '%';

    }

    // ==========================================
    // REUSABLE TRIP INFORMATION
    // ==========================================

    function detail(label, value) {

        return `

            <div class="dh-detail">

                <span>${escapeHtml(label)}</span>

                <strong>${escapeHtml(value)}</strong>

            </div>

        `;

    }

    function passengerSummary(trip) {

        return `

            <div class="dh-passenger-summary">

                <div class="dh-passenger-stat">

                    <span>Pickup Passengers</span>

                    <strong>
                        ${number(trip.completed_pickup_seats)}
                    </strong>

                </div>

                <div class="dh-passenger-stat">

                    <span>Walk-in Passengers</span>

                    <strong>
                        ${number(trip.completed_walk_in_seats)}
                    </strong>

                </div>

                <div class="dh-passenger-stat">

                    <span>Total Served</span>

                    <strong>
                        ${number(trip.passengers_served)}
                    </strong>

                </div>

            </div>

        `;

    }

    function routeSection(trip) {

        return `

            <div class="dh-route">

                <div class="dh-route-icon">

                    <i class="bi bi-bus-front-fill"></i>

                </div>

                <div class="dh-route-content">

                    <h3>
                        ${escapeHtml(trip.origin_name)}
                        &rarr;
                        ${escapeHtml(trip.destination_name)}
                    </h3>

                    <p>
                        ${escapeHtml(trip.vehicle_name)}
                        ·
                        ${escapeHtml(trip.type_name)}
                        ·
                        ${escapeHtml(trip.plate_number)}
                    </p>

                    <div class="dh-route-line"
                         aria-hidden="true">

                        <span class="dh-route-dot"></span>

                        <span class="dh-route-dash"></span>

                        <i class="bi bi-bus-front"></i>

                        <span class="dh-route-dash"></span>

                        <span class="dh-route-dot"></span>

                    </div>

                </div>

            </div>

        `;

    }

    // ==========================================
    // RENDER TRIP CARDS
    // ==========================================

    function renderTrips() {

        syncTabs();

        const keyword = search.value.trim().toLowerCase();

        if (
            dateFrom.value &&
            dateTo.value &&
            dateFrom.value > dateTo.value
        ) {

            grid.replaceChildren();

            empty.hidden = false;

            emptyTitle.textContent = 'Invalid Date Range';

            emptyText.textContent =
                'The start date must not be after the end date.';

            count.textContent =
                'Showing 0 of ' + trips.length + ' trips';

            return;

        }

        const filtered = trips.filter(function (trip) {

            const searchable = [

                tripCode(trip.trip_id),
                trip.route_name,
                trip.origin_name,
                trip.destination_name,
                trip.vehicle_name,
                trip.plate_number,
                trip.type_name,
                trip.terminal_name

            ].join(' ').toLowerCase();

            return (

                (!keyword || searchable.includes(keyword)) &&

                (!status.value ||
                    trip.trip_status === status.value) &&

                (!dateFrom.value ||
                    trip.departure_date >= dateFrom.value) &&

                (!dateTo.value ||
                    trip.departure_date <= dateTo.value)

            );

        });

        grid.innerHTML = filtered.map(function (trip) {

            return `

                <article class="dh-trip-card">

                    <div class="dh-trip-header">

                        <span class="dh-trip-id">
                            ${escapeHtml(tripCode(trip.trip_id))}
                        </span>

                        ${statusBadge(trip.trip_status)}

                    </div>

                    ${routeSection(trip)}

                    <div class="dh-trip-details">

                        ${detail(
                            'Departure Date',
                            formatDate(trip.departure_date)
                        )}

                        ${detail(
                            'Departure Time',
                            formatTime(trip.departure_time)
                        )}

                        ${detail(
                            'Fare per Passenger',
                            money(trip.fare)
                        )}

                        ${detail(
                            'Departure Terminal',
                            trip.terminal_name || 'Not recorded'
                        )}

                        ${detail(
                            'Vehicle Capacity',
                            number(trip.total_seats) + ' seats'
                        )}

                        ${detail(
                            'Pickup Requests',
                            number(trip.total_requests)
                        )}

                    </div>

                    ${passengerSummary(trip)}

                    <div class="dh-trip-footer">

                        <div class="dh-fare">

                            <span>Estimated Total Fare</span>

                            <strong>
                                ${money(trip.estimated_total_fare)}
                            </strong>

                        </div>

                        <button type="button"
                                class="dh-primary dh-view-details"
                                data-trip-id="${Number(trip.trip_id)}">

                            <i class="bi bi-eye"></i>

                            View Details

                        </button>

                    </div>

                </article>

            `;

        }).join('');

        empty.hidden = filtered.length !== 0;

        emptyTitle.textContent = 'No Trip History Found';

        emptyText.textContent = trips.length
            ? 'No trips match your selected filters.'
            : 'Your completed and cancelled trips will appear here.';

        count.textContent =
            'Showing ' +
            filtered.length +
            ' of ' +
            trips.length +
            ' trips';

    }

    // ==========================================
    // LOAD HISTORY
    // ==========================================

    async function loadHistory() {

        if (loading) return;

        loading = true;

        refresh.disabled = true;

        message.hidden = true;

        if (!trips.length) {

            empty.hidden = false;

            emptyTitle.textContent = 'Loading Trip History';

            emptyText.textContent =
                'Retrieving your previous trips...';

        }

        try {

            const data = await request(API);

            trips = Array.isArray(data.trips)
                ? data.trips
                : [];

            updateStatistics(data.statistics || {});

            renderTrips();

        } catch (error) {

            message.className = 'error';

            message.textContent = error.name === 'AbortError'
                ? 'Request timed out. Please try again.'
                : error.message;

            message.hidden = false;

            if (!trips.length) {

                empty.hidden = false;

                emptyTitle.textContent =
                    'Unable to Load Trip History';

                emptyText.textContent =
                    'Please refresh and try again.';

            }

        } finally {

            loading = false;

            refresh.disabled = false;

        }

    }

    // ==========================================
    // TRIP DETAILS MODAL
    // ==========================================

    async function openDetails(tripId) {

        const version = ++detailsVersion;

        modalContent.textContent =
            'Loading trip details...';

        if (!modal.open) {

            modal.showModal();

        }

        try {

            const data = await request(
                API + '?trip_id=' + encodeURIComponent(tripId)
            );

            if (version !== detailsVersion || !modal.open) {
                return;
            }

            const trip = data.trip;

            const passengers = Array.isArray(data.passengers)
                ? data.passengers
                : [];

            const passengerRecords = passengers.map(
                function (passenger) {

                    return `

                        <div class="dh-passenger-record">

                            <h4>
                                ${escapeHtml(passenger.passenger_name)}
                            </h4>

                            ${statusBadge(passenger.request_status)}

                            <p>
                                Requested seats:
                                ${number(passenger.number_of_seats)}
                            </p>

                            <p>
                                Estimated fare:
                                ${money(passenger.estimated_fare)}
                            </p>

                            <p>
                                Requested:
                                ${escapeHtml(
                                    formatDateTime(
                                        passenger.requested_at
                                    )
                                )}
                            </p>

                            <p>
                                Confirmed:
                                ${escapeHtml(
                                    formatDateTime(
                                        passenger.confirmed_at
                                    )
                                )}
                            </p>

                            <p>
                                Picked up:
                                ${escapeHtml(
                                    formatDateTime(
                                        passenger.picked_up_at
                                    )
                                )}
                            </p>

                            <p>
                                Driver notes:
                                ${escapeHtml(
                                    passenger.driver_notes ||
                                    'No notes'
                                )}
                            </p>

                        </div>

                    `;

                }
            ).join('');

            modalContent.innerHTML = `

                <div class="dh-trip-header">

                    <span class="dh-trip-id">
                        ${escapeHtml(tripCode(trip.trip_id))}
                    </span>

                    ${statusBadge(trip.trip_status)}

                </div>

                ${routeSection(trip)}

                <div class="dh-trip-details">

                    ${detail(
                        'Departure',
                        formatDate(trip.departure_date) +
                        ' · ' +
                        formatTime(trip.departure_time)
                    )}

                    ${detail(
                        'Estimated Arrival',
                        formatDateTime(trip.estimated_arrival)
                    )}

                    ${detail(
                        'Distance',
                        number(trip.distance_km) + ' km'
                    )}

                    ${detail(
                        'Estimated Duration',
                        number(trip.estimated_duration_minutes) +
                        ' minutes'
                    )}

                    ${detail(
                        'Departure Terminal',
                        trip.terminal_name || 'Not recorded'
                    )}

                    ${detail(
                        'Fare per Passenger',
                        money(trip.fare)
                    )}

                </div>

                ${passengerSummary(trip)}

                <div class="dh-fare">

                    <span>Estimated Total Fare</span>

                    <strong>
                        ${money(trip.estimated_total_fare)}
                    </strong>

                </div>

                <h3 class="dh-modal-section-title">
                    Walk-in Passenger Records
                </h3>

                <div class="dh-modal-note">

                    Recorded walk-in passengers:
                    ${number(trip.walk_in_passengers)}.

                    Walk-in passengers are recorded as a count
                    and do not have individual pickup request records.

                </div>

                <h3 class="dh-modal-section-title">
                    Passenger Pickup Records
                </h3>

                ${passengerRecords || `
                    <div class="dh-modal-note">
                        No passenger pickup requests recorded.
                    </div>
                `}

                <div class="dh-modal-note">

                    Estimated fares do not represent
                    verified payments.

                </div>

            `;

        } catch (error) {

            if (version !== detailsVersion || !modal.open) {
                return;
            }

            modalContent.textContent =
                error.name === 'AbortError'
                    ? 'Request timed out. Please try again.'
                    : error.message;

        }

    }

    // ==========================================
    // EVENT LISTENERS
    // ==========================================

    search.addEventListener('input', renderTrips);

    status.addEventListener('change', renderTrips);

    dateFrom.addEventListener('change', renderTrips);

    dateTo.addEventListener('change', renderTrips);

    refresh.addEventListener('click', loadHistory);

    clear.addEventListener('click', function () {

        search.value = '';

        status.value = '';

        dateFrom.value = '';

        dateTo.value = '';

        renderTrips();

    });

    grid.addEventListener('click', function (event) {

        const button = event.target.closest(
            '.dh-view-details'
        );

        if (!button) return;

        openDetails(button.dataset.tripId);

    });

    document.getElementById(
        'closeHistoryDetails'
    ).addEventListener('click', function () {

        modal.close();

    });

    document.getElementById(
        'closeHistoryModal'
    ).addEventListener('click', function () {

        modal.close();

    });

    modal.addEventListener('close', function () {

        detailsVersion++;

    });

    modal.addEventListener('click', function (event) {

        if (event.target !== modal) return;

        const rect = modal.getBoundingClientRect();

        const outside =

            event.clientX < rect.left ||

            event.clientX > rect.right ||

            event.clientY < rect.top ||

            event.clientY > rect.bottom;

        if (outside) {

            modal.close();

        }

    });

    // INITIAL LOAD

    syncTabs();

    loadHistory();

});
