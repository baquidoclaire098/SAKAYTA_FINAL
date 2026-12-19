document.addEventListener('DOMContentLoaded', function () {

    const $ = id => document.getElementById(id);

    const tripSelect = $('locationTripSelect');
    const refreshButton = $('refreshPickupLocations');
    const statusFilter = $('pickupLocationStatus');

    const passengerList = $('pickupPassengerList');
    const emptyState = $('pickupLocationEmpty');

    const currentLocationButton = $('driverCurrentLocation');
    const fitMapButton = $('fitPickupLocations');

    const manageButton = $('manageTripPickupRequests');

    const mapContainer = $('driverPickupMap');

    if (!tripSelect || !mapContainer) {
        return;
    }

    function showMessage(message, type = 'error') {

        const element = $('pickupLocationMessage');

        element.textContent = message;
        element.className = type;
        element.hidden = false;

    }

    function clearMessage() {

        $('pickupLocationMessage').hidden = true;

    }

    if (typeof L === 'undefined') {

        showMessage(
            'Unable to load the map. Check your internet connection.'
        );

        refreshButton.disabled = true;
        currentLocationButton.disabled = true;
        fitMapButton.disabled = true;

        return;
    }

    // ==========================================
    // INITIALIZE LEAFLET MAP
    // ==========================================

    const defaultCenter = [6.9551, 126.2166];

    const map = L.map('driverPickupMap', {

        zoomControl: true,

        scrollWheelZoom: true

    }).setView(defaultCenter, 10);

    const tiles = L.tileLayer(

        'https://tile.openstreetmap.org/{z}/{x}/{y}.png',

        {
            maxZoom: 19,

            attribution:
                '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }

    ).addTo(map);

    tiles.on('tileerror', function () {

        showMessage(
            'Some map tiles could not be loaded. Check your internet connection.'
        );

    });

    const routeLayer = L.layerGroup().addTo(map);

    const passengerLayer = L.layerGroup().addTo(map);

    const driverLayer = L.layerGroup().addTo(map);

    const passengerMarkers = new Map();

    let tripData = null;

    let pickupRequests = [];

    let routePoints = [];

    let driverPosition = null;

    let requestController = null;

    let requestVersion = 0;

    let locationVersion = 0;

    // ==========================================
    // SAFE HTML ELEMENT CREATION
    // ==========================================

    function createElement(tag, className, text) {

        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text !== undefined) {
            element.textContent = text;
        }

        return element;

    }

    function validCoordinates(latitude, longitude) {

        if (
            latitude === null ||
            longitude === null ||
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

    function createMarkerIcon(type, label) {

        const marker = createElement(
            'div',
            'pl-map-marker ' + type,
            String(label)
        );

        return L.divIcon({

            className: 'pl-marker-wrapper',

            html: marker,

            iconSize: [36, 36],

            iconAnchor: [18, 18],

            popupAnchor: [0, -18]

        });

    }

    function statusLabel(status) {

        const labels = {

            scheduled: 'Scheduled',

            boarding: 'Boarding',

            departed: 'Departed',

            confirmed: 'Confirmed',

            picked_up: 'Picked Up'

        };

        return labels[status] || status;

    }

    function formatDeparture(date, time) {

        const value = new Date(
            date + 'T' + time + '+08:00'
        );

        if (Number.isNaN(value.getTime())) {

            return date + ' ' + time;
        }

        return value.toLocaleString('en-PH', {

            timeZone: 'Asia/Manila',

            year: 'numeric',

            month: 'short',

            day: 'numeric',

            hour: 'numeric',

            minute: '2-digit',

            hour12: true

        });

    }

    // ==========================================
    // CREATE EXTERNAL MAP LINK
    // ==========================================

    function getMapUrl(latitude, longitude) {

        const lat = Number(latitude);

        const lng = Number(longitude);

        const url = new URL(
            'https://www.openstreetmap.org/'
        );

        url.searchParams.set('mlat', lat);

        url.searchParams.set('mlon', lng);

        url.hash = 'map=17/' + lat + '/' + lng;

        return url.toString();

    }

    // ==========================================
    // ROUTE MARKERS
    // ==========================================

    function addRouteMarker(
        latitude,
        longitude,
        name,
        type,
        label
    ) {

        if (!validCoordinates(latitude, longitude)) {

            return;
        }

        const position = [

            Number(latitude),

            Number(longitude)

        ];

        const marker = L.marker(position, {

            icon: createMarkerIcon(type, label)

        }).addTo(routeLayer);

        const popup = createElement(
            'div',
            'pl-popup'
        );

        popup.appendChild(
            createElement('h4', '', name)
        );

        popup.appendChild(
            createElement(
                'p',
                '',
                type === 'origin'
                    ? 'Trip Origin'
                    : type === 'destination'
                        ? 'Trip Destination'
                        : 'Route Stop'
            )
        );

        marker.bindPopup(popup);

        routePoints.push(position);

    }

    function renderRoute(trip, stops) {

        routeLayer.clearLayers();

        routePoints = [];

        addRouteMarker(

            trip.origin_latitude,

            trip.origin_longitude,

            trip.origin_name,

            'origin',

            'O'

        );

        stops.forEach(function (stop) {

            addRouteMarker(

                stop.latitude,

                stop.longitude,

                stop.stop_name,

                'stop',

                'S'

            );

        });

        addRouteMarker(

            trip.destination_latitude,

            trip.destination_longitude,

            trip.destination_name,

            'destination',

            'D'

        );

    }

    // ==========================================
    // PASSENGER MARKER POPUP
    // ==========================================

    function createPassengerPopup(request) {

        const popup = createElement(
            'div',
            'pl-popup'
        );

        popup.appendChild(

            createElement(
                'h4',
                '',
                request.passenger_name
            )

        );

        popup.appendChild(

            createElement(
                'p',
                '',
                'Status: ' +
                statusLabel(request.request_status)
            )

        );

        popup.appendChild(

            createElement(
                'p',
                '',
                'Passengers: ' +
                request.number_of_seats
            )

        );

        popup.appendChild(

            createElement(
                'p',
                '',
                request.pickup_address
            )

        );

        if (request.passenger_notes) {

            popup.appendChild(

                createElement(
                    'p',
                    '',
                    'Notes: ' + request.passenger_notes
                )

            );

        }

        const link = createElement(
            'a',
            '',
            'Open in OpenStreetMap'
        );

        link.href = getMapUrl(

            request.pickup_latitude,

            request.pickup_longitude

        );

        link.target = '_blank';

        link.rel = 'noopener noreferrer';

        popup.appendChild(link);

        return popup;

    }

    // ==========================================
    // FOCUS PASSENGER LOCATION
    // ==========================================

    function focusPassenger(requestId) {

        const marker = passengerMarkers.get(
            Number(requestId)
        );

        if (!marker) {

            showMessage(
                'This passenger has no valid pickup coordinates.'
            );

            return;
        }

        passengerList.querySelectorAll(
            '.pl-passenger-item'
        ).forEach(function (item) {

            item.classList.toggle(

                'active',

                Number(item.dataset.requestId) ===
                    Number(requestId)

            );

        });

        map.setView(

            marker.getLatLng(),

            17

        );

        marker.openPopup();

    }

    // ==========================================
    // CREATE PASSENGER CARD
    // ==========================================

    function createPassengerCard(request, index) {

        const card = createElement(
            'article',
            'pl-passenger-item'
        );

        card.dataset.requestId = request.request_id;

        const top = createElement(
            'div',
            'pl-passenger-top'
        );

        const number = createElement(

            'div',

            'pl-passenger-number ' +
                request.request_status,

            String(index)

        );

        const name = createElement(
            'div',
            'pl-passenger-name'
        );

        name.appendChild(

            createElement(
                'h3',
                '',
                request.passenger_name
            )

        );

        name.appendChild(

            createElement(
                'p',
                '',
                request.number_of_seats + ' passenger(s)'
            )

        );

        top.append(number, name);

        card.appendChild(top);

        card.appendChild(

            createElement(

                'span',

                'pl-passenger-status ' +
                    request.request_status,

                statusLabel(request.request_status)

            )

        );

        card.appendChild(

            createElement(
                'p',
                'pl-passenger-address',
                request.pickup_address
            )

        );

        if (request.phone_number) {

            card.appendChild(

                createElement(
                    'p',
                    'pl-passenger-contact',
                    'Contact: ' + request.phone_number
                )

            );

        }

        if (request.passenger_notes) {

            card.appendChild(

                createElement(
                    'p',
                    'pl-passenger-notes',
                    'Notes: ' + request.passenger_notes
                )

            );

        }

        const actions = createElement(
            'div',
            'pl-passenger-actions'
        );

        const viewButton = createElement(
            'button',
            'pl-primary',
            'View on Map'
        );

        viewButton.type = 'button';

        const hasCoordinates = validCoordinates(

            request.pickup_latitude,

            request.pickup_longitude

        );

        viewButton.disabled = !hasCoordinates;

        viewButton.addEventListener('click', function () {

            focusPassenger(request.request_id);

        });

        actions.appendChild(viewButton);

        if (hasCoordinates) {

            const externalLink = createElement(
                'a',
                'pl-secondary',
                'Open Map'
            );

            externalLink.href = getMapUrl(

                request.pickup_latitude,

                request.pickup_longitude

            );

            externalLink.target = '_blank';

            externalLink.rel = 'noopener noreferrer';

            actions.appendChild(externalLink);

        }

        card.appendChild(actions);

        return card;

    }

    // ==========================================
    // DISPLAY PASSENGERS AND MARKERS
    // ==========================================

    function renderPassengers() {

        passengerLayer.clearLayers();

        passengerMarkers.clear();

        passengerList.replaceChildren();

        const selectedStatus = statusFilter.value;

        let visibleCount = 0;

        pickupRequests.forEach(function (request, index) {

            if (

                selectedStatus &&

                request.request_status !== selectedStatus

            ) {

                return;

            }

            visibleCount++;

            const markerNumber = index + 1;

            passengerList.appendChild(

                createPassengerCard(
                    request,
                    markerNumber
                )

            );

            if (!validCoordinates(

                request.pickup_latitude,

                request.pickup_longitude

            )) {

                return;

            }

            const position = [

                Number(request.pickup_latitude),

                Number(request.pickup_longitude)

            ];

            const marker = L.marker(position, {

                icon: createMarkerIcon(

                    request.request_status,

                    markerNumber

                )

            }).addTo(passengerLayer);

            marker.bindPopup(

                createPassengerPopup(request)

            );

            passengerMarkers.set(

                Number(request.request_id),

                marker

            );

            marker.on('click', function () {

                passengerList.querySelectorAll(
                    '.pl-passenger-item'
                ).forEach(function (item) {

                    const active =

                        Number(item.dataset.requestId) ===

                        Number(request.request_id);

                    item.classList.toggle(
                        'active',
                        active
                    );

                    if (active) {

                        item.scrollIntoView({

                            behavior: 'smooth',

                            block: 'nearest'

                        });

                    }

                });

            });

        });

        emptyState.hidden = visibleCount > 0;

        emptyState.querySelector('h3').textContent =

            pickupRequests.length === 0

                ? 'No Pickup Locations'

                : 'No Matching Passengers';

        emptyState.querySelector('p').textContent =

            pickupRequests.length === 0

                ? 'Confirmed passenger pickup requests will appear here.'

                : 'Try selecting another passenger status.';

    }

    // ==========================================
    // FIT ALL MAP LOCATIONS
    // ==========================================

    function fitLocations() {

        const points = [...routePoints];

        passengerMarkers.forEach(function (marker) {

            const position = marker.getLatLng();

            points.push([

                position.lat,

                position.lng

            ]);

        });

        if (driverPosition) {

            points.push(driverPosition);

        }

        map.invalidateSize();

        if (points.length === 0) {

            map.setView(defaultCenter, 10);

            return;

        }

        if (points.length === 1) {

            map.setView(points[0], 15);

            return;

        }

        map.fitBounds(

            L.latLngBounds(points),

            {

                padding: [35, 35],

                maxZoom: 16

            }

        );

    }

    // ==========================================
    // RESET SELECTED TRIP
    // ==========================================

    function resetTrip() {

        tripData = null;

        pickupRequests = [];

        routePoints = [];

        routeLayer.clearLayers();

        passengerLayer.clearLayers();

        passengerMarkers.clear();

        passengerList.replaceChildren();

        $('selectedTripInformation').hidden = true;

        $('totalPickupLocations').textContent = '0';

        $('waitingPassengers').textContent = '0';

        $('pickedUpPassengers').textContent = '0';

        emptyState.hidden = false;

        emptyState.querySelector('h3').textContent =

            'No Pickup Locations';

        emptyState.querySelector('p').textContent =

            'Select an assigned trip to view passenger pickup locations.';

        manageButton.href = 'pickup_requests.php';

    }

    // ==========================================
    // DISPLAY TRIP INFORMATION
    // ==========================================

    function renderTripInformation(trip, statistics) {

        $('selectedRouteName').textContent =

            trip.origin_name +

            ' → ' +

            trip.destination_name;

        $('selectedVehicleName').textContent =

            trip.vehicle_name +

            ' (' +

            trip.plate_number +

            ')';

        $('selectedDeparture').textContent =

            formatDeparture(

                trip.departure_date,

                trip.departure_time

            );

        $('selectedTripStatus').textContent =

            statusLabel(trip.trip_status);

        $('totalPickupLocations').textContent =

            statistics.total_locations;

        $('waitingPassengers').textContent =

            statistics.waiting_passengers;

        $('pickedUpPassengers').textContent =

            statistics.picked_up_passengers;

        $('selectedTripInformation').hidden = false;

        manageButton.href =

            'pickup_requests.php?trip_id=' +

            encodeURIComponent(trip.trip_id);

    }

    // ==========================================
    // RETRIEVE PICKUP LOCATIONS FROM REST API
    // ==========================================

    async function loadPickupLocations() {

        const tripId = Number(tripSelect.value);

        const version = ++requestVersion;

        if (requestController) {

            requestController.abort();

        }

        clearMessage();

        resetTrip();

        if (

            !Number.isInteger(tripId) ||

            tripId < 1

        ) {

            refreshButton.disabled = true;

            refreshButton.textContent = 'Refresh Locations';

            fitLocations();

            return;

        }

        refreshButton.disabled = true;

        refreshButton.textContent = 'Loading...';

        emptyState.querySelector('p').textContent =

            'Retrieving passenger pickup locations...';

        const controller = new AbortController();

        requestController = controller;

        const timeout = setTimeout(

            () => controller.abort(),

            15000

        );

        try {

            const response = await fetch(

                '../api/pickup_locations.php?trip_id=' +

                    encodeURIComponent(tripId),

                {

                    method: 'GET',

                    credentials: 'same-origin',

                    cache: 'no-store',

                    headers: {

                        'Accept': 'application/json'

                    },

                    signal: controller.signal

                }

            );

            const result = await response.json();

            if (version !== requestVersion) {

                return;

            }

            if (

                !response.ok ||

                result.success !== true

            ) {

                throw new Error(

                    result.message ||

                    'Unable to retrieve pickup locations.'

                );

            }

            tripData = result.data.trip;

            pickupRequests = Array.isArray(

                result.data.requests

            )

                ? result.data.requests

                : [];

            const routeStops = Array.isArray(

                result.data.route_stops

            )

                ? result.data.route_stops

                : [];

            renderTripInformation(

                tripData,

                result.data.statistics

            );

            renderRoute(

                tripData,

                routeStops

            );

            renderPassengers();

            fitLocations();

        } catch (error) {

            if (version !== requestVersion) {

                return;

            }

            resetTrip();

            fitLocations();

            showMessage(

                error.name === 'AbortError'

                    ? 'The request timed out. Please try again.'

                    : error.message

            );

        } finally {

            clearTimeout(timeout);

            if (version === requestVersion) {

                refreshButton.disabled = false;

                refreshButton.textContent =

                    'Refresh Locations';

                requestController = null;

            }

        }

    }

    // ==========================================
    // DRIVER CURRENT LOCATION
    // ==========================================

    currentLocationButton.addEventListener(

        'click',

        function () {

            clearMessage();

            if (!navigator.geolocation) {

                showMessage(

                    'Geolocation is not supported by your browser.'

                );

                return;

            }

            const version = ++locationVersion;

            currentLocationButton.disabled = true;

            currentLocationButton.textContent =

                'Locating...';

            navigator.geolocation.getCurrentPosition(

                function (position) {

                    if (version !== locationVersion) {

                        return;

                    }

                    const latitude =

                        position.coords.latitude;

                    const longitude =

                        position.coords.longitude;

                    driverPosition = [

                        latitude,

                        longitude

                    ];

                    driverLayer.clearLayers();

                    const marker = L.marker(

                        driverPosition,

                        {

                            icon: createMarkerIcon(

                                'current',

                                'ME'

                            )

                        }

                    ).addTo(driverLayer);

                    marker.bindPopup(

                        'Your current location'

                    );

                    L.circle(

                        driverPosition,

                        {

                            radius:

                                position.coords.accuracy,

                            color: '#0891b2',

                            fillColor: '#0891b2',

                            fillOpacity: 0.1,

                            weight: 1

                        }

                    ).addTo(driverLayer);

                    fitLocations();

                    marker.openPopup();

                    showMessage(

                        'Your current location has been displayed.',

                        'success'

                    );

                    currentLocationButton.disabled = false;

                    currentLocationButton.textContent =

                        'My Location';

                },

                function (error) {

                    if (version !== locationVersion) {

                        return;

                    }

                    const messages = {

                        1: 'Location permission was denied.',

                        2: 'Your current location is unavailable.',

                        3: 'Location request timed out.'

                    };

                    showMessage(

                        messages[error.code] ||

                        'Unable to retrieve your location.'

                    );

                    currentLocationButton.disabled = false;

                    currentLocationButton.textContent =

                        'My Location';

                },

                {

                    enableHighAccuracy: true,

                    timeout: 10000,

                    maximumAge: 0

                }

            );

        }

    );

    // ==========================================
    // EVENT LISTENERS
    // ==========================================

    tripSelect.addEventListener(

        'change',

        loadPickupLocations

    );

    refreshButton.addEventListener(

        'click',

        loadPickupLocations

    );

    statusFilter.addEventListener(

        'change',

        function () {

            if (!tripData) {

                return;

            }

            renderPassengers();

            fitLocations();

        }

    );

    fitMapButton.addEventListener(

        'click',

        fitLocations

    );

    // HANDLE SIDEBAR AND WINDOW RESIZING

    if (typeof ResizeObserver !== 'undefined') {

        const observer = new ResizeObserver(

            function () {

                map.invalidateSize();

            }

        );

        observer.observe(mapContainer);

    }

    window.addEventListener(

        'resize',

        function () {

            map.invalidateSize();

        }

    );

    // INITIAL LOAD

    if (tripSelect.value) {

        loadPickupLocations();

    } else {

        refreshButton.disabled = true;

    }

});
