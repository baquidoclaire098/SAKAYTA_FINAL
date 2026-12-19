import {
    validateCoordinates,
    readCoordinate,
} from './modules/business-rules.js';

import {
    controlPickupUpdate,
    initPickupController
} from './mvc/controller.js';

document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('pickupForm');

    if (!form) return;

    // ==========================================
    // FORM ELEMENTS
    // ==========================================

    const mapElement = document.getElementById('pickupMap');

    const latitudeInput = document.getElementById('pickupLatitude');
    const longitudeInput = document.getElementById('pickupLongitude');

    const latitudeDisplay = document.getElementById('latitudeDisplay');
    const longitudeDisplay = document.getElementById('longitudeDisplay');

    const addressInput = document.getElementById('pickupAddress');
    const mapMessage = document.getElementById('mapMessage');

    const currentLocationBtn = document.getElementById('currentLocationBtn');
    const resetMapBtn = document.getElementById('resetMapBtn');

    const formMessage = document.getElementById('formMessage');
    const submitBtn = document.getElementById('submitPickupBtn');

    // ==========================================
    // ROUTE STOP ELEMENTS
    // ==========================================

    const boardingStop = document.getElementById('boardingStop');
    const dropoffStop = document.getElementById('dropoffStop');

    const summaryBoarding = document.getElementById('summaryBoarding');
    const summaryDropoff = document.getElementById('summaryDropoff');

    const summaryDistance = document.getElementById('summaryDistance');

    const segmentFareDisplay = document.getElementById('segmentFare');
    const tripFareDisplay = document.getElementById('tripFareDisplay');
    const totalFare = document.getElementById('totalFare');

    const summarySeats = document.getElementById('summarySeats');
    const stopSelectionMessage = document.getElementById('stopSelectionMessage');

    const seatsInput = document.getElementById('numberOfSeats');

    const decreaseBtn = document.getElementById('decreaseSeats');
    const increaseBtn = document.getElementById('increaseSeats');

    const pickupAgreement = document.getElementById('pickupAgreement');

    // ==========================================
    // INLINE VALIDATION ELEMENTS
    // ==========================================

    const boardingStopError = document.getElementById('boardingStopError');
    const dropoffStopError = document.getElementById('dropoffStopError');
    const pickupAddressError = document.getElementById('pickupAddressError');
    const numberOfSeatsError = document.getElementById('numberOfSeatsError');
    const pickupAgreementError = document.getElementById('pickupAgreementError');

    // ==========================================
    // REQUIRED ELEMENT CHECK
    // ==========================================

    const requiredElements = [
        mapElement,
        latitudeInput,
        longitudeInput,
        latitudeDisplay,
        longitudeDisplay,
        addressInput,
        mapMessage,
        currentLocationBtn,
        resetMapBtn,
        formMessage,
        submitBtn,
        boardingStop,
        dropoffStop,
        summaryBoarding,
        summaryDropoff,
        summaryDistance,
        segmentFareDisplay,
        tripFareDisplay,
        totalFare,
        summarySeats,
        stopSelectionMessage,
        seatsInput,
        decreaseBtn,
        increaseBtn,
        pickupAgreement,
        boardingStopError,
        dropoffStopError,
        pickupAddressError,
        numberOfSeatsError,
        pickupAgreementError
    ];

    if (requiredElements.some(element => !element)) {
        console.error('Pickup form is missing required elements.');
        return;
    }

    // ==========================================
    // MAP VARIABLES
    // ==========================================

    let map = null;
    let pickupMarker = null;
    let initialBounds = null;

    let originMarker = null;
    let destinationMarker = null;

    let locationVersion = 0;

    let addressTimer = null;
    let addressController = null;

    let isGettingLocation = false;
    let isSubmitting = false;

    // ==========================================
    // FARE VARIABLES
    // ==========================================

    const fullRouteFare = Number(form.dataset.fare);
    const totalRouteDistance = Number(form.dataset.routeDistance);
    const maxSeats = Number(form.dataset.maxSeats);

    let currentSegmentFare = 0;

    // ==========================================
    // MESSAGE HELPERS
    // ==========================================

    function showMapMessage(message, type = '') {
        mapMessage.textContent = message;
        mapMessage.className = 'map-message ' + type;
    }

    function showFormMessage(message, type) {
        formMessage.hidden = false;
        formMessage.className = type;
        formMessage.textContent = message;
    }

    function showStopMessage(message, type = '') {
        stopSelectionMessage.textContent = message;
        stopSelectionMessage.className = 'map-message ' + type;
    }

    // ==========================================
    // INLINE VALIDATION HELPERS
    // ==========================================

    function showFieldError(input, errorElement, message) {

        input.classList.add('is-invalid');
        input.setAttribute('aria-invalid', 'true');

        errorElement.textContent = message;
    }

    function clearFieldError(input, errorElement) {

        input.classList.remove('is-invalid');
        input.removeAttribute('aria-invalid');

        errorElement.textContent = '';
    }

    function clearAllFieldErrors() {

        clearFieldError(boardingStop, boardingStopError);
        clearFieldError(dropoffStop, dropoffStopError);
        clearFieldError(addressInput, pickupAddressError);
        clearFieldError(seatsInput, numberOfSeatsError);

        pickupAgreement.classList.remove('is-invalid');
        pickupAgreement.removeAttribute('aria-invalid');

        pickupAgreementError.textContent = '';
    }

    // ==========================================
    // COORDINATE VALIDATION
    // ==========================================

   function validCoordinates(lat, lng) {

    try {
        validateCoordinates(lat, lng);
        return true;

    } catch (error) {
        return false;
    }
}

    // ==========================================
    // SELECTED STOP
    // ==========================================

    function getSelectedStop(selectElement) {

        if (
            !selectElement ||
            selectElement.selectedIndex < 0
        ) {
            return null;
        }

        const option =
            selectElement.options[selectElement.selectedIndex];

        if (!option || option.disabled || !option.value) {
            return null;
        }

        return {
            id: Number(option.value),
            name: option.textContent.trim(),
            order: Number(option.dataset.order),
            distance: Number(option.dataset.distance)
        };
    }

    // ==========================================
    // VALIDATE ROUTE STOPS
    // ==========================================

    function validateStops() {

        const boarding = getSelectedStop(boardingStop);
        const dropoff = getSelectedStop(dropoffStop);

        let valid = true;

        if (!boarding) {

            showFieldError(
                boardingStop,
                boardingStopError,
                'Please select your boarding stop.'
            );

            valid = false;

        } else {

            clearFieldError(boardingStop, boardingStopError);
        }

        if (!dropoff) {

            showFieldError(
                dropoffStop,
                dropoffStopError,
                'Please select your drop-off stop.'
            );

            valid = false;

        } else if (
            boarding &&
            (
                dropoff.order <= boarding.order ||
                dropoff.id === boarding.id
            )
        ) {

            showFieldError(
                dropoffStop,
                dropoffStopError,
                'Drop-off stop must be after your boarding stop.'
            );

            valid = false;

        } else {

            clearFieldError(dropoffStop, dropoffStopError);
        }

        return valid;
    }

    // ==========================================
    // VALIDATE PICKUP ADDRESS
    // ==========================================

    function validatePickupAddress() {

        const address = addressInput.value.trim();

        if (address === '') {

            showFieldError(
                addressInput,
                pickupAddressError,
                'Please enter your pickup address.'
            );

            return false;
        }

        if (address.length > 255) {

            showFieldError(
                addressInput,
                pickupAddressError,
                'Pickup address must not exceed 255 characters.'
            );

            return false;
        }

        clearFieldError(addressInput, pickupAddressError);

        return true;
    }

    // ==========================================
    // VALIDATE NUMBER OF SEATS
    // ==========================================

    function validateSeats() {

        const seats = Number(seatsInput.value);

        if (
            seatsInput.value.trim() === '' ||
            !Number.isInteger(seats) ||
            seats < 1 ||
            seats > maxSeats
        ) {

            showFieldError(
                seatsInput,
                numberOfSeatsError,
                'Enter a valid number of seats between 1 and ' + maxSeats + '.'
            );

            return false;
        }

        clearFieldError(seatsInput, numberOfSeatsError);

        return true;
    }

    // ==========================================
    // VALIDATE AGREEMENT
    // ==========================================

    function validateAgreement() {

        if (!pickupAgreement.checked) {

            pickupAgreement.classList.add('is-invalid');
            pickupAgreement.setAttribute('aria-invalid', 'true');

            pickupAgreementError.textContent =
                'Please confirm that you understand the pickup conditions.';

            return false;
        }

        pickupAgreement.classList.remove('is-invalid');
        pickupAgreement.removeAttribute('aria-invalid');

        pickupAgreementError.textContent = '';

        return true;
    }

    // ==========================================
    // VALIDATE PICKUP COORDINATES
    // ==========================================

    function validatePickupCoordinates() {

        const lat = readCoordinate(latitudeInput.value);
        const lng = readCoordinate(longitudeInput.value);

        if (!validCoordinates(lat, lng)) {

            showMapMessage(
                'Please select your pickup location on the map or use your current location.',
                'error'
            );

            return false;
        }

        return true;
    }

    // ==========================================
    // VALIDATE COMPLETE FORM
    // ==========================================

    function validateForm() {

        clearAllFieldErrors();

        const stopsValid = validateStops();
        const addressValid = validatePickupAddress();
        const seatsValid = validateSeats();
        const agreementValid = validateAgreement();
        const coordinatesValid = validatePickupCoordinates();

        return (
            stopsValid &&
            addressValid &&
            seatsValid &&
            agreementValid &&
            coordinatesValid
        );
    }

    // ==========================================
    // UPDATE DROPOFF OPTIONS
    // ==========================================

    function updateDropoffOptions() {

        const boarding = getSelectedStop(boardingStop);

        if (!boarding) return;

        let firstAvailable = null;

        Array.from(dropoffStop.options).forEach(function (option) {

            if (!option.value) return;

            const order = Number(option.dataset.order);

            const allowed =
                Number.isFinite(order) &&
                order > boarding.order;

            option.disabled = !allowed;

            if (allowed && firstAvailable === null) {
                firstAvailable = option;
            }
        });

        const selectedDropoff =
            dropoffStop.options[dropoffStop.selectedIndex];

        if (!selectedDropoff || selectedDropoff.disabled) {

            if (firstAvailable) {
                firstAvailable.selected = true;
            }
        }
    }

    // ==========================================
    // UPDATE FARE SUMMARY
    // ==========================================

    function updateFare() {

        const boarding = getSelectedStop(boardingStop);
        const dropoff = getSelectedStop(dropoffStop);

        let seats = parseInt(seatsInput.value, 10);

        if (!Number.isFinite(seats) || seats < 1) {
            seats = 1;
        }

        if (
            Number.isFinite(maxSeats) &&
            maxSeats > 0 &&
            seats > maxSeats
        ) {
            seats = maxSeats;
        }

        // Do not overwrite the user's input while typing.
        // This allows the validation to detect invalid seat values.

        summarySeats.textContent = seats;

        decreaseBtn.disabled = seats <= 1;
        increaseBtn.disabled = seats >= maxSeats;

        currentSegmentFare = 0;

if (!boarding || !dropoff) {

    submitBtn.disabled = true;
    return;
}

        if (
            dropoff.order <= boarding.order ||
            dropoff.id === boarding.id
        ) {

            showStopMessage(
                'Drop-off stop must be after your boarding stop.',
                'error'
            );

            submitBtn.disabled = true;
            return;
        }

        const segmentDistance =
            dropoff.distance - boarding.distance;

        if (
            !Number.isFinite(segmentDistance) ||
            segmentDistance <= 0 ||
            !Number.isFinite(totalRouteDistance) ||
            totalRouteDistance <= 0 ||
            !Number.isFinite(fullRouteFare) ||
            fullRouteFare <= 0 ||
            !Number.isFinite(maxSeats) ||
            maxSeats < 1
        ) {

            showStopMessage(
                'Unable to calculate the selected route segment.',
                'error'
            );

            submitBtn.disabled = true;
            return;
        }

      const data = controlPickupUpdate({

    fullRouteFare,
    totalRouteDistance,
    boarding,
    dropoff,
    seats

});

if (!data) {

    submitBtn.disabled = true;
    return;

}

currentSegmentFare = data.segmentFare;

showStopMessage(
    'Valid route segment selected.',
    'success'
);

      submitBtn.disabled = isSubmitting;

    } // Closing brace sa updateFare()

    // ==========================================
    // CANCEL ADDRESS LOOKUP
    // ==========================================

    function cancelAddressLookup() {

        if (addressTimer !== null) {
            clearTimeout(addressTimer);
            addressTimer = null;
        }

        if (addressController !== null) {
            addressController.abort();
            addressController = null;
        }
    }

    // ==========================================
    // REVERSE GEOCODING
    // ==========================================

    function lookupPickupAddress(lat, lng) {

        cancelAddressLookup();

        const currentVersion = locationVersion;

        addressTimer = setTimeout(async function () {

            const controller = new AbortController();

            addressController = controller;

            const timeoutId = setTimeout(function () {
                controller.abort();
            }, 15000);

            try {

                const url =
                    '../api/geocode.php?lat=' +
                    encodeURIComponent(lat) +
                    '&lng=' +
                    encodeURIComponent(lng);

                const response = await fetch(url, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json'
                    },
                    signal: controller.signal,
                    cache: 'no-store'
                });

                if (currentVersion !== locationVersion) return;

                const result = await response.json();

                if (currentVersion !== locationVersion) return;

                if (
                    response.ok &&
                    result.success === true &&
                    result.data &&
                    typeof result.data.address === 'string' &&
                    result.data.address.trim() !== ''
                ) {

                    addressInput.value =
                        result.data.address.trim().substring(0, 255);

                    validatePickupAddress();

                    showMapMessage(
                        'Pickup address retrieved. Please verify the address.',
                        'success'
                    );

                } else {

                    console.error(
                        'Geocoding response:',
                        response.status,
                        result
                    );

                    showMapMessage(
                        result.message ||
                        'Address not found. Please enter your pickup address manually.',
                        'error'
                    );
                }

            } catch (error) {

                if (currentVersion !== locationVersion) return;

                if (error.name === 'AbortError') {

                    showMapMessage(
                        'Address lookup timed out. Your coordinates are saved. Please enter your address manually.',
                        'error'
                    );

                } else {

                    console.error('Reverse geocoding error:', error);

                    showMapMessage(
                        'Unable to retrieve the address. Your coordinates are saved. Please enter your address manually.',
                        'error'
                    );
                }

            } finally {

                clearTimeout(timeoutId);

                if (addressController === controller) {
                    addressController = null;
                }
            }

        }, 500);
    }

    // ==========================================
    // SELECT PICKUP LOCATION
    // ==========================================

    function selectPickup(lat, lng) {

        if (!validCoordinates(lat, lng)) {

            showMapMessage(
                'Invalid pickup location.',
                'error'
            );

            return false;
        }

        if (!map) return false;

        locationVersion++;

        cancelAddressLookup();

        latitudeInput.value = lat.toFixed(7);
        longitudeInput.value = lng.toFixed(7);

        latitudeDisplay.value = lat.toFixed(7);
        longitudeDisplay.value = lng.toFixed(7);

        addressInput.value = '';

        if (!pickupMarker) {

            pickupMarker = new maplibregl.Marker({
                color: '#2563EB',
                draggable: true
            })
            .setLngLat([lng, lat])
            .addTo(map);

            pickupMarker.on('dragend', function () {

                const position = pickupMarker.getLngLat();

                selectPickup(
                    position.lat,
                    position.lng
                );
            });

        } else {

            pickupMarker.setLngLat([lng, lat]);
        }

        showMapMessage(
            'Pickup coordinates saved. Retrieving address...',
            'info'
        );

        lookupPickupAddress(lat, lng);

        return true;
    }

    // ==========================================
    // MAP MARKER POPUP
    // ==========================================

    function createMapMarker(lat, lng, color, label, name) {

        const marker = new maplibregl.Marker({
            color: color
        })
        .setLngLat([lng, lat]);

        const popupContent = document.createElement('div');

        const title = document.createElement('strong');
        title.textContent = label;

        const description = document.createElement('div');
        description.textContent = name || '';

        popupContent.appendChild(title);
        popupContent.appendChild(description);

        const popup = new maplibregl.Popup({
            offset: 25
        }).setDOMContent(popupContent);

        marker.setPopup(popup);
        marker.addTo(map);

        return marker;
    }

    // ==========================================
    // INITIALIZE MAP
    // ==========================================

    const mapLibreAvailable =
        typeof maplibregl !== 'undefined';

    if (mapElement && mapLibreAvailable) {

        const originLat = readCoordinate(
            mapElement.dataset.originLat
        );

        const originLng = readCoordinate(
            mapElement.dataset.originLng
        );

        const destinationLat = readCoordinate(
            mapElement.dataset.destinationLat
        );

        const destinationLng = readCoordinate(
            mapElement.dataset.destinationLng
        );

        const defaultCenter = [
            126.2166,
            6.9551
        ];

        const originValid = validCoordinates(
            originLat,
            originLng
        );

        const destinationValid = validCoordinates(
            destinationLat,
            destinationLng
        );

        let center = defaultCenter;

        if (originValid) {
            center = [originLng, originLat];
        } else if (destinationValid) {
            center = [destinationLng, destinationLat];
        }

        // ==========================================
        // MAPLIBRE + OPENFREEMAP LIBERTY
        // ==========================================

        map = new maplibregl.Map({
            container: 'pickupMap',
            style: 'https://tiles.openfreemap.org/styles/liberty',
            center: center,
            zoom: 13,
            attributionControl: true
        });

        map.addControl(
            new maplibregl.NavigationControl(),
            'top-right'
        );

        map.addControl(
            new maplibregl.ScaleControl({
                maxWidth: 100,
                unit: 'metric'
            }),
            'bottom-left'
        );

        // ==========================================
        // MAP LOAD
        // ==========================================

        map.on('load', function () {

            const routeCoordinates = [];

            if (originValid) {

                originMarker = createMapMarker(
                    originLat,
                    originLng,
                    '#15803D',
                    'Trip Origin',
                    mapElement.dataset.originName
                );

                routeCoordinates.push([
                    originLng,
                    originLat
                ]);
            }

            if (destinationValid) {

                destinationMarker = createMapMarker(
                    destinationLat,
                    destinationLng,
                    '#DC2626',
                    'Trip Destination',
                    mapElement.dataset.destinationName
                );

                routeCoordinates.push([
                    destinationLng,
                    destinationLat
                ]);
            }

            if (routeCoordinates.length === 2) {

                const bounds = new maplibregl.LngLatBounds(
                    routeCoordinates[0],
                    routeCoordinates[0]
                );

                bounds.extend(routeCoordinates[1]);

                initialBounds = bounds;

                map.fitBounds(bounds, {
                    padding: 50,
                    maxZoom: 13,
                    duration: 0
                });

            } else if (routeCoordinates.length === 1) {

                map.setCenter(routeCoordinates[0]);
                map.setZoom(13);
            }

        });

        // ==========================================
        // MAP CLICK
        // ==========================================

        map.on('click', function (event) {

            selectPickup(
                event.lngLat.lat,
                event.lngLat.lng
            );
        });

        // ==========================================
        // MAP ERROR
        // ==========================================

        map.on('error', function (event) {

            console.error('MapLibre error:', event.error || event);
        });

        // ==========================================
        // USE MY CURRENT LOCATION
        // ==========================================

        currentLocationBtn.addEventListener(
            'click',
            function (event) {

                event.preventDefault();

                if (isGettingLocation) return;

                if (!navigator.geolocation) {

                    showMapMessage(
                        'Geolocation is not supported by your browser.',
                        'error'
                    );

                    return;
                }

                if (!window.isSecureContext) {

                    showMapMessage(
                        'Location access requires localhost or HTTPS.',
                        'error'
                    );

                    return;
                }

                isGettingLocation = true;

                currentLocationBtn.disabled = true;

                currentLocationBtn.textContent =
                    'Getting Location...';

                showMapMessage(
                    'Getting your current GPS location. Please wait...',
                    'info'
                );

                navigator.geolocation.getCurrentPosition(

                    function (position) {

                        isGettingLocation = false;

                        currentLocationBtn.disabled = false;

                        currentLocationBtn.textContent =
                            'Use My Current Location';

                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;

                        const accuracy = position.coords.accuracy;

                        console.log('GPS Latitude:', lat);
                        console.log('GPS Longitude:', lng);
                        console.log('GPS Accuracy:', accuracy, 'meters');

                        if (!validCoordinates(lat, lng)) {

                            showMapMessage(
                                'Invalid GPS coordinates received.',
                                'error'
                            );

                            return;
                        }

                        const selected = selectPickup(lat, lng);

                        if (!selected) return;

                        map.flyTo({
                            center: [lng, lat],
                            zoom: 18,
                            speed: 1.2
                        });

                        if (accuracy > 100) {

                            showMapMessage(
                                'GPS accuracy is approximately ' +
                                Math.round(accuracy) +
                                ' meters. Your location may not be exact.',
                                'error'
                            );
                        }

                        if (pickupMarker) {
                            pickupMarker.togglePopup();
                        }
                    },

                    function (error) {

                        isGettingLocation = false;

                        currentLocationBtn.disabled = false;

                        currentLocationBtn.textContent =
                            'Use My Current Location';

                        let message =
                            'Unable to retrieve your current location.';

                        if (error.code === 1) {

                            message =
                                'Location permission denied. Allow location access in your browser settings.';

                        } else if (error.code === 2) {

                            message =
                                'GPS location unavailable. Check your device location settings.';

                        } else if (error.code === 3) {

                            message =
                                'GPS request timed out. Please try again.';
                        }

                        showMapMessage(message, 'error');
                    },

                    {
                        enableHighAccuracy: true,
                        timeout: 30000,
                        maximumAge: 0
                    }
                );
            }
        );

        // ==========================================
        // RESET MAP
        // ==========================================

        resetMapBtn.addEventListener(
            'click',
            function (event) {

                event.preventDefault();

                locationVersion++;

                cancelAddressLookup();

                if (pickupMarker) {
                    pickupMarker.remove();
                    pickupMarker = null;
                }

                latitudeInput.value = '';
                longitudeInput.value = '';

                latitudeDisplay.value = '';
                longitudeDisplay.value = '';

                addressInput.value = '';

                if (initialBounds) {

                    map.fitBounds(initialBounds, {
                        padding: 50,
                        maxZoom: 13
                    });

                } else {

                    map.flyTo({
                        center: center,
                        zoom: 13
                    });
                }

                showMapMessage(
                    'Pickup location has been reset. Please select a new location.'
                );
            }
        );

        // ==========================================
        // SIDEBAR RESIZE
        // ==========================================

        const sidebarToggle =
            document.getElementById('sidebarToggle');

        if (sidebarToggle) {

            sidebarToggle.addEventListener(
                'click',
                function () {

                    setTimeout(function () {
                        map.resize();
                    }, 300);
                }
            );
        }

        window.addEventListener('resize', function () {
            map.resize();
        });

        setTimeout(function () {
            map.resize();
        }, 300);

    } else {

        showMapMessage(
            'MapLibre could not be loaded. Check your internet connection and MapLibre library.',
            'error'
        );

        currentLocationBtn.disabled = true;
        resetMapBtn.disabled = true;
    }

    // ==========================================
    // STOP CHANGE EVENTS
    // ==========================================

   initPickupController(function (field) {

    if (field === 'boarding') {

        updateDropoffOptions();
        updateFare();
        validateStops();

    } else if (field === 'dropoff') {

        updateFare();
        validateStops();

    } else if (field === 'seats') {

        validateSeats();
        updateFare();

    }

});

    // ==========================================
    // ADDRESS INPUT VALIDATION
    // ==========================================

    addressInput.addEventListener(
        'input',
        function () {
            validatePickupAddress();
        }
    );

    addressInput.addEventListener(
        'blur',
        function () {
            validatePickupAddress();
        }
    );
