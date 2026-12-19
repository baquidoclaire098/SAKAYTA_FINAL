
document.addEventListener('DOMContentLoaded', function () {

    const availabilityToggle =
        document.getElementById('availabilityToggle');

    const availabilityBadge =
        document.getElementById('availabilityBadge');

    const availabilityText =
        document.getElementById('availabilityText');

    const availabilityDescription =
        document.getElementById('availabilityDescription');

    const availabilityMessage =
        document.getElementById('availabilityMessage');

    const csrfToken =
        document.querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content');

    const API_URL =
        '/sakayta/api/driver_availability.php';


    // CHECK REQUIRED ELEMENTS

    if (
        !availabilityToggle ||
        !availabilityBadge ||
        !availabilityText ||
        !availabilityDescription ||
        !availabilityMessage
    ) {
        return;
    }


    let currentStatus = availabilityToggle.checked
        ? 'available'
        : 'unavailable';

    let isProcessing = false;
    let canBecomeAvailable = false;


    // ==========================================
    // DISPLAY MESSAGE
    // ==========================================

    function showMessage(message, type = 'info') {

        availabilityMessage.textContent = message;

        availabilityMessage.className =
            'availability-message ' + type;

        availabilityMessage.hidden = false;

    }


    // ==========================================
    // UPDATE AVAILABILITY DISPLAY
    // ==========================================

    function updateAvailabilityUI(status) {

        currentStatus = status;

        const isAvailable = status === 'available';

        availabilityToggle.checked = isAvailable;

        availabilityBadge.classList.remove(
            'available',
            'unavailable'
        );

        availabilityBadge.classList.add(status);

        availabilityText.textContent = isAvailable
            ? 'Available'
            : 'Unavailable';

        availabilityDescription.textContent = isAvailable
            ? 'You are available for trip assignments.'
            : 'You are currently unavailable for trip assignments.';

    }


    // ==========================================
    // CONTROL TOGGLE STATE
    // ==========================================

    function updateToggleState() {

        availabilityToggle.disabled =
            isProcessing ||
            (
                currentStatus === 'unavailable' &&
                !canBecomeAvailable
            );

    }


    // ==========================================
    // PROCESS API RESPONSE
    // ==========================================

    async function sendRequest(options = {}) {

        const controller = new AbortController();

        const timeout = setTimeout(function () {

            controller.abort();

        }, 10000);

        try {

            const response = await fetch(API_URL, {

                ...options,

                credentials: 'same-origin',

                signal: controller.signal,

                headers: {
                    'Accept': 'application/json',
                    ...(options.headers || {})
                }

            });

            const result = await response.json();

            if (!response.ok || !result.success) {

                throw new Error(
                    result.message ||
                    'Unable to process your request.'
                );

            }

            return result;

        } finally {

            clearTimeout(timeout);

        }

    }


    // ==========================================
    // APPLY SERVER DATA
    // ==========================================

    function applyServerData(data) {

        if (
            !data ||
            !['available', 'unavailable'].includes(
                data.availability_status
            )
        ) {

            throw new Error(
                'Invalid availability response.'
            );

        }

        canBecomeAvailable =
            data.can_become_available === true;

        updateAvailabilityUI(
            data.availability_status
        );

    }


    // ==========================================
    // LOAD CURRENT AVAILABILITY
    // ==========================================

    async function loadAvailability() {

        isProcessing = true;

        updateToggleState();

        try {

            const result = await sendRequest({

                method: 'GET'

            });

            applyServerData(result.data);


            // CHECK LICENSE VALIDITY

            if (!result.data.license_valid) {

                showMessage(
                    'Your driver license is expired or invalid.',
                    'error'
                );


            // CHECK AUTHORIZED VEHICLE

            } else if (
                !result.data.authorized_vehicle_available
            ) {

                showMessage(
                    'No available authorized vehicle found.',
                    'info'
                );

            } else {

                availabilityMessage.hidden = true;

            }

        } catch (error) {

            canBecomeAvailable = false;

            showMessage(

                error.name === 'AbortError'
                    ? 'Request timed out. Refresh the page.'
                    : error.message,

                'error'

            );

            availabilityToggle.disabled = true;

            return false;

        } finally {

            isProcessing = false;

        }

        updateToggleState();

        return true;

    }


    // ==========================================
    // UPDATE AVAILABILITY
    // ==========================================

    availabilityToggle.addEventListener(
        'change',
        async function () {

            if (isProcessing) {

                updateAvailabilityUI(currentStatus);

                return;

            }

            const previousStatus = currentStatus;

            const newStatus = availabilityToggle.checked
                ? 'available'
                : 'unavailable';


            // CHECK SECURITY TOKEN

            if (!csrfToken) {

                updateAvailabilityUI(previousStatus);

                showMessage(
                    'Missing security token. Refresh the page.',
                    'error'
                );

                return;

            }


            // CHECK ELIGIBILITY

            if (
                newStatus === 'available' &&
                !canBecomeAvailable
            ) {

                updateAvailabilityUI(previousStatus);

                showMessage(
                    'You are not eligible to become available.',
                    'error'
                );

                return;

            }


            // DISABLE TOGGLE WHILE PROCESSING

            isProcessing = true;

            updateToggleState();

            showMessage(
                'Updating availability...',
                'info'
            );

            let refreshSuccessful = true;

            try {

                const result = await sendRequest({

                    method: 'PATCH',

                    headers: {
                        'Content-Type': 'application/json'
                    },

                    body: JSON.stringify({

                        csrf_token: csrfToken,

                        availability_status: newStatus

                    })

                });


                // UPDATE UI USING SERVER RESPONSE

                applyServerData(result.data);

                showMessage(
                    result.message,
                    'success'
                );

            } catch (error) {

                updateAvailabilityUI(previousStatus);

                const errorMessage =
                    error.name === 'AbortError'
                        ? 'Request timed out. Checking current status.'
                        : error.message;


                // RECHECK SERVER STATUS

                refreshSuccessful =
                    await loadAvailability();

                showMessage(
                    errorMessage,
                    'error'
                );

            } finally {

                isProcessing = false;

                if (refreshSuccessful) {

                    updateToggleState();

                } else {

                    availabilityToggle.disabled = true;

                }

            }

        }
    );


    // INITIAL AVAILABILITY CHECK

    loadAvailability();

});
