
document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    const API_URL = '../api/terminals.php';

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    ).content;

    const $ = id => document.getElementById(id);

    let terminals = [];
    let selectedTerminalId = null;

    let terminalMap = null;
    let terminalMarker = null;

    let detailMap = null;
    let detailMarker = null;

    let isSaving = false;
    let isDeleting = false;

    const terminalModal = $('terminalModal');
    const detailModal = $('terminalDetailModal');
    const deleteModal = $('terminalDeleteModal');

    const form = $('terminalForm');

    const latitudeInput = $('terminalLatitude');
    const longitudeInput = $('terminalLongitude');

    const destinationSelect = $('terminalDestination');


    // ==========================================
    // API REQUEST
    // ==========================================

    async function apiRequest(method = 'GET', data = null) {

        const options = {
            method: method,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json'
            }
        };

        if (data !== null) {

            options.headers['Content-Type'] =
                'application/json';

            options.body = JSON.stringify({
                ...data,
                csrf_token: csrfToken
            });

        }

        const response = await fetch(API_URL, options);

        let result;

        try {

            result = await response.json();

        } catch (error) {

            throw new Error(
                'Invalid server response. Please try again.'
            );

        }

        if (!response.ok || !result.success) {

            throw new Error(
                result.message || 'Unable to complete request.'
            );

        }

        return result;

    }


    // ==========================================
    // MESSAGE HANDLING
    // ==========================================

    function showMessage(message, type = 'success') {

        const element = $('terminalMessage');

        element.textContent = message;
        element.className = type;
        element.hidden = false;

    }

    function hideMessage() {

        $('terminalMessage').hidden = true;

    }

    function showError(id, message) {

        const element = $(id);

        element.textContent = message;
        element.hidden = false;

    }

    function hideError(id) {

        $(id).hidden = true;
        $(id).textContent = '';

    }


    // ==========================================
    // TYPE LABEL
    // ==========================================

    function typeLabel(type) {

        const labels = {
            bus: 'Bus',
            van: 'Van',
            both: 'Bus and Van'
        };

        return labels[type] || 'Unknown';

    }


    // ==========================================
    // LOAD TERMINALS
    // ==========================================

    async function loadTerminals() {

        $('refreshTerminals').disabled = true;

        try {

            const result = await apiRequest();

            if (!Array.isArray(result.data.terminals)) {

                throw new Error('Invalid terminal data.');

            }

            terminals = result.data.terminals;

            updateStatistics();

            renderTerminals();

        } catch (error) {

            showMessage(error.message, 'error');

            $('terminalRows').replaceChildren();

            $('terminalEmpty').hidden = false;

            $('terminalEmptyText').textContent =
                'Unable to load terminals. Please refresh.';

            $('totalTerminals').textContent = '—';
            $('activeTerminals').textContent = '—';
            $('inactiveTerminals').textContent = '—';

            $('terminalCount').textContent = '';

            terminals = [];

        } finally {

            $('refreshTerminals').disabled = false;

        }

    }


    // ==========================================
    // UPDATE STATISTICS
    // ==========================================

    function updateStatistics() {

        const total = terminals.length;

        const active = terminals.filter(
            terminal => Number(terminal.is_active) === 1
        ).length;

        $('totalTerminals').textContent = total;

        $('activeTerminals').textContent = active;

        $('inactiveTerminals').textContent =
            total - active;

    }


    // ==========================================
    // CREATE TABLE CELL
    // ==========================================

    function createCell(value, className = '') {

        const cell = document.createElement('td');

        cell.textContent = value ?? '—';

        if (className) {

            cell.className = className;

        }

        return cell;

    }


    // ==========================================
    // CREATE ACTION BUTTON
    // ==========================================

    function createActionButton(
        action,
        icon,
        title,
        terminalId
    ) {

        const button = document.createElement('button');

        button.type = 'button';

        button.className =
            'terminal-action-btn ' + action;

        button.title = title;

        button.setAttribute('aria-label', title);

        button.dataset.action = action;

        button.dataset.id = terminalId;

        const iconElement = document.createElement('i');

        iconElement.className = 'bi ' + icon;

        button.appendChild(iconElement);

        return button;

    }


    // ==========================================
    // SEARCH AND FILTER
    // ==========================================

    function renderTerminals() {

        const search = $('searchTerminal')
            .value.trim().toLowerCase();

        const type = $('terminalTypeFilter').value;

        const status = $('terminalStatusFilter').value;

        const filtered = terminals.filter(terminal => {

            const searchableText = [

                terminal.terminal_name,
                terminal.destination_name,
                terminal.municipality,
                terminal.terminal_address

            ].join(' ').toLowerCase();

            const matchesSearch =
                searchableText.includes(search);

            const matchesType =
                type === '' ||
                terminal.terminal_type === type ||
                (
                    type !== 'both' &&
                    terminal.terminal_type === 'both'
                );

            const matchesStatus =
                status === '' ||
                String(terminal.is_active) === status;

            return matchesSearch &&
                matchesType &&
                matchesStatus;

        });

        const rows = $('terminalRows');

        rows.replaceChildren();

        $('terminalEmpty').hidden =
            filtered.length !== 0;

        $('terminalEmptyText').textContent =
            terminals.length === 0
                ? 'No terminals registered yet.'
                : 'No matching terminals found.';

        $('terminalCount').textContent =
            `Showing ${filtered.length} of ${terminals.length} terminals`;

        filtered.forEach(terminal => {

            const row = document.createElement('tr');

            row.appendChild(
                createCell(
                    'TRM-' +
                    String(terminal.terminal_id)
                        .padStart(4, '0')
                )
            );

            row.appendChild(
                createCell(
                    terminal.terminal_name,
                    'terminal-name'
                )
            );

            row.appendChild(
                createCell(
                    terminal.municipality ||
                    terminal.destination_name
                )
            );

            row.appendChild(
                createCell(
                    terminal.terminal_address,
                    'terminal-address'
                )
            );


            // TERMINAL TYPE

            const typeCell = document.createElement('td');

            const typeBadge = document.createElement('span');

            const validType = ['bus', 'van', 'both']
                .includes(terminal.terminal_type)
                    ? terminal.terminal_type
                    : '';

            typeBadge.className =
                'terminal-type ' + validType;

            typeBadge.textContent =
                typeLabel(terminal.terminal_type);

            typeCell.appendChild(typeBadge);

            row.appendChild(typeCell);


            // TERMINAL STATUS

            const statusCell =
                document.createElement('td');

            const statusBadge =
                document.createElement('span');

            const active =
                Number(terminal.is_active) === 1;

            statusBadge.className =
                'terminal-status ' +
                (active ? 'active' : 'inactive');

            statusBadge.textContent =
                active ? 'Active' : 'Inactive';

            statusCell.appendChild(statusBadge);

            row.appendChild(statusCell);


            // ACTION BUTTONS

            const actionCell =
                document.createElement('td');

            const actions =
                document.createElement('div');

            actions.className = 'terminal-row-actions';

            actions.appendChild(
                createActionButton(
                    'view',
                    'bi-eye',
                    'View terminal details',
                    terminal.terminal_id
                )
            );

            actions.appendChild(
                createActionButton(
                    'edit',
                    'bi-pencil-square',
                    'Edit terminal',
                    terminal.terminal_id
                )
            );

            actions.appendChild(
                createActionButton(
                    'delete',
                    'bi-trash',
                    'Delete terminal',
                    terminal.terminal_id
                )
            );

            actionCell.appendChild(actions);

            row.appendChild(actionCell);

            rows.appendChild(row);

        });

    }


    // ==========================================
    // COORDINATE VALIDATION
    // ==========================================

    function validCoordinates(latitude, longitude) {

        if (
            latitude === null ||
            longitude === null ||
            String(latitude).trim() === '' ||
            String(longitude).trim() === ''
        ) {

            return false;

        }

        const lat = Number(latitude);
        const lng = Number(longitude);

        return Number.isFinite(lat) &&
            Number.isFinite(lng) &&
            lat >= -90 &&
            lat <= 90 &&
            lng >= -180 &&
            lng <= 180;

    }


    // ==========================================
    // INITIALIZE TERMINAL MAP
    // ==========================================

    function initializeMap() {

        if (typeof L === 'undefined') {

            showError(
                'terminalFormError',
                'Map unavailable. Enter the exact coordinates manually.'
            );

            return;

        }

        if (!terminalMap) {

            terminalMap = L.map('terminalMap')
                .setView([7.10, 126.30], 9);

            L.tileLayer(
                'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                {
                    maxZoom: 19,
                    attribution:
                        '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                }
            ).addTo(terminalMap);

            terminalMap.on('click', function (event) {

                setTerminalMarker(
                    event.latlng.lat,
                    event.latlng.lng,
                    true
                );

            });

        }

        setTimeout(function () {

            terminalMap.invalidateSize();

        }, 150);

    }


    // ==========================================
    // SET TERMINAL MARKER
    // ==========================================

    function setTerminalMarker(
        latitude,
        longitude,
        updateInputs = true
    ) {

        if (!validCoordinates(latitude, longitude)) {

            return;

        }

        const lat = Number(latitude);
        const lng = Number(longitude);

        if (updateInputs) {

            latitudeInput.value = lat.toFixed(7);

            longitudeInput.value = lng.toFixed(7);

        }

        if (!terminalMap) {

            return;

        }

        if (!terminalMarker) {

            terminalMarker = L.marker(
                [lat, lng],
                { draggable: true }
            ).addTo(terminalMap);

            terminalMarker.on('dragend', function () {

                const position =
                    terminalMarker.getLatLng();

                latitudeInput.value =
                    position.lat.toFixed(7);

                longitudeInput.value =
                    position.lng.toFixed(7);

            });

        } else {

            terminalMarker.setLatLng([lat, lng]);

        }

    }


    // ==========================================
    // CLEAR MAP MARKER
    // ==========================================

    function clearTerminalMarker() {

        if (terminalMap && terminalMarker) {

            terminalMap.removeLayer(terminalMarker);

            terminalMarker = null;

        }

    }


    // ==========================================
    // DESTINATION CHANGE
    // ==========================================

    destinationSelect.addEventListener(
        'change',
        function () {

            const option =
                destinationSelect.selectedOptions[0];

            if (!option) {

                return;

            }

            latitudeInput.value = '';

            longitudeInput.value = '';

            clearTerminalMarker();

            const lat = option.dataset.latitude;

            const lng = option.dataset.longitude;

            if (
                terminalMap &&
                validCoordinates(lat, lng)
            ) {

                terminalMap.setView(
                    [Number(lat), Number(lng)],
                    14
                );

            }

        }
    );


    // ==========================================
    // MANUAL COORDINATE INPUT
    // ==========================================

    function updateMapFromInputs() {

        const lat = latitudeInput.value;

        const lng = longitudeInput.value;

        if (!validCoordinates(lat, lng)) {

            clearTerminalMarker();

            return;

        }

        setTerminalMarker(lat, lng, false);

        if (terminalMap) {

            terminalMap.setView(
                [Number(lat), Number(lng)],
                16
            );

        }

    }

    latitudeInput.addEventListener(
        'change',
        updateMapFromInputs
    );

    longitudeInput.addEventListener(
        'change',
        updateMapFromInputs
    );


    // ==========================================
    // ADD TERMINAL MODAL
    // ==========================================

    function openAddModal() {

        form.reset();

        form.elements.terminal_id.value = '';

        form.elements.is_active.value = '1';

        $('terminalTitle').textContent =
            'Add Terminal';

        hideError('terminalFormError');

        terminalModal.showModal();

        initializeMap();

        clearTerminalMarker();

        if (terminalMap) {

            terminalMap.setView(
                [7.10, 126.30],
                9
            );

        }

    }


    // ==========================================
    // EDIT TERMINAL MODAL
    // ==========================================

    function openEditModal(terminal) {

        form.reset();

        hideError('terminalFormError');

        const destinationId =
            String(terminal.destination_id);

        const destinationExists =
            Array.from(destinationSelect.options)
                .some(option =>
                    option.value === destinationId
                );

        if (!destinationExists) {

            showMessage(
                'This terminal belongs to an inactive destination. Reactivate the destination before editing.',
                'error'
            );

            return;

        }

        $('terminalTitle').textContent =
            'Edit Terminal';

        form.elements.terminal_id.value =
            terminal.terminal_id;

        form.elements.terminal_name.value =
            terminal.terminal_name;

        form.elements.destination_id.value =
            terminal.destination_id;

        form.elements.terminal_type.value =
            terminal.terminal_type;

        form.elements.terminal_address.value =
            terminal.terminal_address;

        form.elements.latitude.value =
            terminal.latitude;

        form.elements.longitude.value =
            terminal.longitude;

        form.elements.terminal_description.value =
            terminal.terminal_description || '';

        form.elements.is_active.value =
            String(terminal.is_active);

        terminalModal.showModal();

        initializeMap();

        clearTerminalMarker();

        updateMapFromInputs();

    }


    // ==========================================
    // SAVE TERMINAL
    // ==========================================

    form.addEventListener('submit', async function (event) {

        event.preventDefault();

        if (isSaving) {

            return;

        }

        hideError('terminalFormError');

        const formData = new FormData(form);

        const terminalId = formData.get('terminal_id');

        const data = {

            terminal_name:
                formData.get('terminal_name').trim(),

            destination_id:
                Number(formData.get('destination_id')),

            terminal_type:
                formData.get('terminal_type'),

            terminal_address:
                formData.get('terminal_address').trim(),

            latitude:
                formData.get('latitude'),

            longitude:
                formData.get('longitude'),

            terminal_description:
                formData.get('terminal_description').trim(),

            is_active:
                Number(formData.get('is_active'))

        };

        if (
            !data.terminal_name ||
            !data.destination_id ||
            !data.terminal_address ||
            !['bus', 'van', 'both']
                .includes(data.terminal_type)
        ) {

            showError(
                'terminalFormError',
                'Please complete all required fields.'
            );

            return;

        }

        if (!validCoordinates(
            data.latitude,
            data.longitude
        )) {

            showError(
                'terminalFormError',
                'Please select valid terminal coordinates.'
            );

            return;

        }

        data.latitude = Number(data.latitude);

        data.longitude = Number(data.longitude);

        if (terminalId) {

            data.terminal_id = Number(terminalId);

        }

        const method = terminalId ? 'PATCH' : 'POST';

        isSaving = true;

        $('saveTerminal').disabled = true;

        $('cancelTerminal').disabled = true;

        $('closeTerminalModal').disabled = true;

        $('saveTerminal').textContent = 'Saving...';

        try {

            const result = await apiRequest(
                method,
                data
            );

            terminalModal.close();

            showMessage(
                result.message || 'Terminal saved successfully.'
            );

            await loadTerminals();

        } catch (error) {

            showError(
                'terminalFormError',
                error.message
            );

        } finally {

            isSaving = false;

            $('saveTerminal').disabled = false;

            $('cancelTerminal').disabled = false;

            $('closeTerminalModal').disabled = false;

            $('saveTerminal').textContent =
                'Save Terminal';

        }

    });


    // ==========================================
    // VIEW TERMINAL DETAILS
    // ==========================================

    function openDetailsModal(terminal) {

        const details = $('terminalDetails');

        details.replaceChildren();

        const grid = document.createElement('div');

        grid.className = 'terminal-detail-grid';

        const fields = [

            [
                'Terminal ID',
                'TRM-' + String(terminal.terminal_id)
                    .padStart(4, '0')
            ],

            [
                'Terminal Name',
                terminal.terminal_name
            ],

            [
                'Municipality / City',
                terminal.municipality ||
                terminal.destination_name
            ],

            [
                'Terminal Type',
                typeLabel(terminal.terminal_type)
            ],

            [
                'Terminal Address',
                terminal.terminal_address,
                true
            ],

            [
                'Latitude',
                terminal.latitude
            ],

            [
                'Longitude',
                terminal.longitude
            ],

            [
                'Status',
                Number(terminal.is_active) === 1
                    ? 'Active'
                    : 'Inactive'
            ],

            [
                'Description',
                terminal.terminal_description ||
                'No additional information.',
                true
            ]

        ];

        fields.forEach(field => {

            const item = document.createElement('div');

            item.className =
                'terminal-detail-item' +
                (field[2] ? ' full-width' : '');

            const label = document.createElement('span');

            label.textContent = field[0];

            const value = document.createElement('strong');

            value.textContent = field[1] ?? '—';

            item.append(label, value);

            grid.appendChild(item);

        });

        details.appendChild(grid);

        detailModal.showModal();

        initializeDetailMap(terminal);

    }


    // ==========================================
    // VIEW TERMINAL MAP
    // ==========================================

    function initializeDetailMap(terminal) {

        const mapContainer = $('terminalDetailMap');

        if (
            typeof L === 'undefined' ||
            !validCoordinates(
                terminal.latitude,
                terminal.longitude
            )
        ) {

            mapContainer.hidden = true;

            return;

        }

        mapContainer.hidden = false;

        const lat = Number(terminal.latitude);

        const lng = Number(terminal.longitude);

        if (!detailMap) {

            detailMap = L.map('terminalDetailMap')
                .setView([lat, lng], 16);

            L.tileLayer(
                'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                {
                    maxZoom: 19,
                    attribution:
                        '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                }
            ).addTo(detailMap);

        }

        if (detailMarker) {

            detailMap.removeLayer(detailMarker);

        }

        const popup = document.createElement('div');

        const name = document.createElement('strong');

        name.textContent = terminal.terminal_name;

        const address = document.createElement('p');

        address.textContent = terminal.terminal_address;

        popup.append(name, address);

        detailMarker = L.marker([lat, lng])
            .addTo(detailMap)
            .bindPopup(popup);

        setTimeout(function () {

            detailMap.invalidateSize();

            detailMap.setView([lat, lng], 16);

            detailMarker.openPopup();

        }, 150);

    }


    // ==========================================
    // DELETE CONFIRMATION
    // ==========================================

    function openDeleteModal(terminal) {

        selectedTerminalId =
            Number(terminal.terminal_id);

        hideError('terminalDeleteError');

        $('terminalDeleteText').textContent =
            `Are you sure you want to delete "${terminal.terminal_name}"? This action cannot be undone.`;

        deleteModal.showModal();

    }


    // ==========================================
    // DELETE TERMINAL
    // ==========================================

    $('confirmDeleteTerminal').addEventListener(
        'click',
        async function () {

            if (!selectedTerminalId || isDeleting) {

                return;

            }

            isDeleting = true;

            hideError('terminalDeleteError');

            $('confirmDeleteTerminal').disabled = true;

            $('cancelDeleteTerminal').disabled = true;

            $('confirmDeleteTerminal').textContent =
                'Deleting...';

            try {

                const result = await apiRequest(
                    'DELETE',
                    {
                        terminal_id: selectedTerminalId
                    }
                );

                deleteModal.close();

                selectedTerminalId = null;

                showMessage(
                    result.message ||
                    'Terminal deleted successfully.'
                );

                await loadTerminals();

            } catch (error) {

                showError(
                    'terminalDeleteError',
                    error.message
                );

            } finally {

                isDeleting = false;

                $('confirmDeleteTerminal').disabled =
                    false;

                $('cancelDeleteTerminal').disabled =
                    false;

                $('confirmDeleteTerminal').textContent =
                    'Delete Terminal';

            }

        }
    );


    // ==========================================
    // TABLE ACTION EVENTS
    // ==========================================

    $('terminalRows').addEventListener(
        'click',
        function (event) {

            const button = event.target.closest(
                'button[data-action]'
            );

            if (!button) {

                return;

            }

            const terminal = terminals.find(
                item =>
                    Number(item.terminal_id) ===
                    Number(button.dataset.id)
            );

            if (!terminal) {

                return;

            }

            switch (button.dataset.action) {

                case 'view':

                    openDetailsModal(terminal);

                    break;

                case 'edit':

                    openEditModal(terminal);

                    break;

                case 'delete':

                    openDeleteModal(terminal);

                    break;

            }

        }
    );


    // ==========================================
    // BUTTON EVENTS
    // ==========================================

    $('addTerminal').addEventListener(
        'click',
        openAddModal
    );

    $('refreshTerminals').addEventListener(
        'click',
        function () {

            hideMessage();

            loadTerminals();

        }
    );

    $('searchTerminal').addEventListener(
        'input',
        renderTerminals
    );

    $('terminalTypeFilter').addEventListener(
        'change',
        renderTerminals
    );

    $('terminalStatusFilter').addEventListener(
        'change',
        renderTerminals
    );

    $('cancelTerminal').addEventListener(
        'click',
        function () {

            if (!isSaving) {

                terminalModal.close();

            }

        }
    );

    $('closeTerminalModal').addEventListener(
        'click',
        function () {

            if (!isSaving) {

                terminalModal.close();

            }

        }
    );

    $('closeTerminalDetails').addEventListener(
        'click',
        function () {

            detailModal.close();

        }
    );

    $('closeTerminalDetailModal').addEventListener(
        'click',
        function () {

            detailModal.close();

        }
    );

    $('cancelDeleteTerminal').addEventListener(
        'click',
        function () {

            if (!isDeleting) {

                deleteModal.close();

                selectedTerminalId = null;

            }

        }
    );


    // ==========================================
    // PREVENT CLOSING WHILE SAVING
    // ==========================================

    terminalModal.addEventListener(
        'cancel',
        function (event) {

            if (isSaving) {

                event.preventDefault();

            }

        }
    );

    deleteModal.addEventListener(
        'cancel',
        function (event) {

            if (isDeleting) {

                event.preventDefault();

            }

        }
    );


    // ==========================================
    // INITIAL LOAD
    // ==========================================

    loadTerminals();

});

