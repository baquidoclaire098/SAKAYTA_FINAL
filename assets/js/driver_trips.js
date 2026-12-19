document.addEventListener('DOMContentLoaded', function () {

    const $ = id => document.getElementById(id);

    const search = $('driverTripSearch');
    const statusFilter = $('driverTripStatus');
    const dateFilter = $('driverTripDate');
    const clearFilters = $('clearDriverTripFilters');

    const modal = $('driverTripModal');
    const modalTitle = $('driverTripModalTitle');
    const modalText = $('driverTripModalText');
    const modalError = $('driverTripModalError');

    const confirmButton = $('confirmTripUpdate');
    const cancelButton = $('cancelTripUpdate');

    const emptyState = $('driverTripEmpty');
    const tripCount = $('driverTripCount');

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    )?.content || '';

    const cards = Array.from(
        document.querySelectorAll('.dt-trip-card')
    );

    if (!search || !statusFilter || !modal) {
        return;
    }

    let selectedTripId = null;
    let selectedStatus = null;
    let processing = false;


    // ==========================================
    // FILTER ASSIGNED TRIPS
    // ==========================================

    function filterTrips() {

        const keyword = search.value
            .trim()
            .toLowerCase();

        const status = statusFilter.value;

        const date = dateFilter.value;

        let visibleCount = 0;

        cards.forEach(function (card) {

            const matchesSearch = card.textContent
                .toLowerCase()
                .includes(keyword);

            const matchesStatus =
                !status ||
                card.dataset.status === status;

            const matchesDate =
                !date ||
                card.dataset.date === date;

            const visible =
                matchesSearch &&
                matchesStatus &&
                matchesDate;

            card.hidden = !visible;

            if (visible) {
                visibleCount++;
            }

        });

        emptyState.hidden = visibleCount !== 0;

        emptyState.querySelector('h3').textContent =
            cards.length === 0
                ? 'No Assigned Trips'
                : 'No Matching Trips';

        emptyState.querySelector('p').textContent =
            cards.length === 0
                ? 'Your assigned trips will appear here.'
                : 'Try changing your search or filters.';

        tripCount.textContent =
            'Showing ' +
            visibleCount +
            ' of ' +
            cards.length +
            ' trips';

    }

    search.addEventListener('input', filterTrips);

    statusFilter.addEventListener(
        'change',
        filterTrips
    );

    dateFilter.addEventListener(
        'change',
        filterTrips
    );

    clearFilters.addEventListener(
        'click',
        function () {

            search.value = '';
            statusFilter.value = '';
            dateFilter.value = '';

            filterTrips();

        }
    );


    // ==========================================
    // STATUS CONFIRMATION MESSAGES
    // ==========================================

    const statusMessages = {

        boarding: {
            title: 'Start Boarding?',
            message:
                'Confirm that you are preparing to receive passengers for this trip.',
            button: 'Start Boarding'
        },

        departed: {
            title: 'Start Trip?',
            message:
                'Confirm that the vehicle is ready to depart. All pending pickup requests must be processed first.',
            button: 'Start Trip'
        },

        completed: {
            title: 'Complete Trip?',
            message:
                'Confirm that the vehicle has reached its destination. Picked-up passenger requests will also be marked as completed.',
            button: 'Complete Trip'
        }

    };


    // ==========================================
    // OPEN CONFIRMATION MODAL
    // ==========================================

    document.querySelectorAll('.dt-status-btn')
        .forEach(function (button) {

            button.addEventListener(
                'click',
                function () {

                    if (processing) {
                        return;
                    }

                    selectedTripId = Number(
                        button.dataset.tripId
                    );

                    selectedStatus =
                        button.dataset.nextStatus;

                    const details =
                        statusMessages[selectedStatus];

                    if (
                        !Number.isInteger(selectedTripId) ||
                        selectedTripId < 1 ||
                        !details
                    ) {
                        return;
                    }

                    modalTitle.textContent =
                        details.title;

                    modalText.textContent =
                        details.message;

                    confirmButton.textContent =
                        details.button;

                    modalError.hidden = true;

                    modal.showModal();

                }
            );

        });


    // ==========================================
    // CLOSE MODAL
    // ==========================================

    cancelButton.addEventListener(
        'click',
        function () {

            if (!processing) {
                modal.close();
            }

        }
    );

    modal.addEventListener(
        'cancel',
        function (event) {

            if (processing) {
                event.preventDefault();
            }

        }
    );

    modal.addEventListener(
        'click',
        function (event) {

            if (
                event.target === modal &&
                !processing
            ) {
                modal.close();
            }

        }
    );


    // ==========================================
    // RESPONSE MESSAGE
    // ==========================================

    function showMessage(message, type) {

        const element = $('driverTripMessage');

        element.textContent = message;

        element.className = type;

        element.hidden = false;

    }


    // ==========================================
    // UPDATE TRIP STATUS
    // ==========================================

    confirmButton.addEventListener(
        'click',
        async function () {

            if (
                processing ||
                !selectedTripId ||
                !selectedStatus
            ) {
                return;
            }

            processing = true;

            confirmButton.disabled = true;

            cancelButton.disabled = true;

            modalError.hidden = true;

            const originalText =
                confirmButton.textContent;

            confirmButton.textContent =
                'Updating...';

            const controller =
                new AbortController();

            const timeout = setTimeout(
                () => controller.abort(),
                15000
            );

            let success = false;

            try {

                const response = await fetch(
                    '../api/driver_trips.php',
                    {
                        method: 'PATCH',

                        credentials: 'same-origin',

                        headers: {
                            'Content-Type':
                                'application/json',

                            'Accept':
                                'application/json'
                        },

                        body: JSON.stringify({

                            csrf_token: csrfToken,

                            trip_id: selectedTripId,

                            trip_status: selectedStatus

                        }),

                        signal: controller.signal
                    }
                );

                let result;

                try {

                    result = await response.json();

                } catch {

                    throw new Error(
                        'Invalid server response.'
                    );

                }

                if (
                    !response.ok ||
                    result.success !== true
                ) {

                    throw new Error(
                        result.message ||
                        'Unable to update trip status.'
                    );

                }

                success = true;

modal.close();

showMessage(
    result.message,
    'success'
);

setTimeout(function () {

    if (selectedStatus === 'boarding') {

        window.location.href =
            'boarding.php?trip_id=' +
            encodeURIComponent(selectedTripId);

        return;
    }

    window.location.reload();

}, 900);
            } catch (error) {

                modalError.textContent =
                    error.name === 'AbortError'
                        ? 'The request timed out. Refresh the page to check the latest trip status before trying again.'
                        : error.message;

                modalError.hidden = false;

            } finally {

                clearTimeout(timeout);

                if (!success) {

                    processing = false;

                    confirmButton.disabled = false;

                    cancelButton.disabled = false;

                    confirmButton.textContent =
                        originalText;

                }

            }

        }
    );


    // ==========================================
    // INITIAL FILTER
    // ==========================================

    filterTrips();

});
