
document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    const $ = id => document.getElementById(id);

    // ==========================================
    // MAIN ELEMENTS
    // ==========================================

    const form = $('tripForm');
    const modal = $('tripModal');
    const detailModal = $('tripDetailModal');

    // DELETE MODAL
    const deleteModal = $('deleteTripModal');
    const deleteTripReference = $('deleteTripReference');
    const confirmDeleteButton = $('confirmDeleteTrip');
    const cancelDeleteButton = $('cancelDeleteTrip');
    const closeDeleteButton = $('closeDeleteTripModal');

    let selectedTripForDeletion = null;

    // CANCEL MODAL
    const cancelTripModal = $('cancelTripModal');
    const cancelTripReference = $('cancelTripReference');
    const cancelTripReason = $('cancelTripReason');
    const confirmCancelTripBtn = $('confirmCancelTrip');
    const cancelTripBackBtn = $('cancelTripBack');
    const closeCancelTripModalBtn = $('closeCancelTripModal');

    let pendingCancelTrip = null;

    const csrf = document.querySelector(
        'meta[name="csrf-token"]'
    )?.content || '';

    // ==========================================
    // REQUIRED ELEMENT VALIDATION
    // ==========================================

    if (
        !form ||
        !modal ||
        !detailModal ||
        !deleteModal ||
        !deleteTripReference ||
        !confirmDeleteButton ||
        !cancelDeleteButton ||
        !closeDeleteButton ||
        !cancelTripModal ||
        !cancelTripReference ||
        !cancelTripReason ||
        !confirmCancelTripBtn ||
        !cancelTripBackBtn ||
        !closeCancelTripModalBtn
    ) {
        console.error(
            'Trip Management: Required page elements are missing.'
        );

        return;
    }

    const verifiedDrivers = JSON.parse(
        $('verifiedDriverData')?.textContent || '[]'
    );

    const terminals = JSON.parse(
        $('terminalData')?.textContent || '[]'
    );

    let trips = [];
    let busy = false;
    let loading = false;
    let firstLoad = true;

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;


    // ==========================================
    // REST API
    // ==========================================

    async function api(
        method = 'GET',
        data = null,
        query = ''
    ) {

        const controller = new AbortController();

        const timeout = setTimeout(
            () => controller.abort(),
            15000
        );

        try {

            const response = await fetch(
                '../api/trips.php' + query,
                {
                    method,

                    credentials: 'same-origin',

                    headers: {
                        Accept: 'application/json',

                        ...(data ? {
                            'Content-Type': 'application/json'
                        } : {})
                    },

                    ...(data ? {
                        body: JSON.stringify({
                            ...data,
                            csrf_token: csrf
                        })
                    } : {}),

                    signal: controller.signal
                }
            );

            let result;

            try {

                result = await response.json();

            } catch {

                throw new Error(
                    'Invalid server response. Refresh the page.'
                );
            }

            if (!response.ok || result.success !== true) {

                throw new Error(
                    result.message || 'Request failed.'
                );
            }

            return result;

        } catch (error) {

            if (error.name === 'AbortError') {

                throw new Error(
                    'Request timed out. Refresh to check whether the action was completed.'
                );
            }

            throw error;

        } finally {

            clearTimeout(timeout);
        }
    }


    // ==========================================
    // RESPONSE MESSAGES
    // ==========================================

    function showMessage(text, type = 'error') {

        const message = $('tripMessage');

        if (!message) {
            return;
        }

        message.textContent = text;
        message.className = type;
        message.hidden = false;
    }


    function formError(text) {

        $('tripFormError').textContent = text;
        $('tripFormError').hidden = false;
    }


    // ==========================================
    // FORMAT CURRENCY
    // ==========================================

    function money(value) {

        if (
            value === null ||
            value === undefined ||
            value === '' ||
            !Number.isFinite(Number(value))
        ) {
            return 'N/A';
        }

        return new Intl.NumberFormat('en-PH', {
            style: 'currency',
            currency: 'PHP'
        }).format(Number(value));
    }


    // ==========================================
    // FORMAT DATE AND TIME
    // ==========================================

    function formatDateTime(date, time = '') {

        if (!date) {
            return 'N/A';
        }

        const raw = time
            ? date + 'T' + time
            : String(date).replace(' ', 'T');

        const parsed = new Date(raw + '+08:00');

        if (Number.isNaN(parsed.getTime())) {
            return raw;
        }

        return new Intl.DateTimeFormat('en-PH', {
            timeZone: 'Asia/Manila',
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true
        }).format(parsed);
    }


    // ==========================================
    // ANIMATED STATISTICS
    // ==========================================

    function animateCounter(element, target) {

        if (!element) {
            return;
        }

        if (reducedMotion) {

            element.textContent = target;
            return;
        }

        const duration = 1700;
        const startTime = performance.now();

        element.textContent = '0';

        function update(currentTime) {

            const progress = Math.min(
                (currentTime - startTime) / duration,
                1
            );

            const eased = 1 - Math.pow(1 - progress, 3);

            element.textContent = Math.round(
                target * eased
            );

            if (progress < 1) {

                requestAnimationFrame(update);

            } else {

                element.textContent = target;
            }
        }

        requestAnimationFrame(update);
    }


    // ==========================================
    // UPDATE STATISTICS
    // ==========================================

    function updateStats() {

        const statistics = {

            totalTrips: trips.length,

            scheduledTrips: trips.filter(
                trip => trip.trip_status === 'scheduled'
            ).length,

            ongoingTrips: trips.filter(
                trip => ['boarding', 'departed']
                    .includes(trip.trip_status)
            ).length,

            completedTrips: trips.filter(
                trip => trip.trip_status === 'completed'
            ).length

        };

        Object.entries(statistics).forEach(
            ([id, value]) => {

                const element = $(id);

                if (!element) {
                    return;
                }

                if (firstLoad) {

                    animateCounter(element, value);

                } else {

                    element.textContent = value;
                }
            }
        );

        firstLoad = false;
    }


    // ==========================================
    // TABLE HELPERS
    // ==========================================

    function cell(value) {

        const td = document.createElement('td');

        td.textContent = value ?? 'N/A';

        return td;
    }


    function stackedCell(main, sub) {

        const td = document.createElement('td');

        const title = document.createElement('span');

        title.className = 'trip-cell-main';
        title.textContent = main ?? 'N/A';

        const description = document.createElement('span');

        description.className = 'trip-cell-sub';
        description.textContent = sub ?? '';

        td.append(title, description);

        return td;
    }


    function actionButton(
        label,
        icon,
        callback,
        className = ''
    ) {

        const button = document.createElement('button');

        button.type = 'button';
        button.className = 'trip-icon-btn ' + className;
        button.title = label;
        button.setAttribute('aria-label', label);

        const i = document.createElement('i');

        i.className = 'bi bi-' + icon;

        button.append(i);

        button.addEventListener('click', callback);

        return button;
    }


    // ==========================================
    // MODERN TRIP CARD
    // ==========================================

    function decorateTripCard(row, trip) {

        if (!row || row.cells.length !== 9) {
            return;
        }

        // ORIGIN AND DESTINATION

        const route = document.createElement('div');

        route.className = 'to-card-route';

        function routePoint(label, value) {

            const point = document.createElement('div');

            point.className = 'to-route-point';

            const small = document.createElement('small');
            small.textContent = label;

            const strong = document.createElement('strong');

            strong.textContent =
                value || 'Not available';

            point.append(small, strong);

            return point;
        }

        const connector = document.createElement('div');

        connector.className = 'to-route-connector';

        const busIcon = document.createElement('i');

        busIcon.className = 'bi bi-bus-front-fill';

        connector.append(busIcon);

        route.append(
            routePoint('ORIGIN', trip.origin_name),
            connector,
            routePoint('DESTINATION', trip.destination_name)
        );

        row.cells[1].append(route);


        // DEPARTURE TERMINAL

        const terminal = document.createElement('div');

        terminal.className = 'to-card-terminal';

        const terminalIcon = document.createElement('i');

        terminalIcon.className = 'bi bi-geo-alt-fill';

        const terminalName = document.createElement('span');

        terminalName.textContent =
            trip.terminal_name || 'Terminal not assigned';

        terminal.append(terminalIcon, terminalName);

        row.cells[1].append(terminal);


        // ESTIMATED ARRIVAL

        const arrival = document.createElement('span');

        arrival.className = 'to-arrival';

        arrival.textContent =
            'Estimated arrival: ' +
            formatDateTime(trip.estimated_arrival);

        row.cells[4].append(arrival);


        // SEAT AVAILABILITY

        const seatCell = row.cells[6];

        const original = document.createElement('span');

        original.className = 'to-seat-original';
        original.textContent = seatCell.textContent;

        seatCell.replaceChildren(original);

        const panel = document.createElement('div');

        panel.className = 'to-seat-panel';

        function seatNumber(value) {

            if (
                value === null ||
                value === undefined ||
                value === ''
            ) {
                return null;
            }

            const number = Number(value);

            return Number.isFinite(number) && number >= 0
                ? number
                : null;
        }

        const total = seatNumber(trip.total_seats);
        const reserved = seatNumber(trip.reserved_seats);
        const walkIn = seatNumber(trip.walk_in_passengers);
        const available = seatNumber(trip.available_seats);

        const closed = [
            'completed',
            'cancelled'
        ].includes(trip.trip_status);

        const percentage =
            total > 0 && available !== null
                ? Math.min(
                    100,
                    Math.max(0, available / total * 100)
                )
                : 0;


        // SEAT HEADING

        const heading = document.createElement('div');

        heading.className = 'to-seat-heading';

        const label = document.createElement('span');

        label.textContent = closed
            ? 'Passenger Summary'
            : 'Seat Availability';

        const count = document.createElement('strong');

        count.textContent = closed
            ? 'Closed'
            : (available ?? '—') + ' / ' + (total ?? '—');

        heading.append(label, count);

        panel.append(heading);


        // ANIMATED PROGRESS BAR

        if (
            !closed &&
            total > 0 &&
            available !== null
        ) {

            const track = document.createElement('div');

            track.className = 'to-seat-track';

            track.setAttribute('role', 'progressbar');
            track.setAttribute('aria-label', 'Available seat percentage');
            track.setAttribute('aria-valuemin', '0');
            track.setAttribute('aria-valuemax', '100');

            track.setAttribute(
                'aria-valuenow',
                String(Math.round(percentage))
            );

            const fill = document.createElement('div');

            fill.className = 'to-seat-fill';
            fill.style.width = '0%';

            track.append(fill);

            panel.append(track);

            if (reducedMotion) {

                fill.style.width = percentage + '%';

            } else {

                requestAnimationFrame(function () {

                    requestAnimationFrame(function () {

                        fill.style.width = percentage + '%';

                    });
                });
            }
        }


        // PASSENGER SUMMARY

        const summary = document.createElement('div');

        summary.className = 'to-seat-summary';

        function seatStat(title, value) {

            const item = document.createElement('div');

            const number = document.createElement('strong');

            number.textContent = value ?? '—';

            const caption = document.createElement('small');

            caption.textContent = title;

            item.append(number, caption);

            return item;
        }

        summary.append(
            seatStat('Reserved', reserved),
            seatStat('Walk-in', walkIn),
            seatStat('Available', closed ? '—' : available)
        );

        panel.append(summary);

        if (closed) {

            const note = document.createElement('p');

            note.className = 'to-seat-note';

            note.textContent =
                'This trip is no longer accepting passengers.';

            panel.append(note);
        }

        seatCell.append(panel);
    }


    // ==========================================
    // RENDER TRIP TABLE AND GRID
    // ==========================================

    function render() {

        const search = $('searchTrip').value.trim().toLowerCase();

        const date = $('filterTripDate').value;

        const status = $('filterTripStatus').value;

        const filtered = trips.filter(function (trip) {

            const matchesSearch = [

                trip.trip_id,

                '#TRP-' +
                String(trip.trip_id).padStart(5, '0'),

                trip.route_name,
                trip.origin_name,
                trip.destination_name,
                trip.vehicle_name,
                trip.plate_number,
                trip.driver_name,
                trip.type_name,
                trip.terminal_name,
                trip.terminal_address

            ].some(value =>
                String(value ?? '').toLowerCase().includes(search)
            );

            return matchesSearch &&
                (!date || trip.departure_date === date) &&
                (!status || trip.trip_status === status);
        });

        const rows = $('tripRows');

        rows.replaceChildren();

        $('tripEmpty').hidden = filtered.length > 0;

        $('tripEmptyText').textContent = trips.length
            ? 'No matching trips found.'
            : 'No trips scheduled yet.';

        $('tripCount').textContent =
            'Showing ' + filtered.length +
            ' of ' + trips.length + ' trips';

        const fragment = document.createDocumentFragment();

        for (const trip of filtered) {

            const tr = document.createElement('tr');

            tr.dataset.tripId = trip.trip_id;
            tr.dataset.status = trip.trip_status;

            const closed = [
                'completed',
                'cancelled'
            ].includes(trip.trip_status);

            tr.append(

                // TRIP ID

                cell(
                    '#TRP-' +
                    String(trip.trip_id).padStart(5, '0')
                ),

                // ROUTE

                stackedCell(
                    trip.route_name,
                    trip.distance_km != null
                        ? trip.distance_km + ' km'
                        : 'Distance unavailable'
                ),

                // VEHICLE

                stackedCell(
                    trip.vehicle_name,
                    [
                        trip.type_name,
                        trip.plate_number
                    ].filter(Boolean).join(' | ')
                ),

                // DRIVER

                cell(trip.driver_name),

                // DEPARTURE

                cell(
                    formatDateTime(
                        trip.departure_date,
                        trip.departure_time
                    )
                ),

                // FARE

                cell(money(trip.fare)),

                // AVAILABLE SEATS

                cell(
                    closed
                        ? '—'
                        : (trip.available_seats ?? '—') +
                          ' / ' +
                          (trip.total_seats ?? '—')
                )
            );


            // TRIP STATUS

            const statusCell = document.createElement('td');

            const badge = document.createElement('span');

            badge.className = 'trip-status';

            const validStatuses = [
                'scheduled',
                'boarding',
                'departed',
                'completed',
                'cancelled'
            ];

            if (validStatuses.includes(trip.trip_status)) {
                badge.classList.add(trip.trip_status);
            }

            badge.textContent = trip.trip_status || 'Unknown';

            statusCell.append(badge);

            tr.append(statusCell);


            // ACTION BUTTONS

            const actions = document.createElement('td');

            // VIEW TRIP

            actions.append(
                actionButton(
                    'View trip',
                    'eye',
                    () => viewTrip(trip.trip_id)
                )
            );


            // EDIT TRIP

            if (trip.trip_status === 'scheduled') {

                actions.append(
                    actionButton(
                        'Edit trip',
                        'pencil-square',
                        () => editTrip(trip.trip_id)
                    )
                );
            }


            // CANCEL TRIP

            if (
                ['scheduled', 'boarding'].includes(
                    trip.trip_status
                )
            ) {

                actions.append(
                    actionButton(
                        'Cancel trip',
                        'x-circle',
                        () => cancelTrip(trip),
                        'danger'
                    )
                );
            }


            // DELETE TRIP
            // Only scheduled and cancelled trips

            if (
                ['scheduled', 'cancelled'].includes(
                    String(trip.trip_status).toLowerCase()
                )
            ) {

                actions.append(
                    actionButton(
                        'Delete trip',
                        'trash',
                        () => deleteTrip(trip),
                        'danger'
                    )
                );
            }

            tr.append(actions);

            // MODERN CARD INFORMATION

            decorateTripCard(tr, trip);

            fragment.append(tr);
        }

        rows.append(fragment);
    }


    // ==========================================
    // LOAD TRIPS
    // ==========================================

    async function loadTrips() {

        if (loading) {
            return;
        }

        loading = true;

        $('refreshTrips').disabled = true;

        if (!trips.length) {

            $('tripEmpty').hidden = false;

            $('tripEmptyText').textContent = 'Loading trips...';
        }

        try {

            const result = await api();

            if (!Array.isArray(result.data?.trips)) {

                throw new Error(
                    'Invalid trip data received.'
                );
            }

            trips = result.data.trips;

            updateStats();

            render();

        } catch (error) {

            showMessage(error.message);

            if (!trips.length) {

                $('tripEmpty').hidden = false;

                $('tripEmptyText').textContent =
                    'Unable to load trips.';
            }

        } finally {

            loading = false;

            $('refreshTrips').disabled = false;
        }
    }


    // ==========================================
    // FILTER VERIFIED DRIVERS
    // ==========================================

    function updateDrivers(selectedDriver = '') {

        const vehicleId = form.elements.vehicle_id.value;

        const driverSelect = form.elements.driver_id;

        driverSelect.replaceChildren();

        const placeholder = new Option(
            'Select Driver',
            ''
        );

        driverSelect.append(placeholder);

        const eligibleDrivers = verifiedDrivers.filter(
            driver =>
                String(driver.vehicle_id) === String(vehicleId)
        );

        const addedDrivers = new Set();

        for (const driver of eligibleDrivers) {

            const driverId = String(driver.driver_id);

            if (addedDrivers.has(driverId)) {
                continue;
            }

            addedDrivers.add(driverId);

            driverSelect.append(
                new Option(
                    driver.full_name,
                    driver.driver_id
                )
            );
        }

        driverSelect.value = String(selectedDriver ?? '');

        if (!driverSelect.value) {
            driverSelect.value = '';
        }

        if (vehicleId && eligibleDrivers.length === 0) {

            placeholder.textContent =
                'No verified driver for this vehicle';
        }
    }


    // ==========================================
    // GET SELECTED ROUTE AND VEHICLE
    // ==========================================

    function getRouteVehicle() {

        const route = form.elements.route_id.selectedOptions[0];

        const vehicle = form.elements.vehicle_id.selectedOptions[0];

        return {

            originId: route?.dataset.origin || '',

            vehicleType: (
                vehicle?.dataset.type || ''
            ).trim().toLowerCase()

        };
    }


    // ==========================================
    // TERMINAL ELIGIBILITY
    // ==========================================

    function terminalMatches(
        terminal,
        originId,
        vehicleType
    ) {

        if (!terminal || !originId || !vehicleType) {
            return false;
        }

        const terminalType = String(
            terminal.terminal_type
        ).trim().toLowerCase();

        return (
            String(terminal.destination_id) === String(originId)
        ) && (
            terminalType === 'both' ||
            terminalType === vehicleType
        );
    }


    // ==========================================
    // FILTER DEPARTURE TERMINALS
    // ==========================================

    function updateTerminals(selectedTerminal = '') {

        const {
            originId,
            vehicleType
        } = getRouteVehicle();

        const terminalSelect =
            form.elements.departure_terminal_id;

        const terminalHelp = $('terminalHelp');

        terminalSelect.replaceChildren();

        const placeholder = new Option(
            'Select Departure Terminal',
            ''
        );

        terminalSelect.append(placeholder);

        if (!originId || !vehicleType) {

            placeholder.textContent =
                'Select Route and Vehicle First';

            terminalHelp.textContent =
                'Select a route and vehicle to view eligible terminals.';

            return;
        }

        const eligibleTerminals = terminals.filter(
            terminal => terminalMatches(
                terminal,
                originId,
                vehicleType
            )
        );

        for (const terminal of eligibleTerminals) {

            terminalSelect.append(
                new Option(
                    terminal.terminal_name,
                    terminal.terminal_id
                )
            );
        }

        terminalSelect.value = String(selectedTerminal ?? '');

        if (!terminalSelect.value) {
            terminalSelect.value = '';
        }

        if (eligibleTerminals.length === 0) {

            placeholder.textContent =
                'No eligible departure terminal';

            terminalHelp.textContent =
                'Register an active terminal matching the route origin and vehicle type.';

        } else {

            terminalHelp.textContent =
                'Select an eligible departure terminal.';
        }
    }


    // ==========================================
    // VEHICLE SEAT CAPACITY
    // ==========================================

    function updateCapacity(fillSeats = true) {

        const selected = form.elements.vehicle_id.selectedOptions[0];

        const capacity = Number(
            selected?.dataset.capacity || 0
        );

        const seats = form.elements.total_seats;

        if (capacity > 0) {

            seats.max = capacity;

            if (fillSeats) {
                seats.value = capacity;
            }

        } else {

            seats.removeAttribute('max');

            seats.value = '';
        }
    }


    // ==========================================
    // CALCULATE ESTIMATED ARRIVAL
    // ==========================================

    function updateArrival() {

        const selected = form.elements.route_id.selectedOptions[0];

        const duration = Number(
            selected?.dataset.duration || 0
        );

        const date = form.elements.departure_date.value;

        const time = form.elements.departure_time.value;

        $('estimatedArrival').value = '';

        if (
            !Number.isFinite(duration) ||
            duration <= 0 ||
            !date ||
            !time
        ) {
            return;
        }

        const normalizedTime = time.length === 5
            ? time + ':00'
            : time;

        const departure = new Date(
            date + 'T' + normalizedTime + '+08:00'
        );

        if (Number.isNaN(departure.getTime())) {
            return;
        }

        const arrival = new Date(
            departure.getTime() + duration * 60 * 1000
        );

        $('estimatedArrival').value =
            new Intl.DateTimeFormat('en-PH', {
                timeZone: 'Asia/Manila',
                year: 'numeric',
                month: 'short',
                day: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
                hour12: true
            }).format(arrival);
    }


    // ==========================================
    // RESET FORM
    // ==========================================

    function resetForm() {

        form.reset();

        form.elements.trip_id.value = '';

        $('tripFormError').hidden = true;
        $('tripFormError').textContent = '';

        $('estimatedArrival').value = '';

        updateDrivers();

        updateCapacity();

        updateTerminals();
    }


    // ==========================================
    // SCHEDULE NEW TRIP
    // ==========================================

    function newTrip() {

        if (busy || loading) {
            return;
        }

        resetForm();

        $('tripTitle').textContent = 'Schedule New Trip';

        modal.showModal();
    }


    // ==========================================
    // EDIT TRIP
    // ==========================================

    async function editTrip(id) {

        if (busy || loading) {
            return;
        }

        busy = true;

        try {

            const result = await api(
                'GET',
                null,
                '?id=' + encodeURIComponent(id)
            );

            const trip = result.data.trip;

            if (trip.trip_status !== 'scheduled') {

                throw new Error(
                    'Only scheduled trips can be edited.'
                );
            }

            if (Number(result.data.request_count) > 0) {

                throw new Error(
                    'This trip already has pickup requests and cannot be edited.'
                );
            }

            if (Number(trip.walk_in_passengers ?? 0) > 0) {

                throw new Error(
                    'This trip already has walk-in passengers and cannot be edited.'
                );
            }

            resetForm();

            $('tripTitle').textContent = 'Edit Trip';

            form.elements.trip_id.value = trip.trip_id;

            form.elements.route_id.value = trip.route_id;

            form.elements.vehicle_id.value = trip.vehicle_id;

            updateDrivers(trip.driver_id);

            updateCapacity(false);

            updateTerminals(trip.departure_terminal_id);

            form.elements.departure_date.value =
                trip.departure_date;

            form.elements.departure_time.value =
                String(trip.departure_time).slice(0, 5);

            form.elements.fare.value = trip.fare;

            form.elements.total_seats.value = trip.total_seats;

            updateArrival();

            modal.showModal();

        } catch (error) {

            showMessage(error.message);

        } finally {

            busy = false;
        }
    }


    // ==========================================
    // VIEW TRIP DETAILS
    // ==========================================

    async function viewTrip(id) {

        if (busy || loading) {
            return;
        }

        busy = true;

        try {

            const result = await api(
                'GET',
                null,
                '?id=' + encodeURIComponent(id)
            );

            const trip = result.data.trip;

            const closed = [
                'completed',
                'cancelled'
            ].includes(trip.trip_status);

            const fields = [

                [
                    'Trip ID',
                    '#TRP-' + String(trip.trip_id).padStart(5, '0')
                ],

                ['Route', trip.route_name],

                ['Origin', trip.origin_name],

                [
                    'Departure Terminal',
                    trip.terminal_name || 'Not assigned'
                ],

                [
                    'Terminal Address',
                    trip.terminal_address || 'Not available'
                ],

                ['Destination', trip.destination_name],

                ['Vehicle', trip.vehicle_name],

                ['Vehicle Type', trip.type_name],

                ['Plate Number', trip.plate_number],

                ['Assigned Driver', trip.driver_name],

                [
                    'Departure Schedule',
                    formatDateTime(
                        trip.departure_date,
                        trip.departure_time
                    )
                ],

                [
                    'Estimated Arrival',
                    formatDateTime(trip.estimated_arrival)
                ],

                [
                    'Distance',
                    trip.distance_km != null
                        ? trip.distance_km + ' km'
                        : 'N/A'
                ],

                ['Passenger Fare', money(trip.fare)],

                ['Total Seats', trip.total_seats],

                ['Reserved Seats', trip.reserved_seats],

                [
                    'Walk-in Passengers',
                    trip.walk_in_passengers ?? 'N/A'
                ],

                [
                    'Available Seats',
                    closed
                        ? 'Not accepting passengers'
                        : trip.available_seats
                ],

                ['Pickup Requests', result.data.request_count],

                ['Status', trip.trip_status]

            ];

            const grid = document.createElement('div');

            grid.className = 'trip-detail-grid';

            for (const [label, value] of fields) {

                const item = document.createElement('div');

                item.className = 'trip-detail-item';

                const span = document.createElement('span');

                span.textContent = label;

                const strong = document.createElement('strong');

                strong.textContent = value ?? 'N/A';

                item.append(span, strong);

                grid.append(item);
            }

            $('tripDetails').replaceChildren(grid);

            detailModal.showModal();

        } catch (error) {

            showMessage(error.message);

        } finally {

            busy = false;
        }
    }


    // ==========================================
    // CANCEL TRIP CONFIRMATION MODAL
    // ==========================================

    function openCancelConfirmation(trip) {

        pendingCancelTrip = trip;

        cancelTripReference.textContent =
            '#TRP-' + String(trip.trip_id).padStart(5, '0');

        cancelTripReason.value = '';

        confirmCancelTripBtn.disabled = false;

        confirmCancelTripBtn.innerHTML =
            '<i class="bi bi-x-circle"></i> Cancel Trip';

        cancelTripModal.showModal();

        cancelTripReason.focus();
    }


    // ==========================================
    // CLOSE CANCEL MODAL
    // ==========================================

    function closeCancelConfirmation() {

        if (busy) {
            return;
        }

        pendingCancelTrip = null;

        cancelTripModal.close();
    }


    // ==========================================
    // CONFIRM CANCEL TRIP
    // ==========================================

    confirmCancelTripBtn.addEventListener(
        'click',
        async function () {

            if (busy || !pendingCancelTrip) {
                return;
            }

            const trip = pendingCancelTrip;

            const reason = cancelTripReason.value.trim();

            if (!reason) {

                cancelTripReason.focus();

                showMessage(
                    'Please enter a reason for cancelling this trip.'
                );

                return;
            }

            if (new TextEncoder().encode(reason).length > 500) {

                cancelTripReason.focus();

                showMessage(
                    'The cancellation reason must not exceed 500 bytes.'
                );

                return;
            }

            busy = true;

            confirmCancelTripBtn.disabled = true;
            cancelTripBackBtn.disabled = true;
            closeCancelTripModalBtn.disabled = true;

            confirmCancelTripBtn.textContent = 'Cancelling...';

            try {

                const result = await api(
                    'PATCH',
                    {
                        trip_id: trip.trip_id,
                        action: 'cancel',
                        reason: reason
                    }
                );

                pendingCancelTrip = null;

                cancelTripModal.close();

                showMessage(
                    result.message,
                    'success'
                );

            } catch (error) {

                showMessage(error.message);

            } finally {

                busy = false;

                confirmCancelTripBtn.disabled = false;
                cancelTripBackBtn.disabled = false;
                closeCancelTripModalBtn.disabled = false;

                confirmCancelTripBtn.innerHTML =
                    '<i class="bi bi-x-circle"></i> Cancel Trip';
            }

            if (!pendingCancelTrip) {
                await loadTrips();
            }
        }
    );


    // ==========================================
    // CANCEL MODAL BUTTONS
    // ==========================================

    cancelTripBackBtn.addEventListener(
        'click',
        closeCancelConfirmation
    );

    closeCancelTripModalBtn.addEventListener(
        'click',
        closeCancelConfirmation
    );

    cancelTripModal.addEventListener(
        'cancel',
        function (event) {

            if (busy) {
                event.preventDefault();
            }
        }
    );


    // ==========================================
    // CANCEL TRIP
    // ==========================================

    function cancelTrip(trip) {

        if (busy || loading) {
            return;
        }

        if (
            !['scheduled', 'boarding'].includes(
                trip.trip_status
            )
        ) {

            showMessage(
                'This trip cannot be cancelled.'
            );

            return;
        }

        if (Number(trip.walk_in_passengers ?? 0) > 0) {

            showMessage(
                'This trip has walk-in passengers. Resolve the passenger count before cancelling.'
            );

            return;
        }

        openCancelConfirmation(trip);
    }


    // ==========================================
    // OPEN DELETE CONFIRMATION MODAL
    // ==========================================

    function deleteTrip(trip) {

        if (busy || loading) {
            return;
        }

        const status = String(
            trip.trip_status
        ).toLowerCase();

        if (!['scheduled', 'cancelled'].includes(status)) {

            showMessage(
                'Only scheduled or cancelled trips can be deleted.'
            );

            return;
        }

        if (Number(trip.walk_in_passengers ?? 0) > 0) {

            showMessage(
                'This trip has walk-in passengers and cannot be deleted.'
            );

            return;
        }

        selectedTripForDeletion = trip;

        deleteTripReference.textContent =
            '#TRP-' + String(trip.trip_id).padStart(5, '0');

        deleteModal.showModal();
    }


    // ==========================================
    // CLOSE DELETE MODAL
    // ==========================================

    function closeDeleteModal() {

        if (busy) {
            return;
        }

        if (deleteModal.open) {
            deleteModal.close();
        }

        selectedTripForDeletion = null;
    }


    // ==========================================
    // CONFIRM DELETE TRIP
    // ==========================================

    async function performDeleteTrip() {

        if (busy || loading || !selectedTripForDeletion) {
            return;
        }

        const trip = selectedTripForDeletion;

        busy = true;

        confirmDeleteButton.disabled = true;
        cancelDeleteButton.disabled = true;
        closeDeleteButton.disabled = true;

        confirmDeleteButton.innerHTML =
            '<i class="bi bi-hourglass-split"></i> Deleting...';

        let deleted = false;

        try {

            const result = await api(
                'DELETE',
                {
                    trip_id: trip.trip_id
                }
            );

            deleted = true;

            selectedTripForDeletion = null;

            deleteModal.close();

            showMessage(
                result.message || 'Trip deleted successfully.',
                'success'
            );

        } catch (error) {

            selectedTripForDeletion = null;

            if (deleteModal.open) {
                deleteModal.close();
            }

            showMessage(
                error.message || 'Unable to delete this trip.'
            );

        } finally {

            busy = false;

            confirmDeleteButton.disabled = false;
            cancelDeleteButton.disabled = false;
            closeDeleteButton.disabled = false;

            confirmDeleteButton.innerHTML =
                '<i class="bi bi-trash3"></i> Delete Trip';
        }

        if (deleted) {
            await loadTrips();
        }
    }


    // ==========================================
    // DELETE MODAL EVENTS
    // ==========================================

    confirmDeleteButton.addEventListener(
        'click',
        performDeleteTrip
    );

    cancelDeleteButton.addEventListener(
        'click',
        closeDeleteModal
    );

    closeDeleteButton.addEventListener(
        'click',
        closeDeleteModal
    );

    deleteModal.addEventListener(
        'click',
        function (event) {

            if (event.target === deleteModal) {
                closeDeleteModal();
            }
        }
    );

    deleteModal.addEventListener(
        'cancel',
        function (event) {

            if (busy) {
                event.preventDefault();
            } else {
                selectedTripForDeletion = null;
            }
        }
    );


    // ==========================================
    // SAVE TRIP
    // ==========================================

    form.addEventListener('submit', async function (event) {

        event.preventDefault();

        if (busy || loading) {
            return;
        }

        $('tripFormError').hidden = true;

        const data = Object.fromEntries(
            new FormData(form)
        );


        // VALIDATE DEPARTURE TERMINAL

        if (!data.departure_terminal_id) {

            formError(
                'Please select a departure terminal.'
            );

            return;
        }

        const {
            originId,
            vehicleType
        } = getRouteVehicle();

        const selectedTerminal = terminals.find(
            terminal =>
                String(terminal.terminal_id) ===
                String(data.departure_terminal_id)
        );

        if (!terminalMatches(
            selectedTerminal,
            originId,
            vehicleType
        )) {

            formError(
                'The selected terminal does not match the route origin or vehicle type.'
            );

            return;
        }


        // VALIDATE VERIFIED DRIVER

        const validDriver = verifiedDrivers.some(
            driver =>
                String(driver.driver_id) ===
                String(data.driver_id) &&
                String(driver.vehicle_id) ===
                String(data.vehicle_id)
        );

        if (!validDriver) {

            formError(
                'Please select a verified driver authorized for this vehicle.'
            );

            return;
        }


        // VALIDATE SEAT CAPACITY

        const selectedVehicle =
            form.elements.vehicle_id.selectedOptions[0];

        const capacity = Number(
            selectedVehicle?.dataset.capacity || 0
        );

        const seats = Number(data.total_seats);

        if (
            !Number.isInteger(seats) ||
            seats < 1 ||
            capacity < 1 ||
            seats > capacity
        ) {

            formError(
                'Passenger seats must be within the selected vehicle capacity.'
            );

            return;
        }


        // VALIDATE FARE

        const fare = Number(data.fare);

        if (
            data.fare === '' ||
            !Number.isFinite(fare) ||
            fare < 0 ||
            fare > 99999.99
        ) {

            formError(
                'Please enter a valid passenger fare.'
            );

            return;
        }


        // VALIDATE DEPARTURE SCHEDULE

        const departureTime = String(
            data.departure_time || ''
        );

        const normalizedTime = departureTime.length === 5
            ? departureTime + ':00'
            : departureTime;

        const departure = new Date(
            data.departure_date +
            'T' +
            normalizedTime +
            '+08:00'
        );

        if (
            Number.isNaN(departure.getTime()) ||
            departure.getTime() <= Date.now()
        ) {

            formError(
                'Please select a future departure date and time.'
            );

            return;
        }


        // SUBMIT TO REST API

        data.action = 'save';

        busy = true;

        $('saveTrip').disabled = true;
        $('cancelTripForm').disabled = true;

        $('saveTrip').textContent = 'Saving...';

        let saved = false;

        try {

            const method = data.trip_id
                ? 'PATCH'
                : 'POST';

            const result = await api(
                method,
                data
            );

            saved = true;

            modal.close();

            showMessage(
                result.message,
                'success'
            );

        } catch (error) {

            formError(error.message);

        } finally {

            busy = false;

            $('saveTrip').disabled = false;
            $('cancelTripForm').disabled = false;

            $('saveTrip').textContent = 'Save Trip';
        }

        if (saved) {
            await loadTrips();
        }
    });


    // ==========================================
    // MODERN WORKSPACE CONTROLS
    // ==========================================

    function initializeTripWorkspace() {

        const page = document.querySelector('.trip-page');

        const filters = document.querySelector('.trip-filters');

        const statusFilter = $('filterTripStatus');

        if (!page || !filters || !statusFilter) {
            return;
        }

        if (page.dataset.workspaceReady) {
            return;
        }

        page.dataset.workspaceReady = 'true';


        // GRID AND LIST VIEW

        const toggle = document.createElement('div');

        toggle.className = 'to-view-toggle';

        toggle.setAttribute(
            'aria-label',
            'Trip display mode'
        );

        toggle.innerHTML = `
            <button type="button"
                    data-view="grid"
                    title="Grid View"
                    aria-label="Grid View">
                <i class="bi bi-grid"></i>
            </button>

            <button type="button"
                    data-view="list"
                    title="List View"
                    aria-label="List View">
                <i class="bi bi-list-ul"></i>
            </button>
        `;

        filters.append(toggle);


        // CHANGE DISPLAY MODE

        function setView(view) {

            view = view === 'list' ? 'list' : 'grid';

            page.classList.toggle(
                'to-grid-view',
                view === 'grid'
            );

            toggle.querySelectorAll('button').forEach(button => {

                const active = button.dataset.view === view;

                button.classList.toggle('active', active);

                button.setAttribute(
                    'aria-pressed',
                    String(active)
                );
            });

            try {

                localStorage.setItem(
                    'sakayta-trip-view',
                    view
                );

            } catch (error) {
                // View remains functional without localStorage.
            }
        }

        toggle.addEventListener('click', function (event) {

            const button = event.target.closest(
                'button[data-view]'
            );

            if (button) {
                setView(button.dataset.view);
            }
        });

        let savedView = 'grid';

        try {

            savedView = localStorage.getItem(
                'sakayta-trip-view'
            ) || 'grid';

        } catch (error) {
            // Use default grid view.
        }

        setView(savedView);


        // STATUS FILTER TABS

        const tabs = document.createElement('div');

        tabs.className = 'to-status-tabs';

        const statuses = [

            ['', 'All Trips', 'grid'],

            ['scheduled', 'Scheduled', 'calendar-check'],

            ['boarding', 'Boarding', 'people'],

            ['departed', 'Departed', 'bus-front'],

            ['completed', 'Completed', 'check-circle'],

            ['cancelled', 'Cancelled', 'x-circle']

        ];

        statuses.forEach(([value, label, icon]) => {

            const button = document.createElement('button');

            button.type = 'button';
            button.dataset.status = value;

            const symbol = document.createElement('i');

            symbol.className = 'bi bi-' + icon;

            button.append(
                symbol,
                document.createTextNode(label)
            );

            tabs.append(button);
        });

        filters.insertAdjacentElement(
            'afterend',
            tabs
        );


        // SYNCHRONIZE FILTER TABS

        function syncTabs() {

            tabs.querySelectorAll('button').forEach(button => {

                const active =
                    button.dataset.status === statusFilter.value;

                button.classList.toggle('active', active);

                button.setAttribute(
                    'aria-pressed',
                    String(active)
                );
            });
        }

        tabs.addEventListener('click', function (event) {

            const button = event.target.closest(
                'button[data-status]'
            );

            if (!button) {
                return;
            }

            statusFilter.value = button.dataset.status;

            statusFilter.dispatchEvent(
                new Event('change', { bubbles: true })
            );

            syncTabs();
        });

        statusFilter.addEventListener(
            'change',
            syncTabs
        );

        syncTabs();
    }


    // ==========================================
    // VEHICLE CHANGE EVENT
    // ==========================================

    form.elements.vehicle_id.addEventListener(
        'change',
        function () {

            updateDrivers();

            updateCapacity();

            updateTerminals(
                form.elements.departure_terminal_id.value
            );
        }
    );


    // ==========================================
    // ROUTE CHANGE EVENT
    // ==========================================

    form.elements.route_id.addEventListener(
        'change',
        function () {

            updateArrival();

            updateTerminals(
                form.elements.departure_terminal_id.value
            );
        }
    );


    // ==========================================
    // DATE AND TIME EVENTS
    // ==========================================

    form.elements.departure_date.addEventListener(
        'change',
        updateArrival
    );

    form.elements.departure_time.addEventListener(
        'change',
        updateArrival
    );


    // ==========================================
    // SCHEDULE TRIP BUTTON
    // ==========================================

    $('addTrip').addEventListener(
        'click',
        newTrip
    );


    // ==========================================
    // CLOSE TRIP FORM
    // ==========================================

    $('cancelTripForm').addEventListener(
        'click',
        function () {

            if (!busy) {
                modal.close();
            }
        }
    );


    // ==========================================
    // CLOSE DETAILS MODAL
    // ==========================================

    $('closeTripDetails').addEventListener(
        'click',
        () => detailModal.close()
    );


    // ==========================================
    // PREVENT CLOSING WHILE SAVING
    // ==========================================

    modal.addEventListener(
        'cancel',
        function (event) {

            if (busy) {
                event.preventDefault();
            }
        }
    );


    // ==========================================
    // SEARCH AND FILTER EVENTS
    // ==========================================

    $('searchTrip').addEventListener(
        'input',
        render
    );

    $('filterTripDate').addEventListener(
        'change',
        render
    );

    $('filterTripStatus').addEventListener(
        'change',
        render
    );


    // ==========================================
    // REFRESH TRIPS
    // ==========================================

    $('refreshTrips').addEventListener(
        'click',
        function () {

            if (!busy && !loading) {
                loadTrips();
            }
        }
    );


    // ==========================================
    // INITIALIZE MODERN WORKSPACE
    // ==========================================

    initializeTripWorkspace();


    // ==========================================
    // INITIAL LOAD
    // ==========================================

    loadTrips();

});
