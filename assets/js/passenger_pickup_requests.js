
document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    const page = document.querySelector('.passenger-pickup-page');

    if (!page) return;

    const statusFilter = document.getElementById('statusFilter');

    const cards = Array.from(
        page.querySelectorAll('.request-card')
    );

    const noFilterResults = document.getElementById('noFilterResults');
    const modal = document.getElementById('cancelModal');
    const keepButton = document.getElementById('keepRequestBtn');
    const confirmButton = document.getElementById('confirmCancelBtn');
    const cancelMessage = document.getElementById('cancelMessage');

    let selectedRequestId = null;
    let isCancelling = false;

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;


    // ==========================================
    // ANIMATED BANNER
    // ==========================================

    const banner = document.createElement('section');

    banner.className = 'pr-banner';

    banner.innerHTML = `
        <div class="pr-banner-content">

            <span class="pr-banner-label">
                SAKAYTA · PASSENGER SERVICES
            </span>

            <h1>Your ride, your journey.</h1>

            <p>
                Manage your pickup requests,
                monitor your travel status and
                stay updated on your upcoming trips.
            </p>

            <a href="find_ride.php" class="new-request-btn">
                <i class="bi bi-search"></i>
                Find a Ride
            </a>

        </div>

        <div class="pr-banner-art" aria-hidden="true">

            <svg viewBox="0 0 320 250"
                 xmlns="http://www.w3.org/2000/svg">

                <circle cx="160" cy="125" r="112"
                        fill="#FFFFFF" opacity=".06"/>

                <circle cx="160" cy="125" r="95"
                        fill="none" stroke="#FFFFFF"
                        opacity=".13"/>

                <path d="M30 75 L105 45 L185 80
                         L270 50 V190 L185 220
                         L105 185 L30 215Z"
                      fill="#B6DCD0"/>

                <path d="M105 45 L185 80 V220 L105 185Z"
                      fill="#EAF5F0"/>

                <path d="M45 175 Q90 100 145 155 T255 100"
                      fill="none"
                      stroke="#087F68"
                      stroke-width="5"
                      stroke-dasharray="8 7"
                      stroke-linecap="round"/>

                <g class="pr-floating-pin">

                    <path d="M235 25 C205 25 190 52 204 77
                             L235 120 L266 77
                             C280 52 265 25 235 25Z"
                          fill="#087F68"
                          stroke="#FFFFFF"
                          stroke-width="3"/>

                    <circle cx="235" cy="57" r="14"
                            fill="#FFFFFF"/>

                </g>

                <g class="pr-floating-vehicle">

                    <rect x="50" y="135" width="135"
                          height="60" rx="14"
                          fill="#FFFFFF"/>

                    <rect x="62" y="145" width="30"
                          height="24" rx="5"
                          fill="#087F68"/>

                    <rect x="99" y="145" width="30"
                          height="24" rx="5"
                          fill="#087F68"/>

                    <rect x="136" y="145" width="36"
                          height="24" rx="5"
                          fill="#087F68"/>

                    <rect x="50" y="178" width="135"
                          height="8" fill="#49B89B"/>

                    <circle cx="78" cy="194" r="13"
                            fill="#142D28"
                            stroke="#FFFFFF"
                            stroke-width="3"/>

                    <circle cx="157" cy="194" r="13"
                            fill="#142D28"
                            stroke="#FFFFFF"
                            stroke-width="3"/>

                </g>

            </svg>

        </div>
    `;

    page.prepend(banner);


    // ==========================================
    // ANIMATED STATISTICS
    // ==========================================

    function animateCounters() {

        page.querySelectorAll('.request-stat-card h2')
            .forEach(function (counter) {

                const target = Number(counter.textContent.trim());

                if (!Number.isFinite(target)) return;

                if (reducedMotion || target === 0) {
                    counter.textContent = target;
                    return;
                }

                const duration = 1800;
                let startTime = null;

                function update(timestamp) {

                    if (startTime === null) {
                        startTime = timestamp;
                    }

                    const progress = Math.min(
                        (timestamp - startTime) / duration,
                        1
                    );

                    const eased = 1 - Math.pow(1 - progress, 3);

                    counter.textContent = Math.floor(
                        target * eased
                    );

                    if (progress < 1) {
                        requestAnimationFrame(update);
                    } else {
                        counter.textContent = target;
                    }
                }

                requestAnimationFrame(update);

            });
    }

    animateCounters();


    // ==========================================
    // STATUS FILTER TABS
    // ==========================================

    const statuses = [
        { value: 'all', label: 'All Requests' },
        { value: 'pending', label: 'Pending' },
        { value: 'confirmed', label: 'Confirmed' },
        { value: 'picked_up', label: 'Picked Up' },
        { value: 'completed', label: 'Completed' },
        { value: 'cancelled', label: 'Cancelled' },
        { value: 'rejected', label: 'Rejected' }
    ];

    const filterCard = page.querySelector('.request-filter-card');

    const tabs = document.createElement('div');

    tabs.className = 'pr-status-tabs';
    tabs.setAttribute('aria-label', 'Filter pickup requests');

    statuses.forEach(function (status) {

        const count = status.value === 'all'
            ? cards.length
            : cards.filter(function (card) {
                return card.dataset.status === status.value;
            }).length;

        const button = document.createElement('button');

        button.type = 'button';
        button.className = 'pr-tab';
        button.dataset.status = status.value;

        const label = document.createElement('span');
        label.textContent = status.label;

        const countElement = document.createElement('span');

        countElement.className = 'pr-tab-count';
        countElement.textContent = count;

        button.append(label, countElement);

        button.addEventListener('click', function () {

            if (statusFilter) {
                statusFilter.value = status.value;
            }

            filterRequests(status.value);

        });

        tabs.append(button);

    });

    if (filterCard) {
        filterCard.append(tabs);
    }

    const originalFilter = page.querySelector('.request-filter');

    if (originalFilter && filterCard) {
        originalFilter.hidden = true;
    }


    // ==========================================
    // FILTER REQUEST CARDS
    // ==========================================

    function filterRequests(selectedStatus) {

        let visibleCount = 0;

        cards.forEach(function (card) {

            const visible =
                selectedStatus === 'all' ||
                card.dataset.status === selectedStatus;

            card.hidden = !visible;

            if (visible) {
                visibleCount++;
            }

        });

        if (noFilterResults) {
            noFilterResults.hidden = visibleCount !== 0;
        }

        tabs.querySelectorAll('.pr-tab').forEach(function (button) {

            const active =
                button.dataset.status === selectedStatus;

            button.classList.toggle('active', active);

            button.setAttribute(
                'aria-pressed',
                String(active)
            );

        });

    }

    if (statusFilter) {

        statusFilter.addEventListener('change', function () {
            filterRequests(this.value);
        });

    }

    filterRequests(
        statusFilter ? statusFilter.value : 'all'
    );


    // ==========================================
    // ROUTE VISUALIZATION
    // ==========================================

    cards.forEach(function (card) {

        const header = card.querySelector('.request-card-header');

        if (!header) return;

        const routeLine = document.createElement('div');

        routeLine.className = 'pr-route-line';
        routeLine.setAttribute('aria-hidden', 'true');

        routeLine.innerHTML = `
            <span class="pr-route-dot"></span>

            <span class="pr-route-vehicle">
                <i class="bi bi-bus-front-fill"></i>
            </span>

            <span class="pr-route-dot"></span>
        `;

        const vehicleIcon = card.querySelector(
            '.request-vehicle-icon i'
        );

        if (vehicleIcon) {
            routeLine.querySelector('i').className =
                vehicleIcon.className;
        }

        header.after(routeLine);

    });


    // ==========================================
    // CANCEL REQUEST MESSAGES
    // ==========================================

    function showMessage(message, type) {

        if (!cancelMessage) return;

        cancelMessage.textContent = message;
        cancelMessage.className = type;
        cancelMessage.hidden = false;

    }

    function clearMessage() {

        if (!cancelMessage) return;

        cancelMessage.textContent = '';
        cancelMessage.className = '';
        cancelMessage.hidden = true;

    }


    // ==========================================
    // OPEN CANCEL MODAL
    // ==========================================

    page.querySelectorAll('.cancel-request-btn')
        .forEach(function (button) {

            button.addEventListener('click', function () {

                if (!modal || isCancelling) return;

                selectedRequestId = Number(
                    button.dataset.requestId
                );

                if (
                    !Number.isInteger(selectedRequestId) ||
                    selectedRequestId < 1
                ) {
                    return;
                }

                clearMessage();

                if (!modal.open) {
                    modal.showModal();
                }

            });

        });


    // ==========================================
    // CLOSE CANCEL MODAL
    // ==========================================

    if (keepButton && modal) {

        keepButton.addEventListener('click', function () {

            if (isCancelling) return;

            modal.close();

        });

    }

    if (modal) {

        modal.addEventListener('cancel', function (event) {

            if (isCancelling) {
                event.preventDefault();
            }

        });

        modal.addEventListener('close', function () {

            selectedRequestId = null;
            clearMessage();

        });

        modal.addEventListener('click', function (event) {

            if (isCancelling || event.target !== modal) {
                return;
            }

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

    }


    // ==========================================
    // CONFIRM CANCELLATION
    // ==========================================

    if (confirmButton) {

        confirmButton.addEventListener(
            'click',
            async function () {

                if (isCancelling || !selectedRequestId) {
                    return;
                }

                const csrfElement = document.querySelector(
                    'meta[name="csrf-token"]'
                );

                if (!csrfElement || !csrfElement.content) {

                    showMessage(
                        'Security token missing. Please refresh.',
                        'error'
                    );

                    return;
                }

                isCancelling = true;

                confirmButton.disabled = true;

                if (keepButton) {
                    keepButton.disabled = true;
                }

                confirmButton.textContent = 'Cancelling...';

                showMessage(
                    'Processing your cancellation request...',
                    'info'
                );

                try {

                    const response = await fetch(
                        '../api/pickup_requests.php',
                        {
                            method: 'PATCH',
                            credentials: 'same-origin',

                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json'
                            },

                            body: JSON.stringify({
                                request_id: selectedRequestId,
                                action: 'cancel',
                                csrf_token: csrfElement.content
                            })
                        }
                    );

                    const result = await response.json();

                    if (!response.ok || !result.success) {
                        throw new Error(
                            result.message ||
                            'Unable to cancel request.'
                        );
                    }

                    showMessage(
                        result.message ||
                        'Pickup request cancelled successfully.',
                        'success'
                    );

                    confirmButton.textContent = 'Cancelled';

                    setTimeout(function () {
                        window.location.reload();
                    }, 1000);

                } catch (error) {

                    showMessage(
                        error.message ||
                        'Unable to process cancellation.',
                        'error'
                    );

                    isCancelling = false;
                    confirmButton.disabled = false;
                    confirmButton.textContent = 'Yes, Cancel';

                    if (keepButton) {
                        keepButton.disabled = false;
                    }

                }

            }
        );

    }


    // ==========================================
    // PASSENGER LIVE GPS TRACKING
    // ==========================================

    const activeTrackingStatuses = [
        'pending',
        'confirmed'
    ];

    const csrfElement = document.querySelector(
        'meta[name="csrf-token"]'
    );

    const csrfToken = csrfElement
        ? csrfElement.content
        : '';

    const gpsTrackers = new Map();

    const GPS_HEARTBEAT_INTERVAL = 10000;


    // ==========================================
    // STOP PASSENGER GPS TRACKING
    // ==========================================

    function stopPassengerTracking(requestId) {

        const tracker = gpsTrackers.get(requestId);

        if (!tracker) return;

        // Prevent pending callbacks from sending more updates.
        tracker.active = false;

        if (tracker.watchId !== null) {
            navigator.geolocation.clearWatch(
                tracker.watchId
            );
        }

        if (tracker.heartbeatTimer !== null) {
            window.clearInterval(
                tracker.heartbeatTimer
            );
        }

        gpsTrackers.delete(requestId);

        console.log(
            'GPS tracking stopped for request:',
            requestId
        );

    }


    // ==========================================
    // SEND PASSENGER LOCATION
    // ==========================================

    async function sendPassengerLocation(
        requestId,
        latitude,
        longitude,
        tracker
    ) {

        if (
            tracker.sending ||
            !csrfToken ||
            !tracker.active
        ) {
            return;
        }

        const now = Date.now();

        if (now - tracker.lastSent < GPS_HEARTBEAT_INTERVAL) {
            return;
        }

        tracker.sending = true;

        try {

            const response = await fetch(
                '../api/passenger_live_location.php',
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',

                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },

                    body: JSON.stringify({
                        request_id: requestId,
                        latitude: latitude,
                        longitude: longitude,
                        csrf_token: csrfToken
                    })
                }
            );

            const result = await response.json();

            if (!response.ok || !result.success) {

                if (
                    [400, 401, 403, 404, 409].includes(
                        response.status
                    )
                ) {
                    stopPassengerTracking(requestId);
                }

                console.warn(
                    'Unable to update passenger location:',
                    result.message || 'Unknown error'
                );

                return;
            }

            // Do not continue processing if tracking stopped
            // while the request was still in progress.

            if (!tracker.active) return;

            tracker.lastSent = Date.now();

            console.log(
                'Passenger location updated:',
                requestId
            );

        } catch (error) {

            console.error(
                'GPS update failed:',
                error
            );

        } finally {

            tracker.sending = false;

        }

    }


    // ==========================================
    // START PASSENGER GPS TRACKING
    // ==========================================

    function startPassengerTracking(card) {

        const requestId = Number(
            card.dataset.requestId
        );

        const status = String(
            card.dataset.status || ''
        ).toLowerCase();

        if (
            !Number.isInteger(requestId) ||
            requestId < 1 ||
            !activeTrackingStatuses.includes(status)
        ) {
            return;
        }

        if (gpsTrackers.has(requestId)) return;

        if (!navigator.geolocation) {

            console.warn(
                'Geolocation is not supported by this browser.'
            );

            return;
        }

        if (!csrfToken) {

            console.warn(
                'GPS tracking stopped: CSRF token is missing.'
            );

            return;
        }

        const tracker = {
            watchId: null,
            heartbeatTimer: null,
            lastSent: 0,
            sending: false,
            active: true,
            lastLatitude: null,
            lastLongitude: null
        };

        gpsTrackers.set(requestId, tracker);

        tracker.watchId = navigator.geolocation.watchPosition(

            function (position) {

                if (!tracker.active) return;

                tracker.lastLatitude =
                    position.coords.latitude;

                tracker.lastLongitude =
                    position.coords.longitude;

                sendPassengerLocation(
                    requestId,
                    tracker.lastLatitude,
                    tracker.lastLongitude,
                    tracker
                );

            },

            function (error) {

                console.warn(
                    'Passenger GPS error:',
                    error.message
                );

                if (
                    error.code ===
                    error.PERMISSION_DENIED
                ) {
                    stopPassengerTracking(requestId);
                }

            },

            {
                enableHighAccuracy: true,
                maximumAge: 5000,
                timeout: 20000
            }

        );


        // Retry the last known location every 10 seconds.
        // This also allows the server to detect a request
        // that has already been picked up.

        tracker.heartbeatTimer = window.setInterval(
            function () {

                if (
                    !tracker.active ||
                    tracker.lastLatitude === null ||
                    tracker.lastLongitude === null
                ) {
                    return;
                }

                sendPassengerLocation(
                    requestId,
                    tracker.lastLatitude,
                    tracker.lastLongitude,
                    tracker
                );

            },
            GPS_HEARTBEAT_INTERVAL
        );

        console.log(
            'GPS tracking started for request:',
            requestId
        );

    }


    // ==========================================
    // INITIALIZE ACTIVE REQUEST TRACKING
    // ==========================================

    cards.forEach(function (card) {
        startPassengerTracking(card);
    });


    // ==========================================
    // CLEAN UP GPS TRACKING WHEN LEAVING PAGE
    // ==========================================

    window.addEventListener('pagehide', function () {

        gpsTrackers.forEach(function (tracker) {

            tracker.active = false;

            if (tracker.watchId !== null) {
                navigator.geolocation.clearWatch(
                    tracker.watchId
                );
            }

            if (tracker.heartbeatTimer !== null) {
                window.clearInterval(
                    tracker.heartbeatTimer
                );
            }

        });

        gpsTrackers.clear();

    });

});
