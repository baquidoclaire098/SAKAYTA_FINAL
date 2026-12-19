
document.addEventListener('DOMContentLoaded', function () {

    // ==========================================
    // ELEMENTS
    // ==========================================

    const $ = id => document.getElementById(id);

    const detailModal = $('userDetailModal');
    const statusModal = $('userStatusModal');
    const deleteModal = $('userDeleteModal');
    const deleteSuccessModal = $('userDeleteSuccessModal');

    const statusForm = $('userStatusForm');
    const deleteForm = $('userDeleteForm');

    const csrf = document.querySelector(
        'meta[name="csrf-token"]'
    )?.content || '';

    if (
        !detailModal ||
        !statusModal ||
        !deleteModal ||
        !deleteSuccessModal ||
        !statusForm ||
        !deleteForm
    ) {
        console.error('User Management modal elements are missing.');
        return;
    }

    let users = [];
    let busy = false;
    let loading = false;


    // ==========================================
    // REST API REQUEST
    // ==========================================

    async function api(method = 'GET', data = null, query = '') {

        const controller = new AbortController();

        const timeout = setTimeout(
            () => controller.abort(),
            15000
        );

        try {

            const response = await fetch(
                '../api/users.php' + query,
                {
                    method: method,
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

            const result = await response.json();

            if (!response.ok || result.success !== true) {

                throw new Error(
                    result.message || 'Request failed.'
                );

            }

            return result;

        } catch (error) {

            if (error.name === 'AbortError') {

                throw new Error(
                    'Request timed out. Refresh the page to check the current account status.'
                );

            }

            throw error;

        } finally {

            clearTimeout(timeout);

        }

    }


    // ==========================================
    // SHOW RESPONSE MESSAGE
    // ==========================================

    function showMessage(text, type = 'error') {

        const element = $('userMessage');

        if (!element) {
            return;
        }

        element.textContent = text;
        element.className = type;
        element.hidden = false;

    }


    // ==========================================
    // SHOW DELETE SUCCESS INTERFACE
    // ==========================================

    function showDeleteSuccess(userName) {

        $('deleteSuccessText').textContent =
            userName +
            ' has been permanently deleted from the system.';

        deleteSuccessModal.showModal();

    }


    // ==========================================
    // FORMAT DATE
    // ==========================================

    function formatDate(value) {

        if (!value) {
            return 'N/A';
        }

        const date = new Date(
            String(value).replace(' ', 'T')
        );

        if (Number.isNaN(date.getTime())) {
            return String(value);
        }

        return date.toLocaleDateString('en-PH', {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        });

    }


    // ==========================================
    // UPDATE STATISTICS
    // ==========================================

    function updateStats() {

        $('count-total').textContent = users.length;

        $('count-passenger').textContent = users.filter(
            user => user.role === 'passenger'
        ).length;

        $('count-driver').textContent = users.filter(
            user => user.role === 'driver'
        ).length;

        $('count-active').textContent = users.filter(
            user => user.account_status === 'active'
        ).length;

        if ($('count-pending')) {

            $('count-pending').textContent = users.filter(
                user => user.account_status === 'pending'
            ).length;

        }

        if ($('count-inactive')) {

            $('count-inactive').textContent = users.filter(
                user => user.account_status === 'inactive'
            ).length;

        }

    }


    // ==========================================
    // CREATE TABLE CELL
    // ==========================================

    function cell(value) {

        const td = document.createElement('td');

        td.textContent = value ?? 'N/A';

        return td;

    }


    // ==========================================
    // CREATE ACTION BUTTON
    // ==========================================

    function actionButton(
        label,
        icon,
        callback,
        className = ''
    ) {

        const button = document.createElement('button');

        button.type = 'button';

        button.className =
            'user-icon-btn ' + className;

        button.title = label;

        button.setAttribute('aria-label', label);

        const i = document.createElement('i');

        i.className = 'bi bi-' + icon;

        button.append(i);

        button.addEventListener('click', callback);

        return button;

    }


    // ==========================================
    // RENDER USERS
    // ==========================================

    function render() {

        updateStats();

        const search = $('searchUser')
            .value.trim().toLowerCase();

        const role = $('roleFilter').value;

        const status = $('statusFilter').value;

        const filtered = users.filter(function (user) {

            const matchesSearch = [
                user.full_name,
                user.email,
                user.phone_number
            ].some(function (value) {

                return String(value ?? '')
                    .toLowerCase()
                    .includes(search);

            });

            return matchesSearch &&
                (!role || user.role === role) &&
                (!status || user.account_status === status);

        });

        $('userRows').replaceChildren();

        $('userEmpty').hidden = filtered.length > 0;

        $('userEmptyText').textContent = users.length
            ? 'No matching users found.'
            : 'No registered users yet.';

        $('userCount').textContent =
            'Showing ' + filtered.length +
            ' of ' + users.length + ' users';


        for (const user of filtered) {

            const tr = document.createElement('tr');

            // USER ID

            tr.append(
                cell(
                    '#USR-' +
                    String(user.user_id).padStart(5, '0')
                )
            );


            // USER INFORMATION

            const personCell = document.createElement('td');

            const person = document.createElement('div');
            person.className = 'user-table-person';

            const avatar = document.createElement('div');
            avatar.className = 'user-table-avatar';

            const icon = document.createElement('i');
            icon.className = 'bi bi-person-fill';

            avatar.append(icon);

            const info = document.createElement('div');
            info.className = 'user-table-info';

            const name = document.createElement('strong');
            name.textContent = user.full_name;

            const email = document.createElement('small');
            email.textContent = user.email;

            info.append(name, email);
            person.append(avatar, info);
            personCell.append(person);

            tr.append(personCell);


            // PHONE NUMBER

            tr.append(
                cell(user.phone_number || 'N/A')
            );


            // ROLE

            const roleCell = document.createElement('td');

            const roleBadge = document.createElement('span');

            roleBadge.className =
                'user-role ' + user.role;

            roleBadge.textContent = user.role;

            roleCell.append(roleBadge);
            tr.append(roleCell);


            // DATE REGISTERED

            tr.append(
                cell(formatDate(user.created_at))
            );


            // ACCOUNT STATUS

            const statusCell = document.createElement('td');

            const statusBadge = document.createElement('span');

            statusBadge.className =
                'admin-status ' + user.account_status;

            statusBadge.textContent = user.account_status;

            statusCell.append(statusBadge);
            tr.append(statusCell);


            // ACTIONS

            const actions = document.createElement('td');

            actions.append(
                actionButton(
                    'View user details',
                    'eye',
                    () => viewUser(user)
                )
            );


            // PENDING DRIVER

            if (
                user.role === 'driver' &&
                user.account_status === 'pending'
            ) {

                const verify = document.createElement('a');

                verify.href = 'driver_verification.php';
                verify.className = 'user-icon-btn verify';
                verify.title = 'Driver Verification';

                verify.setAttribute(
                    'aria-label',
                    'Open Driver Verification'
                );

                const verifyIcon = document.createElement('i');

                verifyIcon.className = 'bi bi-shield-check';

                verify.append(verifyIcon);
                actions.append(verify);

            }

            // ACTIVE ACCOUNT

            else if (user.account_status === 'active') {

                actions.append(
                    actionButton(
                        'Deactivate account',
                        'person-x',
                        () => openStatus(user, 'inactive'),
                        'deactivate'
                    )
                );

            }

            // INACTIVE OR PENDING PASSENGER

            else {

                actions.append(
                    actionButton(
                        'Activate account',
                        'person-check',
                        () => openStatus(user, 'active'),
                        'activate'
                    )
                );

            }


            // DELETE USER BUTTON

            actions.append(
                actionButton(
                    'Delete user permanently',
                    'trash3',
                    () => openDelete(user),
                    'delete'
                )
            );

            tr.append(actions);

            $('userRows').append(tr);

        }

    }


    // ==========================================
    // LOAD USERS
    // ==========================================

    async function loadUsers() {

        if (loading) {
            return;
        }

        loading = true;

        $('refreshUsers').disabled = true;

        try {

            const result = await api();

            users = result.data.users;

            render();

        } catch (error) {

            showMessage(error.message);

            $('userEmpty').hidden = false;

            $('userEmptyText').textContent =
                'Unable to load users.';

        } finally {

            loading = false;

            $('refreshUsers').disabled = false;

        }

    }


    // ==========================================
    // CREATE DETAIL GRID
    // ==========================================

    function detailGrid(fields) {

        const grid = document.createElement('div');

        grid.className = 'user-detail-grid';

        for (const [label, value] of fields) {

            const item = document.createElement('div');

            item.className = 'user-detail-item';

            const span = document.createElement('span');
            span.textContent = label;

            const strong = document.createElement('strong');
            strong.textContent = value || 'N/A';

            item.append(span, strong);

            grid.append(item);

        }

        return grid;

    }


    // ==========================================
    // VIEW USER DETAILS
    // ==========================================

    async function viewUser(user) {

        if (busy || loading) {
            return;
        }

        busy = true;

        try {

            const result = await api(
                'GET',
                null,
                '?id=' + encodeURIComponent(user.user_id)
            );

            const data = result.data;

            const record = data.user;

            const fields = [
                ['Full Name', record.full_name],
                ['Email Address', record.email],
                ['Phone Number', record.phone_number],
                ['Role', record.role],
                ['Account Status', record.account_status],
                ['Date Registered', formatDate(record.created_at)]
            ];

            if (data.passenger) {

                fields.push([
                    'Address',
                    data.passenger.address
                ]);

            }

            $('userDetails').replaceChildren(
                detailGrid(fields)
            );

            $('driverDetails').hidden =
                record.role !== 'driver';

            $('driverInformation').replaceChildren();

            $('driverAuthorizations').replaceChildren();


            if (data.driver) {

                $('driverInformation').append(
                    detailGrid([
                        [
                            'License Number',
                            data.driver.license_number
                        ],
                        [
                            'License Expiry',
                            formatDate(data.driver.license_expiry)
                        ],
                        [
                            'Availability',
                            data.driver.availability_status
                        ]
                    ])
                );

            } else if (record.role === 'driver') {

                $('driverInformation').textContent =
                    'Driver profile unavailable.';

            }


            // DRIVER AUTHORIZATIONS

            for (const authorization of data.authorizations) {

                const card = document.createElement('div');

                card.className = 'authorization-card';

                const title = document.createElement('strong');

                title.textContent =
                    authorization.vehicle_name ||
                    authorization.submitted_vehicle_type;

                const plate = document.createElement('p');

                plate.textContent =
                    'Plate Number: ' +
                    authorization.submitted_plate_number;

                const operator = document.createElement('p');

                operator.textContent =
                    'Operator: ' +
                    authorization.submitted_operator;

                const status = document.createElement('span');

                status.className =
                    'admin-status ' +
                    authorization.verification_status;

                status.textContent =
                    authorization.verification_status;

                const linkContainer =
                    document.createElement('div');

                const link = document.createElement('a');

                link.href =
                    'view_verification.php?id=' +
                    encodeURIComponent(
                        authorization.verification_id
                    );

                link.textContent = 'View Verification';

                linkContainer.append(link);

                card.append(
                    title,
                    plate,
                    operator,
                    status,
                    linkContainer
                );

                $('driverAuthorizations').append(card);

            }

            if (!data.authorizations.length) {

                $('driverAuthorizations').textContent =
                    'No verification records available.';

            }

            detailModal.showModal();

        } catch (error) {

            showMessage(error.message);

        } finally {

            busy = false;

        }

    }


    // ==========================================
    // OPEN ACCOUNT STATUS MODAL
    // ==========================================

    function openStatus(user, status) {

        if (busy || loading) {
            return;
        }

        statusForm.reset();

        $('statusError').hidden = true;

        statusForm.elements.user_id.value =
            user.user_id;

        statusForm.elements.account_status.value =
            status;

        const activating = status === 'active';

        $('statusModalTitle').textContent = activating
            ? 'Activate Account?'
            : 'Deactivate Account?';

        $('statusModalText').textContent = activating
            ? 'Restore account access for ' + user.full_name + '?'
            : 'Restrict account access for ' +
                user.full_name +
                '? Existing records will be retained.';

        $('confirmStatus').textContent = activating
            ? 'Activate'
            : 'Deactivate';

        $('confirmStatus').classList.toggle(
            'danger',
            !activating
        );

        statusModal.showModal();

    }


    // ==========================================
    // UPDATE ACCOUNT STATUS
    // ==========================================

    statusForm.addEventListener('submit', async function (event) {

        event.preventDefault();

        if (busy) {
            return;
        }

        const data = Object.fromEntries(
            new FormData(statusForm)
        );

        data.reason = String(data.reason || '').trim();

        if (
            !data.reason ||
            new TextEncoder().encode(data.reason).length > 500
        ) {

            $('statusError').textContent =
                'Provide a reason of up to 500 bytes.';

            $('statusError').hidden = false;

            return;

        }

        busy = true;

        const originalText = $('confirmStatus').textContent;

        $('confirmStatus').disabled = true;
        $('cancelStatus').disabled = true;

        $('confirmStatus').textContent = 'Processing...';

        $('statusError').hidden = true;

        try {

            const result = await api('PATCH', data);

            statusModal.close();

            showMessage(result.message, 'success');

            await loadUsers();

        } catch (error) {

            $('statusError').textContent = error.message;

            $('statusError').hidden = false;

        } finally {

            busy = false;

            $('confirmStatus').disabled = false;
            $('cancelStatus').disabled = false;

            $('confirmStatus').textContent = originalText;

        }

    });


    // ==========================================
    // OPEN DELETE USER MODAL
    // ==========================================

    function openDelete(user) {

        if (busy || loading) {
            return;
        }

        deleteForm.reset();

        $('deleteError').hidden = true;

        deleteForm.elements.user_id.value =
            user.user_id;

        $('deleteModalTitle').textContent =
            'Permanently Delete User?';

        $('confirmDelete').textContent =
            'Delete Permanently';

        $('confirmDelete').classList.add('danger');

        deleteModal.showModal();

    }


    // ==========================================
    // PERMANENTLY DELETE USER
    // ==========================================

    deleteForm.addEventListener('submit', async function (event) {

        event.preventDefault();

        if (busy) {
            return;
        }

        const data = Object.fromEntries(
            new FormData(deleteForm)
        );

        data.reason = String(data.reason || '').trim();

        if (
            !data.reason ||
            new TextEncoder().encode(data.reason).length > 500
        ) {

            $('deleteError').textContent =
                'Provide a deletion reason of up to 500 bytes.';

            $('deleteError').hidden = false;

            return;

        }

        // NO BROWSER CONFIRMATION POPUP
        // CUSTOM DELETE MODAL IS THE CONFIRMATION.

        busy = true;

        const originalText = $('confirmDelete').textContent;

        $('confirmDelete').disabled = true;
        $('cancelDelete').disabled = true;

        $('confirmDelete').textContent = 'Deleting...';

        $('deleteError').hidden = true;

        try {

            const result = await api('DELETE', data);

            const deletedUser = users.find(
                user => String(user.user_id) === String(data.user_id)
            );

            const deletedUserName = deletedUser
                ? deletedUser.full_name
                : 'The selected user';

            deleteModal.close();

            showDeleteSuccess(deletedUserName);

        } catch (error) {

            $('deleteError').textContent = error.message;

            $('deleteError').hidden = false;

        } finally {

            busy = false;

            $('confirmDelete').disabled = false;
            $('cancelDelete').disabled = false;

            $('confirmDelete').textContent = originalText;

        }

    });


    // ==========================================
    // MODAL EVENTS
    // ==========================================

    $('closeUserDetails').addEventListener('click', function () {
        detailModal.close();
    });

    $('closeDetailBtn').addEventListener('click', function () {
        detailModal.close();
    });

    $('cancelStatus').addEventListener('click', function () {

        if (!busy) {
            statusModal.close();
        }

    });

    $('cancelDelete').addEventListener('click', function () {

        if (!busy) {
            deleteModal.close();
        }

    });

    statusModal.addEventListener('cancel', function (event) {

        if (busy) {
            event.preventDefault();
        }

    });

    deleteModal.addEventListener('cancel', function (event) {

        if (busy) {
            event.preventDefault();
        }

    });


    // ==========================================
    // DELETE SUCCESS MODAL EVENTS
    // ==========================================

    $('doneDeleteSuccess').addEventListener('click', async function () {

        if (busy) {
            return;
        }

        deleteSuccessModal.close();

        await loadUsers();

    });

    deleteSuccessModal.addEventListener('cancel', function (event) {

        event.preventDefault();

    });


    // ==========================================
    // SEARCH AND FILTER EVENTS
    // ==========================================

    $('searchUser').addEventListener('input', render);

    $('roleFilter').addEventListener('change', render);

    $('statusFilter').addEventListener('change', render);

    $('refreshUsers').addEventListener('click', function () {

        if (!busy) {
            loadUsers();
        }

    });


    // ==========================================
    // INITIAL LOAD
    // ==========================================

    loadUsers();

});
