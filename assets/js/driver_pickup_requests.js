
document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    // ==========================================
    // ELEMENTS
    // ==========================================

    const page = document.querySelector('.driver-pickup-page');

    if (!page) return;

    const modal = document.getElementById('driverPickupModal');
    const form = document.getElementById('driverPickupForm');

    const modalTitle = document.getElementById('driverPickupModalTitle');
    const modalText = document.getElementById('driverPickupModalText');
    const notes = document.getElementById('driverNotes');
    const notesLabel = document.getElementById('driverNotesLabel');

    const modalError = document.getElementById('driverPickupModalError');
    const cancelButton = document.getElementById('cancelPickupAction');
    const submitButton = document.getElementById('confirmPickupAction');

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    )?.content || '';

    const API_URL = '../api/driver_pickup_requests.php';

    if (
        !modal ||
        !form ||
        !modalTitle ||
        !modalText ||
        !notes ||
        !submitButton
    ) {
        console.error('Driver pickup modal elements are missing.');
        return;
    }

    let selectedRequest = null;
    let isSubmitting = false;


    // ==========================================
    // REQUEST FILTERING
    // ==========================================

    const requestCards = Array.from(
        page.querySelectorAll('.dp-request-card')
    );

    const searchInput = document.getElementById(
        'driverPickupSearch'
    );

    const statusFilter = document.getElementById(
        'driverPickupStatus'
    );

    const tripFilter = document.getElementById(
        'driverPickupTrip'
    );

    const clearFiltersButton = document.getElementById(
        'clearPickupFilters'
    );

    const emptyState = document.getElementById(
        'driverPickupEmpty'
    );

    const requestCount = document.getElementById(
        'driverPickupCount'
    );

    function filterRequests() {

        const searchValue = searchInput
            ? searchInput.value.trim().toLowerCase()
            : '';

        const selectedStatus = statusFilter
            ? statusFilter.value
            : '';

        const selectedTrip = tripFilter
            ? tripFilter.value
            : '';

        let visibleCount = 0;

        requestCards.forEach(function (card) {

            const passengerName =
                (card.dataset.passengerName || '').toLowerCase();

            const pickupAddress =
                (card.dataset.pickupAddress || '').toLowerCase();

            const cardText =
                card.textContent.toLowerCase();

            const matchesSearch =
                !searchValue ||
                passengerName.includes(searchValue) ||
                pickupAddress.includes(searchValue) ||
                cardText.includes(searchValue);

            const matchesStatus =
                !selectedStatus ||
                card.dataset.status === selectedStatus;

            const matchesTrip =
                !selectedTrip ||
                card.dataset.tripId === selectedTrip;

            const isVisible =
                matchesSearch &&
                matchesStatus &&
                matchesTrip;

            card.hidden = !isVisible;

            if (isVisible) {
                visibleCount++;
            }

        });

        if (emptyState) {
            emptyState.hidden = visibleCount > 0;
        }

        if (requestCount) {
            requestCount.textContent =
                `Showing ${visibleCount} of ${requestCards.length} requests`;
        }

    }

    searchInput?.addEventListener(
        'input',
        filterRequests
    );

    statusFilter?.addEventListener(
        'change',
        filterRequests
    );

    tripFilter?.addEventListener(
        'change',
        filterRequests
    );

    clearFiltersButton?.addEventListener(
        'click',
        function () {

            if (searchInput) {
                searchInput.value = '';
            }

            if (statusFilter) {
                statusFilter.value = '';
            }

            if (tripFilter) {
                tripFilter.value = '';
            }

            filterRequests();

        }
    );

    filterRequests();


    // ==========================================
    // ACTION SETTINGS
    // ==========================================

    const actionSettings = {

        confirm: {
            title: 'Confirm Pickup Request',
            message: 'Are you sure you want to confirm this passenger pickup request?',
            button: 'Confirm Request',
            noteRequired: false,
            noteLabel: 'Driver Notes (Optional)'
        },

        reject: {
            title: 'Reject Pickup Request',
            message: 'Are you sure you want to reject this passenger pickup request?',
            button: 'Reject Request',
            noteRequired: true,
            noteLabel: 'Reason for Rejection *'
        },

        pickup: {
            title: 'Mark Passenger as Picked Up',
            message: 'Confirm that this passenger has already boarded the vehicle?',
            button: 'Confirm Pickup',
            noteRequired: false,
            noteLabel: 'Driver Notes (Optional)'
        },

        no_show: {
            title: 'Mark Passenger as No-Show',
            message: 'Are you sure this passenger failed to show up?',
            button: 'Confirm No-Show',
            noteRequired: true,
            noteLabel: 'Reason for No-Show *'
        }

    };


    // ==========================================
    // MODAL HELPERS
    // ==========================================

    function showError(message) {

        modalError.textContent = message;
        modalError.hidden = false;

    }

    function clearError() {

        modalError.textContent = '';
        modalError.hidden = true;

    }

    function openModal(requestId, action) {

        const settings = actionSettings[action];

        if (!settings) return;

        selectedRequest = {
            requestId: requestId,
            action: action
        };

        clearError();

        modalTitle.textContent = settings.title;
        modalText.textContent = settings.message;

        notesLabel.textContent = settings.noteLabel;
        notes.value = '';
        notes.required = settings.noteRequired;

        submitButton.textContent = settings.button;
        submitButton.disabled = false;

        if (typeof modal.showModal === 'function') {
            modal.showModal();
        } else {
            modal.setAttribute('open', '');
        }

    }

    function closeModal() {

        if (isSubmitting) return;

        selectedRequest = null;
        clearError();

        if (typeof modal.close === 'function') {
            modal.close();
        } else {
            modal.removeAttribute('open');
        }

    }

    cancelButton?.addEventListener(
        'click',
        closeModal
    );

    modal.addEventListener('click', function (event) {

        if (event.target === modal && !isSubmitting) {
            closeModal();
        }

    });


    // ==========================================
    // ACTION BUTTON EVENTS
    // ==========================================

    page.addEventListener('click', function (event) {

        const button = event.target.closest('.dp-action-btn');

        if (!button || !page.contains(button)) return;

        event.preventDefault();

        if (isSubmitting) return;

        const requestId = Number(button.dataset.requestId);
        const action = button.dataset.action;

        if (!Number.isInteger(requestId) || requestId < 1) {
            console.error('Invalid pickup request ID.');
            return;
        }

        if (!actionSettings[action]) {
            console.error('Invalid pickup request action:', action);
            return;
        }

        openModal(requestId, action);

    });


    // ==========================================
    // SUBMIT REQUEST TO API
    // ==========================================

    form.addEventListener('submit', async function (event) {

        event.preventDefault();

        if (isSubmitting || !selectedRequest) return;

        clearError();

        const driverNotes = notes.value.trim();

        if (
            actionSettings[selectedRequest.action].noteRequired &&
            driverNotes === ''
        ) {
            showError('Please provide a reason for this action.');
            notes.focus();
            return;
        }

        if (driverNotes.length > 500) {
            showError('Driver notes must not exceed 500 characters.');
            return;
        }

        if (!csrfToken) {
            showError('Security token is missing. Please refresh the page.');
            return;
        }

        isSubmitting = true;

        submitButton.disabled = true;

        if (cancelButton) {
            cancelButton.disabled = true;
        }

        const originalText =
            actionSettings[selectedRequest.action].button;

        submitButton.textContent = 'Processing...';

        try {

            const response = await fetch(API_URL, {

                method: 'PATCH',

                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },

                credentials: 'same-origin',

                body: JSON.stringify({
                    csrf_token: csrfToken,
                    request_id: selectedRequest.requestId,
                    action: selectedRequest.action,
                    driver_notes: driverNotes
                })

            });

            const result = await response.json();

            if (!response.ok || !result.success) {

                throw new Error(
                    result.message ||
                    'Unable to update pickup request.'
                );

            }

            const updatedRequestId =
                selectedRequest.requestId;

            const updatedAction =
                selectedRequest.action;

            const statusFallback = {
                confirm: 'confirmed',
                reject: 'rejected',
                pickup: 'picked_up',
                no_show: 'no_show'
            };

            const card = page.querySelector(
                '.dp-request-card[data-request-id="' +
                updatedRequestId +
                '"]'
            );

            if (card) {

                card.dataset.status =
                    result.data?.request_status ||
                    statusFallback[updatedAction];

            }

            closeAfterSuccess();

            showSuccess(
                result.message ||
                'Pickup request updated successfully.'
            );

            // REFRESH AFTER SUCCESSFUL UPDATE

            setTimeout(function () {
                window.location.reload();
            }, 900);

        } catch (error) {

            console.error('Pickup request error:', error);

            showError(
                error.message ||
                'Something went wrong. Please try again.'
            );

        } finally {

            isSubmitting = false;

            submitButton.disabled = false;

            if (cancelButton) {
                cancelButton.disabled = false;
            }

            if (selectedRequest) {
                submitButton.textContent = originalText;
            }

        }

    });


    // ==========================================
    // CLOSE MODAL AFTER SUCCESS
    // ==========================================

    function closeAfterSuccess() {

        selectedRequest = null;

        clearError();

        if (typeof modal.close === 'function') {
            modal.close();
        } else {
            modal.removeAttribute('open');
        }

    }


    // ==========================================
    // SUCCESS MESSAGE
    // ==========================================

    function showSuccess(message) {

        let notification = document.getElementById(
            'driverPickupSuccessMessage'
        );

        if (!notification) {

            notification = document.createElement('div');

            notification.id = 'driverPickupSuccessMessage';

            notification.setAttribute('role', 'status');

            notification.style.cssText = `
                position: fixed;
                top: 25px;
                right: 25px;
                z-index: 99999;
                background: #ecfdf5;
                color: #047857;
                border: 1px solid #a7f3d0;
                border-radius: 10px;
                padding: 14px 20px;
                box-shadow: 0 5px 20px rgba(0,0,0,.12);
                font-size: 14px;
                font-weight: 600;
                max-width: 350px;
            `;

            document.body.appendChild(notification);

        }

        notification.textContent = message;

    }

});