/* ==========================================
   MODERN TERMINAL WORKSPACE
========================================== */

(function () {

    'use strict';

    function initializeTerminalWorkspace() {

        const page = document.querySelector('.terminal-page');

        if (!page || page.dataset.workspaceReady) {
            return;
        }

        const filters = document.querySelector('.terminal-filters');

        const typeFilter = document.getElementById(
            'terminalTypeFilter'
        );

        if (!filters || !typeFilter) {
            return;
        }

        page.dataset.workspaceReady = 'true';

        // GRID AND LIST VIEW

        const toggle = document.createElement('div');

        toggle.className = 'th-view-toggle';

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

        filters.appendChild(toggle);

        function setView(view) {

            view = view === 'list' ? 'list' : 'grid';

            page.classList.toggle(
                'th-grid-view',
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
                    'sakayta-terminal-view',
                    view
                );

            } catch (error) {
                // View still works without localStorage.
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
                'sakayta-terminal-view'
            ) || 'grid';

        } catch (error) {
            // Use default grid view.
        }

        setView(savedView);

        // TERMINAL CATEGORY TABS

        const tabs = document.createElement('div');

        tabs.className = 'th-type-tabs';

        tabs.innerHTML = `
            <button type="button" data-type="">
                <i class="bi bi-grid"></i>
                All Terminals
            </button>

            <button type="button" data-type="bus">
                <i class="bi bi-bus-front"></i>
                Bus
            </button>

            <button type="button" data-type="van">
                <i class="bi bi-car-front"></i>
                Van
            </button>

            <button type="button" data-type="both">
                <i class="bi bi-building"></i>
                Bus and Van
            </button>
        `;

        filters.insertAdjacentElement('afterend', tabs);

        function syncTabs() {

            tabs.querySelectorAll('button').forEach(button => {

                const active =
                    button.dataset.type === typeFilter.value;

                button.classList.toggle('active', active);

                button.setAttribute(
                    'aria-pressed',
                    String(active)
                );

            });

        }

        tabs.addEventListener('click', function (event) {

            const button = event.target.closest(
                'button[data-type]'
            );

            if (!button) {
                return;
            }

            typeFilter.value = button.dataset.type;

            typeFilter.dispatchEvent(
                new Event('change', { bubbles: true })
            );

            syncTabs();

        });

        typeFilter.addEventListener('change', syncTabs);

        syncTabs();

    }

    if (document.readyState === 'loading') {

        document.addEventListener(
            'DOMContentLoaded',
            initializeTerminalWorkspace
        );

    } else {

        initializeTerminalWorkspace();

    }

})();
