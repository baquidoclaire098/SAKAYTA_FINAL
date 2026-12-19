
document.addEventListener('DOMContentLoaded', function () {

    // ==========================================
    // ELEMENTS
    // ==========================================

    const verificationId =
        document.getElementById('verificationId');

    const vehicleId =
        document.getElementById('vehicleId');

    const adminRemarks =
        document.getElementById('adminRemarks');

    const approveBtn =
        document.getElementById('approveBtn');

    const rejectBtn =
        document.getElementById('rejectBtn');

    const revokeBtn =
        document.getElementById('revokeBtn');

    const checklist =
        document.querySelectorAll('.verification-check');

    const verificationMessage =
        document.getElementById('verificationMessage');

    const modal =
        document.getElementById('verificationModal');

    const modalIcon =
        document.getElementById('verificationModalIcon');

    const modalTitle =
        document.getElementById('verificationModalTitle');

    const modalMessage =
        document.getElementById('verificationModalMessage');

    const cancelBtn =
        document.getElementById('cancelVerificationBtn');

    const confirmBtn =
        document.getElementById('confirmVerificationBtn');

    const csrfToken =
        document.querySelector('meta[name="csrf-token"]')
            ?.content || '';

    const API_URL =
        '/sakayta/api/driver_verifications.php';


    // ==========================================
    // VALIDATE REQUIRED ELEMENTS
    // ==========================================

    if (
        !verificationId ||
        !verificationMessage ||
        !modal ||
        !modalIcon ||
        !modalTitle ||
        !modalMessage ||
        !cancelBtn ||
        !confirmBtn
    ) {

        return;

    }


    // ==========================================
    // APPLICATION STATE
    // ==========================================

    let selectedAction = null;

    let isProcessing = false;

    let pendingPayload = null;


    // ==========================================
    // DISPLAY MESSAGE
    // ==========================================

    function showMessage(message, type = 'info') {

        verificationMessage.textContent = message;

        verificationMessage.className =
            'verification-message ' + type;

        verificationMessage.hidden = false;

        verificationMessage.scrollIntoView({

            behavior: 'smooth',

            block: 'center'

        });

    }


    function clearMessage() {

        verificationMessage.textContent = '';

        verificationMessage.hidden = true;

        verificationMessage.className =
            'verification-message';

    }


    // ==========================================
    // CHECK VERIFICATION CHECKLIST
    // ==========================================

    function isChecklistComplete() {

        return checklist.length === 3 &&
            Array.from(checklist).every(function (item) {

                return item.checked;

            });

    }


    // ==========================================
    // UPDATE APPROVE BUTTON
    // ==========================================

    function updateApproveButton() {

        if (!approveBtn) {

            return;

        }

        const isEligible =
            approveBtn.dataset.eligible === '1';

        const hasSelectedVehicle =
            vehicleId &&
            Number.isInteger(Number(vehicleId.value)) &&
            Number(vehicleId.value) > 0;

        approveBtn.disabled =

            isProcessing ||

            !isEligible ||

            !hasSelectedVehicle ||

            !isChecklistComplete();

    }


    // ==========================================
    // PROCESSING STATE
    // ==========================================

    function setProcessing(processing) {

        isProcessing = processing;

        if (rejectBtn) {

            rejectBtn.disabled = processing;

        }

        if (revokeBtn) {

            revokeBtn.disabled = processing;

        }

        if (vehicleId) {

            vehicleId.disabled = processing;

        }

        if (adminRemarks) {

            adminRemarks.disabled = processing;

        }

        checklist.forEach(function (item) {

            item.disabled = processing;

        });

        cancelBtn.disabled = processing;

        confirmBtn.disabled = processing;

        updateApproveButton();

    }


    // ==========================================
    // CHECKLIST CHANGE EVENTS
    // ==========================================

    checklist.forEach(function (item) {

        item.addEventListener('change', function () {

            clearMessage();

            updateApproveButton();

        });

    });


    // ==========================================
    // VEHICLE SELECTION
    // ==========================================

    if (vehicleId) {

        vehicleId.addEventListener('change', function () {

            // Require the admin to confirm vehicle
            // information again after changing selection.

            if (checklist[1]) {

                checklist[1].checked = false;

            }

            if (checklist[2]) {

                checklist[2].checked = false;

            }

            clearMessage();

            updateApproveButton();

        });

    }


    // ==========================================
    // VALIDATE ADMIN REMARKS
    // ==========================================

    function getRemarks() {

        return adminRemarks
            ? adminRemarks.value.trim()
            : '';

    }


    // ==========================================
    // VALIDATE ACTION
    // ==========================================

    function validateAction(action) {

        const id = Number(verificationId.value);

        if (!Number.isInteger(id) || id < 1) {

            showMessage(
                'Invalid verification ID.',
                'error'
            );

            return false;

        }

        if (!csrfToken) {

            showMessage(
                'Security token is missing. Please refresh the page.',
                'error'
            );

            return false;

        }

        const remarks = getRemarks();

        const remarksSize =
            new TextEncoder().encode(remarks).length;

        if (remarksSize > 1000) {

            showMessage(
                'Administrator remarks must not exceed 1000 bytes.',
                'error'
            );

            return false;

        }


        // APPROVAL VALIDATION

        if (action === 'approve') {

            if (
                !approveBtn ||
                approveBtn.dataset.eligible !== '1'
            ) {

                showMessage(
                    'This application is not eligible for approval.',
                    'error'
                );

                return false;

            }

            if (
                !vehicleId ||
                !Number.isInteger(Number(vehicleId.value)) ||
                Number(vehicleId.value) < 1
            ) {

                showMessage(
                    'Please select a registered vehicle.',
                    'error'
                );

                vehicleId?.focus();

                return false;

            }

            if (!isChecklistComplete()) {

                showMessage(
                    'Complete all verification checklist items.',
                    'error'
                );

                return false;

            }

        }


        // REJECTION AND REVOCATION VALIDATION

        if (
            action === 'reject' ||
            action === 'revoke'
        ) {

            if (remarks === '') {

                showMessage(
                    'Please provide a reason before continuing.',
                    'error'
                );

                adminRemarks?.focus();

                return false;

            }

        }

        return true;

    }


    // ==========================================
    // BUILD REQUEST PAYLOAD
    // ==========================================

    function buildPayload(action) {

        const payload = {

            csrf_token: csrfToken,

            verification_id:
                Number(verificationId.value),

            action: action,

            admin_remarks: getRemarks()

        };

        if (action === 'approve') {

            payload.vehicle_id =
                Number(vehicleId.value);

            payload.checklist = {

                license_verified:
                    checklist[0]?.checked === true,

                vehicle_verified:
                    checklist[1]?.checked === true,

                authorization_verified:
                    checklist[2]?.checked === true

            };

        }

        return payload;

    }


    // ==========================================
    // OPEN CONFIRMATION MODAL
    // ==========================================

    function openModal(action) {

        if (isProcessing || modal.open) {

            return;

        }

        clearMessage();

        if (!validateAction(action)) {

            return;

        }

        selectedAction = action;

        pendingPayload = buildPayload(action);

        modalIcon.className =
            'verification-modal-icon ' + action;

        confirmBtn.className =
            'modal-confirm-btn ' + action;


        // APPROVE MODAL

        if (action === 'approve') {

            modalIcon.innerHTML =
                '<i class="bi bi-shield-check"></i>';

            modalTitle.textContent =
                'Approve Application?';

            modalMessage.textContent =
                'Are you sure you want to approve this ' +
                'driver application? The driver will be ' +
                'authorized to operate the selected vehicle.';

            confirmBtn.textContent =
                'Approve';

        }


        // REJECT MODAL

        else if (action === 'reject') {

            modalIcon.innerHTML =
                '<i class="bi bi-x-circle"></i>';

            modalTitle.textContent =
                'Reject Application?';

            modalMessage.textContent =
                'Are you sure you want to reject this ' +
                'driver application? The rejection reason ' +
                'will be recorded.';

            confirmBtn.textContent =
                'Reject';

        }


        // REVOKE MODAL

        else if (action === 'revoke') {

            modalIcon.innerHTML =
                '<i class="bi bi-shield-x"></i>';

            modalTitle.textContent =
                'Revoke Authorization?';

            modalMessage.textContent =
                'Are you sure you want to revoke this ' +
                'vehicle authorization? The driver will ' +
                'no longer be authorized to operate ' +
                'this vehicle through SAKAYTA.';

            confirmBtn.textContent =
                'Revoke';

        }

        modal.showModal();

        cancelBtn.focus();

    }


    // ==========================================
    // CLOSE CONFIRMATION MODAL
    // ==========================================

    function closeModal() {

        if (isProcessing) {

            return;

        }

        modal.close();

        selectedAction = null;

        pendingPayload = null;

    }


    // ==========================================
    // BUTTON EVENTS
    // ==========================================

    if (approveBtn) {

        approveBtn.addEventListener('click', function () {

            openModal('approve');

        });

    }

    if (rejectBtn) {

        rejectBtn.addEventListener('click', function () {

            openModal('reject');

        });

    }

    if (revokeBtn) {

        revokeBtn.addEventListener('click', function () {

            openModal('revoke');

        });

    }

    cancelBtn.addEventListener('click', closeModal);


    // ==========================================
    // PREVENT MODAL CLOSING WHILE PROCESSING
    // ==========================================

    modal.addEventListener('cancel', function (event) {

        if (isProcessing) {

            event.preventDefault();

        }

    });


    modal.addEventListener('close', function () {

        if (!isProcessing) {

            selectedAction = null;

            pendingPayload = null;

        }

    });


    // ==========================================
    // CLOSE MODAL WHEN CLICKING OUTSIDE
    // ==========================================

    modal.addEventListener('click', function (event) {

        if (event.target === modal && !isProcessing) {

            const rect = modal.getBoundingClientRect();

            const outside =

                event.clientX < rect.left ||

                event.clientX > rect.right ||

                event.clientY < rect.top ||

                event.clientY > rect.bottom;

            if (outside) {

                closeModal();

            }

        }

    });


    // ==========================================
    // SEND REST API REQUEST
    // ==========================================

    async function sendVerificationRequest(payload) {

        const controller = new AbortController();

        const timeout = setTimeout(function () {

            controller.abort();

        }, 15000);

        try {

            const response = await fetch(API_URL, {

                method: 'PATCH',

                credentials: 'same-origin',

                headers: {

                    'Content-Type': 'application/json',

                    'Accept': 'application/json'

                },

                body: JSON.stringify(payload),

                signal: controller.signal

            });

            let result;

            try {

                result = await response.json();

            } catch (error) {

                throw new Error(
                    'Invalid server response. Refresh the page ' +
                    'to check the application status.'
                );

            }

            if (!response.ok || result.success !== true) {

                throw new Error(

                    typeof result.message === 'string'
                        ? result.message
                        : 'Unable to process the application.'

                );

            }

            return result;

        } finally {

            clearTimeout(timeout);

        }

    }


    // ==========================================
    // CONFIRM VERIFICATION ACTION
    // ==========================================

    confirmBtn.addEventListener('click', async function () {

        if (
            isProcessing ||
            !selectedAction ||
            !pendingPayload
        ) {

            return;

        }

        const payload = pendingPayload;

        const originalButtonText =
            confirmBtn.textContent;

        setProcessing(true);

        confirmBtn.textContent = 'Processing...';

        let succeeded = false;

        try {

            const result =
                await sendVerificationRequest(payload);

            succeeded = true;

            modal.close();

            showMessage(

                result.message ||
                'Verification updated successfully.',

                'success'

            );

            selectedAction = null;

            pendingPayload = null;


            // RELOAD APPLICATION DETAILS

            setTimeout(function () {

                window.location.reload();

            }, 1200);

        } catch (error) {

            setProcessing(false);

            closeModal();

            if (error.name === 'AbortError') {

                showMessage(

                    'The request timed out. Please refresh ' +
                    'the page to check whether the action ' +
                    'was completed before trying again.',

                    'error'

                );

            } else {

                showMessage(

                    error.message ||
                    'Something went wrong. Please try again.',

                    'error'

                );

            }

        } finally {

            if (!succeeded) {

                setProcessing(false);

                confirmBtn.textContent =
                    originalButtonText;

            }

        }

    });


    // ==========================================
    // INITIAL BUTTON STATE
    // ==========================================

    updateApproveButton();

});