// ==========================================
// AGREEMENT VALIDATION
// ==========================================

pickupAgreement.addEventListener(
    'change',
    validateAgreement
);
    // ==========================================
    // SEAT CONTROLS
    // ==========================================

    decreaseBtn.addEventListener(
        'click',
        function (event) {

            event.preventDefault();

            const currentSeats = Number(seatsInput.value) || 1;

            seatsInput.value = Math.max(
                1,
                currentSeats - 1
            );

            validateSeats();
            updateFare();
        }
    );

    increaseBtn.addEventListener(
        'click',
        function (event) {

            event.preventDefault();

            const currentSeats = Number(seatsInput.value) || 1;

            seatsInput.value = Math.min(
                maxSeats,
                currentSeats + 1
            );

            validateSeats();
            updateFare();
        }
    );

    // ==========================================
    // INITIAL CALCULATION
    // ==========================================

    updateDropoffOptions();
    updateFare();

    // ==========================================
    // SUBMIT PICKUP REQUEST
    // ==========================================

    form.addEventListener(
        'submit',
        async function (event) {

            event.preventDefault();

            if (isSubmitting) return;

            if (!validateForm()) {

                showFormMessage(
                    'Please correct the highlighted fields before submitting.',
                    'error'
                );

                const firstInvalidField =
                    form.querySelector('.is-invalid');

                if (firstInvalidField) {
                    firstInvalidField.focus();
                }

                return;
            }

            if (
                !Number.isFinite(currentSegmentFare) ||
                currentSegmentFare <= 0
            ) {

                showFormMessage(
                    'Unable to calculate your selected route fare.',
                    'error'
                );

                return;
            }

            const boarding = getSelectedStop(boardingStop);
            const dropoff = getSelectedStop(dropoffStop);

            const lat = readCoordinate(latitudeInput.value);
            const lng = readCoordinate(longitudeInput.value);

            const pickupAddress = addressInput.value.trim();
            const seats = Number(seatsInput.value);

            if (!form.checkValidity()) {

                form.reportValidity();
                return;
            }

            isSubmitting = true;

            submitBtn.disabled = true;

            const originalButtonContent =
                submitBtn.innerHTML;

            submitBtn.textContent = 'Submitting...';

            showFormMessage(
                'Submitting your pickup request...',
                'info'
            );

            let submitted = false;

            try {

                const formData = new FormData(form);

                formData.set(
                    'pickup_stop_id',
                    String(boarding.id)
                );

                formData.set(
                    'dropoff_stop_id',
                    String(dropoff.id)
                );

                formData.set(
                    'pickup_latitude',
                    String(lat)
                );

                formData.set(
                    'pickup_longitude',
                    String(lng)
                );

                formData.set(
                    'pickup_address',
                    pickupAddress
                );

                formData.set(
                    'number_of_seats',
                    String(seats)
                );

                const response = await fetch(
                    '../api/pickup_requests.php',
                    {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json'
                        },
                        body: formData
                    }
                );

                const contentType =
                    response.headers.get('content-type') || '';

                if (!contentType.includes('application/json')) {

                    throw new Error(
                        'Invalid server response. Please check the pickup request API.'
                    );
                }

                const result = await response.json();

                if (!response.ok || !result.success) {

                    showFormMessage(
                        result.message ||
                        'Unable to submit pickup request.',
                        'error'
                    );

                    return;
                }

                submitted = true;

                showFormMessage(
                    'Pickup request submitted successfully! Waiting for driver confirmation.',
                    'success'
                );

                submitBtn.textContent = 'Request Submitted';

                setTimeout(function () {

                    window.location.href =
                        'pickup_requests.php';

                }, 1500);

            } catch (error) {

                console.error('Pickup request error:', error);

                showFormMessage(
                    error.message ||
                    'Unable to connect to the server. Please try again.',
                    'error'
                );

            } finally {

                if (!submitted) {

                    isSubmitting = false;

                    submitBtn.innerHTML =
                        originalButtonContent;

                    updateFare();
                }
            }
        }
    );
});
