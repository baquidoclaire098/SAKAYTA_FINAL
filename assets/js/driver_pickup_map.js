
document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    const $ = id => document.getElementById(id);

    const mapElement = $('driverPickupMap');

    if (!mapElement || typeof L === 'undefined') {
        return;
    }

    const API_URL = '../api/driver_passenger_locations.php';
    const REFRESH_INTERVAL = 5000;

    const map = L.map(mapElement).setView(
        [7.0, 126.0],
        10
    );

    L.tileLayer(
        'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
        {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }
    ).addTo(map);

    const markerLayer = L.featureGroup().addTo(map);
    const markers = new Map();

    let refreshTimer = null;
    let isRefreshing = false;

    const messageElement = $('driverPickupMapMessage');
    const countElement = $('driverPickupMapCount');

    // ==========================================
    // HELPERS
    // ==========================================

    function escapeHTML(value) {

        return String(value ?? '').replace(
            /[&<>"']/g,
            character => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            })[character]
        );
    }

    function getCards() {

        return Array.from(
            document.querySelectorAll('.dp-request-card')
        );
    }

    function getRequestId(card) {

        return Number(card?.dataset.requestId || 0);
    }

    function getCardById(requestId) {

        return getCards().find(
            card => getRequestId(card) === Number(requestId)
        ) || null;
    }

    function validCoordinates(latitude, longitude) {

        if (
            latitude === null ||
            longitude === null ||
            latitude === undefined ||
            longitude === undefined ||
            latitude === '' ||
            longitude === ''
        ) {
            return false;
        }

        const lat = Number(latitude);
        const lng = Number(longitude);

        return (
            Number.isFinite(lat) &&
            Number.isFinite(lng) &&
            lat >= -90 &&
            lat <= 90 &&
            lng >= -180 &&
            lng <= 180
        );
    }

    function getOriginalCoordinates(card) {

        if (!card) {
            return null;
        }

        const latitude = card.dataset.latitude;
        const longitude = card.dataset.longitude;

        if (!validCoordinates(latitude, longitude)) {
            return null;
        }

        return [
            Number(latitude),
            Number(longitude)
        ];
    }

    function isCardVisible(card) {

        return (
            card &&
            !card.hidden &&
            card.style.display !== 'none' &&
            getComputedStyle(card).display !== 'none'
        );
    }

    function setMessage(message) {

        if (messageElement) {
            messageElement.textContent = message;
        }
    }

    function setCount(count) {

        if (countElement) {
            countElement.textContent = String(count);
        }
    }

    function formatUpdatedAt(value) {

        if (!value) {
            return 'No GPS update yet';
        }

        const date = new Date(
            String(value).replace(' ', 'T')
        );

        if (Number.isNaN(date.getTime())) {
            return 'Update time unavailable';
        }

        return date.toLocaleString();
    }

    function isActiveStatus(status) {

        return ['pending', 'confirmed'].includes(
            String(status || '').toLowerCase()
        );
    }

    // ==========================================
    // MARKER ICONS
    // ==========================================

    const pickupIcon = L.divIcon({

        className: 'dp-map-pickup-icon',

        html: `
            <div style="
                background:#2563eb;
                width:32px;
                height:32px;
                border-radius:50% 50% 50% 0;
                transform:rotate(-45deg);
                border:3px solid white;
                box-shadow:0 2px 8px rgba(0,0,0,.35);
                display:flex;
                align-items:center;
                justify-content:center;
            ">
                <span style="
                    transform:rotate(45deg);
                    color:white;
                    font-size:15px;
                    font-weight:bold;
                ">P</span>
            </div>
        `,

        iconSize: [32, 32],
        iconAnchor: [16, 32],
        popupAnchor: [0, -32]
    });

    const liveIcon = L.divIcon({

        className: 'dp-map-live-icon',

        html: `
            <div style="
                background:#16a34a;
                width:32px;
                height:32px;
                border-radius:50%;
                border:3px solid white;
                box-shadow:0 2px 10px rgba(0,0,0,.35);
                display:flex;
                align-items:center;
                justify-content:center;
                color:white;
                font-size:17px;
            ">
                ●
            </div>
        `,

        iconSize: [32, 32],
        iconAnchor: [16, 16],
        popupAnchor: [0, -16]
    });

    // ==========================================
    // POPUPS
    // ==========================================

    function createPickupPopup(card) {

        const requestId = getRequestId(card);

        const passenger =
            card.dataset.passengerName || 'Passenger';

        const address =
            card.dataset.pickupAddress ||
            'Requested pickup location';

        const status =
            card.dataset.status || 'pending';

        return `
            <div style="min-width:190px">

                <strong>Original Pickup Location</strong>

                <p style="margin:6px 0">
                    ${escapeHTML(address)}
                </p>

                <p style="margin:4px 0">
                    Passenger: ${escapeHTML(passenger)}
                </p>

                <p style="margin:4px 0">
                    Request #${requestId}
                </p>

                <p style="margin:4px 0">
                    Status: ${escapeHTML(status)}
                </p>

                <button
                    type="button"
                    class="dp-map-view-request"
                    data-request-id="${requestId}"
                    style="
                        margin-top:8px;
                        padding:7px 12px;
                        background:#2563eb;
                        color:white;
                        border:0;
                        border-radius:5px;
                        cursor:pointer;
                    "
                >
                    View Request
                </button>

            </div>
        `;
    }

    function createLocationPickupPopup(location) {

        return `
            <div style="min-width:190px">

                <strong>Original Pickup Location</strong>

                <p style="margin:6px 0">
                    ${escapeHTML(
                        location.pickup_address ||
                        'Requested pickup location'
                    )}
                </p>

                <p style="margin:4px 0">
                    Passenger:
                    ${escapeHTML(
                        location.passenger_name || 'Passenger'
                    )}
                </p>

                <p style="margin:4px 0">
                    Request #${Number(location.request_id)}
                </p>

                <p style="margin:4px 0">
                    Status:
                    ${escapeHTML(location.request_status || 'pending')}
                </p>

            </div>
        `;
    }

    function createLivePopup(location) {

        return `
            <div style="min-width:190px">

                <strong style="color:#16a34a">
                    Passenger Live Location
                </strong>

                <p style="margin:6px 0">
                    ${escapeHTML(
                        location.passenger_name || 'Passenger'
                    )}
                </p>

                <p style="margin:4px 0">
                    Request #${Number(location.request_id)}
                </p>

                <p style="margin:4px 0">
                    Last updated:
                    ${escapeHTML(
                        formatUpdatedAt(location.location_updated_at)
                    )}
                </p>

            </div>
        `;
    }

    // ==========================================
    // CREATE MARKER ENTRY
    // ==========================================

    function createMarker(card) {

        const requestId = getRequestId(card);

        const coordinates = getOriginalCoordinates(card);

        if (!requestId || !coordinates) {
            return;
        }

        if (markers.has(requestId)) {
    const existing = markers.get(requestId);
    existing.card = card;
    existing.isActive = isActiveStatus(card.dataset.status);
    return;
}

        const pickupMarker = L.marker(
            coordinates,
            { icon: pickupIcon }
        );

        pickupMarker.bindPopup(
            createPickupPopup(card)
        );

        markers.set(requestId, {

    pickupMarker: pickupMarker,
    liveMarker: null,
    card: card,
    location: null,
    isActive: isActiveStatus(card.dataset.status)

});
    }

    function buildMarkers() {

        markerLayer.clearLayers();
        markers.clear();

        getCards().forEach(createMarker);

        updateVisibleMarkers(false);
    }

    // ==========================================
    // LIVE LOCATION MARKERS
    // ==========================================

    function updateLiveMarker(location) {

        const requestId = Number(location.request_id);

        if (!requestId) {
            return;
        }

        let entry = markers.get(requestId);

        // Create a marker even when the request
        // has no card in today's request list.

        if (!entry) {

            if (!validCoordinates(
                location.pickup_latitude,
                location.pickup_longitude
            )) {
                return;
            }

            const pickupMarker = L.marker(
                [
                    Number(location.pickup_latitude),
                    Number(location.pickup_longitude)
                ],
                { icon: pickupIcon }
            );

            entry = {

                pickupMarker: pickupMarker,
                liveMarker: null,
                card: getCardById(requestId),
                location: null

            };

            markers.set(requestId, entry);
        }

        entry.location = location;

        entry.isActive = isActiveStatus(
    location.request_status
);
        const matchingCard = getCardById(requestId);

        if (matchingCard) {
            entry.card = matchingCard;
        }

        const latitude = location.current_latitude;
        const longitude = location.current_longitude;

        if (!validCoordinates(latitude, longitude)) {

            if (entry.liveMarker) {
                markerLayer.removeLayer(entry.liveMarker);
                entry.liveMarker = null;
            }

            return;
        }

        const liveCoordinates = [
            Number(latitude),
            Number(longitude)
        ];

        const pickupCoordinates = [
            Number(location.pickup_latitude),
            Number(location.pickup_longitude)
        ];

        // Slightly offset the live marker if both locations
        // are exactly the same, so both remain visible.

        if (
            validCoordinates(
                pickupCoordinates[0],
                pickupCoordinates[1]
            ) &&
            Math.abs(
                pickupCoordinates[0] - liveCoordinates[0]
            ) < 0.00001 &&
            Math.abs(
                pickupCoordinates[1] - liveCoordinates[1]
            ) < 0.00001
        ) {

            liveCoordinates[0] += 0.00015;
            liveCoordinates[1] += 0.00015;
        }

        if (!entry.liveMarker) {

            entry.liveMarker = L.marker(
                liveCoordinates,
                { icon: liveIcon }
            );

            entry.liveMarker.bindPopup(
                createLivePopup(location)
            );

        } else {

            entry.liveMarker.setLatLng(liveCoordinates);

            entry.liveMarker.setPopupContent(
                createLivePopup(location)
            );
        }
    }

    // ==========================================
    // REMOVE INACTIVE REQUEST MARKERS
    // ==========================================

    function removeInactiveMarkers(activeIds) {

        markers.forEach((entry, requestId) => {

            if (activeIds.has(requestId)) {
                return;
            }

           entry.isActive = false;

if (entry.liveMarker) {
    markerLayer.removeLayer(entry.liveMarker);
}

if (entry.pickupMarker) {
    markerLayer.removeLayer(entry.pickupMarker);
}
            // Remove entries without a current page card.
            if (!entry.card) {

                markers.delete(requestId);

            } else {

                entry.liveMarker = null;
                entry.location = null;
            }
        });
    }

    // ==========================================
    // AUTOMATIC LIVE LOCATION REFRESH
    // ==========================================

    async function refreshLiveLocations() {

        if (isRefreshing) {
            return;
        }

        isRefreshing = true;

        try {

            const response = await fetch(API_URL, {

                method: 'GET',

                credentials: 'same-origin',

                cache: 'no-store',

                headers: {
                    'Accept': 'application/json'
                }
            });

            const result = await response.json();

            if (!response.ok || !result.success) {

                if (
                    response.status === 401 ||
                    response.status === 403
                ) {

                    stopRefreshing();

                    setMessage(
                        'Driver authentication required. Please log in again.'
                    );

                    return;
                }

                throw new Error(
                    result.message ||
                    'Unable to retrieve passenger locations.'
                );
            }

            const locations =
                result.data?.locations || [];

            const activeIds = new Set();

            locations.forEach(location => {

                const requestId = Number(location.request_id);

                if (!requestId) {
                    return;
                }

                activeIds.add(requestId);

                updateLiveMarker(location);
            });

            removeInactiveMarkers(activeIds);

            updateVisibleMarkers(false);

            setMessage(
                locations.length > 0
                    ? 'Passenger locations are updating automatically.'
                    : 'No active passenger pickup requests.'
            );

        } catch (error) {

            console.error(
                'Passenger live location error:',
                error
            );

            setMessage(
                'Unable to refresh passenger locations. Retrying...'
            );

        } finally {

            isRefreshing = false;
        }
    }

    function startRefreshing() {

        stopRefreshing();

        refreshLiveLocations();

        refreshTimer = window.setInterval(
            refreshLiveLocations,
            REFRESH_INTERVAL
        );
    }

    function stopRefreshing() {

        if (refreshTimer !== null) {

            window.clearInterval(refreshTimer);

            refreshTimer = null;
        }
    }

    // ==========================================
    // VISIBLE MARKERS AND MAP BOUNDS
    // ==========================================

    function updateVisibleMarkers(fitBounds = true) {

        markerLayer.clearLayers();

        const bounds = [];

        let visibleCount = 0;

        markers.forEach(entry => {

            const card = entry.card;
            const location = entry.location;

            // Requests with cards follow page filters.
            if (card) {

                if (
                    !document.body.contains(card) ||
                    !isCardVisible(card)
                ) {
                    return;
                }

                const status = String(
                    card.dataset.status || ''
                ).toLowerCase();

                if (!isActiveStatus(status)) {
                    return;
                }

                if (entry.isActive === false) {
    return;
}
            } else {

                // Older active requests without cards
                // remain visible on the map.

                const status = String(
                    location?.request_status || ''
                ).toLowerCase();

                if (!isActiveStatus(status)) {
                    return;
                }
            }

            visibleCount++;

            // Original requested pickup marker.
            if (entry.pickupMarker) {

                if (card) {

                    entry.pickupMarker.bindPopup(
                        createPickupPopup(card)
                    );

                } else if (location) {

                    entry.pickupMarker.bindPopup(
                        createLocationPickupPopup(location)
                    );
                }

                markerLayer.addLayer(
                    entry.pickupMarker
                );

                bounds.push(
                    entry.pickupMarker.getLatLng()
                );
            }

            // Current passenger GPS marker.
            if (entry.liveMarker) {

                markerLayer.addLayer(
                    entry.liveMarker
                );

                bounds.push(
                    entry.liveMarker.getLatLng()
                );
            }
        });

        setCount(visibleCount);

        if (fitBounds && bounds.length > 0) {

            map.fitBounds(
                bounds,
                {
                    padding: [35, 35],
                    maxZoom: 15
                }
            );
        }
    }

    // ==========================================
    // FOCUS REQUEST
    // ==========================================

    function focusRequest(requestId) {

        const entry = markers.get(
            Number(requestId)
        );

        if (!entry) {
            return;
        }

        const card = entry.card;

        if (card && !isCardVisible(card)) {
            return;
        }

        const points = [];

        if (entry.pickupMarker) {
            points.push(
                entry.pickupMarker.getLatLng()
            );
        }

        if (entry.liveMarker) {
            points.push(
                entry.liveMarker.getLatLng()
            );
        }

        if (points.length === 0) {
            return;
        }

        if (points.length === 1) {

            map.setView(
                points[0],
                16
            );

        } else {

            map.fitBounds(
                points,
                {
                    padding: [60, 60],
                    maxZoom: 16
                }
            );
        }

        if (entry.liveMarker) {

            entry.liveMarker.openPopup();

        } else if (entry.pickupMarker) {

            entry.pickupMarker.openPopup();
        }

        if (card) {

            card.scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });
        }
    }

    // ==========================================
    // VIEW REQUEST BUTTON
    // ==========================================

    document.addEventListener('click', function (event) {

        const button = event.target.closest(
            '.dp-map-view-request'
        );

        if (!button) {
            return;
        }

        const requestId =
            Number(button.dataset.requestId);

        const card = getCardById(requestId);

        if (card) {

            card.scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });

        } else {

            setMessage(
                'This is an active request outside today’s request list.'
            );
        }
    });

    // ==========================================
    // MAP FOCUS BUTTON
    // ==========================================

    document.addEventListener('click', function (event) {

        const button = event.target.closest(
            '[data-focus-request], .dp-focus-request'
        );

        if (!button) {
            return;
        }

        const requestId =
            button.dataset.focusRequest ||
            button.dataset.requestId;

        if (requestId) {
            focusRequest(requestId);
        }
    });

    // ==========================================
    // FILTER EVENTS
    // ==========================================

    document.addEventListener('click', function (event) {

        if (
            event.target.closest(
                '.dp-filter-btn, .dp-filter-tab'
            )
        ) {

            window.setTimeout(() => {
                updateVisibleMarkers(true);
            }, 100);
        }
    });

    // ==========================================
    // OBSERVE REQUEST CARD CHANGES
    // ==========================================

    const observer = new MutationObserver(() => {

        getCards().forEach(card => {

            const requestId = getRequestId(card);

            if (!markers.has(requestId)) {

                createMarker(card);

            } else {

                const entry = markers.get(requestId);

                entry.card = card;
            }
        });

        updateVisibleMarkers(false);
    });

    const requestContainer =
        document.querySelector('.dp-request-grid') ||
        document.querySelector('.dp-requests-list') ||
        document.querySelector('#pickupRequestsList');

    if (requestContainer) {

        observer.observe(
            requestContainer,
            {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: [
                    'class',
                    'style',
                    'hidden',
                    'data-status'
                ]
            }
        );
    }

    // ==========================================
    // INITIALIZE
    // ==========================================

    buildMarkers();

    startRefreshing();

    window.addEventListener(
        'pagehide',
        function () {

            stopRefreshing();

            observer.disconnect();
        }
    );

});
