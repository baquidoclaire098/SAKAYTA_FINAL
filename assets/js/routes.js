document.addEventListener('DOMContentLoaded', function () {

    // ==========================================
    // ELEMENTS
    // ==========================================

    const $ = id => document.getElementById(id);

    const form = $('routeForm');

    const modal = $('routeModal');

    const detailModal = $('routeDetailModal');

    const stopsContainer = $('routeStops');

    const csrf = document.querySelector(
        'meta[name="csrf-token"]'
    )?.content || '';

    if (!form || !modal || !detailModal || !stopsContainer) {

        return;

    }

    let routes = [];

    let busy = false;

    let loading = false;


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

                '../api/routes.php' + query,

                {
                    method,

                    credentials: 'same-origin',

                    headers: {
                        Accept: 'application/json',

                        ...(data
                            ? {
                                'Content-Type': 'application/json'
                            }
                            : {})
                    },

                    ...(data
                        ? {
                            body: JSON.stringify({
                                ...data,
                                csrf_token: csrf
                            })
                        }
                        : {}),

                    signal: controller.signal
                }

            );

            let result;

            try {

                result = await response.json();

            } catch {

                throw new Error(
                    'Invalid server response. Refresh to check the route status.'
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
                    'Request timed out. Refresh the page ' +
                    'to check whether the action was completed.'
                );

            }

            throw error;

        } finally {

            clearTimeout(timeout);

        }

    }


    // ==========================================
    // RESPONSE MESSAGE
    // ==========================================

    function showMessage(text, type = 'error') {

        const element = $('routeMessage');

        element.textContent = text;

        element.className = type;

        element.hidden = false;

    }


    function formError(text) {

        $('routeFormError').textContent = text;

        $('routeFormError').hidden = false;

    }


    // ==========================================
    // FORMAT TRAVEL DURATION
    // ==========================================

    function formatDuration(minutes) {

        const total = Number(minutes);

        if (!Number.isFinite(total) || total < 1) {

            return 'N/A';

        }

        const hours = Math.floor(total / 60);

        const remaining = total % 60;

        const parts = [];

        if (hours > 0) {

            parts.push(hours + ' hr');

        }

        if (remaining > 0) {

            parts.push(remaining + ' min');

        }

        return parts.join(' ');

    }


    // ==========================================
    // STATISTICS
    // ==========================================

    function updateStats() {

        const active = routes.filter(

            route => route.route_status === 'active'

        ).length;

        $('totalRoutes').textContent = routes.length;

        $('activeRoutes').textContent = active;

        $('inactiveRoutes').textContent =
            routes.length - active;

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
    // ACTION BUTTON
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
            'route-icon-btn ' + className;

        button.title = label;

        button.setAttribute('aria-label', label);

        const i = document.createElement('i');

        i.className = 'bi bi-' + icon;

        button.append(i);

        button.addEventListener('click', callback);

        return button;

    }


    // ==========================================
    // RENDER ROUTE TABLE
    // ==========================================

    function render() {

        updateStats();

        const search = $('searchRoute')
            .value.trim().toLowerCase();

        const status = $('filterRouteStatus').value;

        const filtered = routes.filter(function (route) {

            const matchesSearch = [

                route.route_name,

                route.origin_name,

                route.destination_name

            ].some(function (value) {

                return String(value ?? '')
                    .toLowerCase()
                    .includes(search);

            });

            return matchesSearch &&

                (!status || route.route_status === status);

        });

        $('routeRows').replaceChildren();

        $('routeEmpty').hidden = filtered.length > 0;

        $('routeEmptyText').textContent = routes.length

            ? 'No matching routes found.'

            : 'No registered routes yet.';

        $('routeCount').textContent =

            'Showing ' + filtered.length +

            ' of ' + routes.length + ' routes';


        // CREATE TABLE ROWS

        for (const route of filtered) {

            const tr = document.createElement('tr');

            tr.append(

                cell(
                    '#RTE-' +
                    String(route.route_id).padStart(5, '0')
                )

            );


            // ROUTE NAME

            const nameCell = document.createElement('td');

            const name = document.createElement('div');

            name.className = 'route-name';

            const icon = document.createElement('i');

            icon.className = 'bi bi-signpost-split-fill';

            const text = document.createElement('span');

            text.textContent = route.route_name;

            name.append(icon, text);

            nameCell.append(name);

            tr.append(nameCell);


            // ROUTE INFORMATION

            tr.append(

                cell(route.origin_name),

                cell(route.destination_name),

                cell(
                    Number(route.distance_km).toFixed(2) +
                    ' km'
                ),

                cell(
                    formatDuration(
                        route.estimated_duration_minutes
                    )
                )

            );


            // STATUS

            const statusCell = document.createElement('td');

            const badge = document.createElement('span');

            badge.className =

                'admin-status ' + route.route_status;

            badge.textContent =

                route.route_status === 'active'

                    ? 'Active'

                    : 'Inactive';

            statusCell.append(badge);

            tr.append(statusCell);


            // ACTIONS

            const actions = document.createElement('td');

            actions.append(

                actionButton(
                    'View route',
                    'eye',
                    () => viewRoute(route.route_id)
                ),

                actionButton(
                    'Edit route',
                    'pencil-square',
                    () => editRoute(route.route_id)
                ),

                actionButton(
                    'Delete route',
                    'trash',
                    () => deleteRoute(route),
                    'delete'
                )

            );

            tr.append(actions);

            $('routeRows').append(tr);

        }

    }


    // ==========================================
    // LOAD ROUTES
    // ==========================================

    async function loadRoutes() {

        if (loading) {

            return;

        }

        loading = true;

        $('refreshRoutes').disabled = true;

        try {

            const result = await api();

            routes = result.data.routes;

            render();

        } catch (error) {

            showMessage(error.message);

            $('routeEmpty').hidden = false;

            $('routeEmptyText').textContent =
                'Unable to load routes.';

        } finally {

            loading = false;

            $('refreshRoutes').disabled = false;

        }

    }


    // ==========================================
    // UPDATE STOP NUMBERS
    // ==========================================

    function updateStopNumbers() {

        const cards = stopsContainer.querySelectorAll(
            '.route-stop-card'
        );

        cards.forEach(function (card, index) {

            card.querySelector(
                '.stop-number'
            ).textContent = 'Stop ' + (index + 1);

        });

        $('addStop').disabled = cards.length >= 30;

    }


    // ==========================================
    // CREATE STOP INPUT
    // ==========================================

    function stopInput(
        labelText,
        fieldName,
        value,
        type = 'text'
    ) {

        const label = document.createElement('label');

        label.textContent = labelText;

        const input = document.createElement('input');

        input.type = type;

        input.dataset.field = fieldName;

        input.required = true;

        input.value = value ?? '';

        if (fieldName === 'stop_name') {

            input.maxLength = 100;

            input.placeholder = 'Enter stop name';

        }

        if (fieldName === 'latitude') {

            input.min = '-90';

            input.max = '90';

            input.step = '0.000001';

        }

        if (fieldName === 'longitude') {

            input.min = '-180';

            input.max = '180';

            input.step = '0.000001';

        }

        label.append(input);

        return label;

    }


    // ==========================================
    // ADD ROUTE STOP
    // ==========================================

    function addStop(stop = {}) {

        if (
            stopsContainer.children.length >= 30
        ) {

            return;

        }

        const card = document.createElement('div');

        card.className = 'route-stop-card';

        const heading = document.createElement('div');

        heading.className = 'stop-card-heading';

        const number = document.createElement('strong');

        number.className = 'stop-number';

        const remove = actionButton(

            'Remove stop',

            'trash',

            function () {

                if (!busy) {

                    card.remove();

                    updateStopNumbers();

                }

            },

            'delete'

        );

        heading.append(number, remove);

        const fields = document.createElement('div');

        fields.className = 'stop-fields';

        fields.append(

            stopInput(
                'Stop Name *',
                'stop_name',
                stop.stop_name
            ),

            stopInput(
                'Latitude *',
                'latitude',
                stop.latitude,
                'number'
            ),

            stopInput(
                'Longitude *',
                'longitude',
                stop.longitude,
                'number'
            )

        );

        card.append(heading, fields);

        stopsContainer.append(card);

        updateStopNumbers();

    }


    // ==========================================
    // COLLECT ROUTE STOPS
    // ==========================================

    function collectStops() {

        return Array.from(

            stopsContainer.querySelectorAll(
                '.route-stop-card'
            )

        ).map(function (card) {

            return {

                stop_name: card.querySelector(
                    '[data-field="stop_name"]'
                ).value.trim(),

                latitude: card.querySelector(
                    '[data-field="latitude"]'
                ).value,

                longitude: card.querySelector(
                    '[data-field="longitude"]'
                ).value

            };

        });

    }


    // ==========================================
    // AUTO GENERATE ROUTE NAME
    // ==========================================

    function generateRouteName() {

        const origin = form.elements.origin_id;

        const destination = form.elements.destination_id;

        if (
            !form.elements.route_id.value &&
            origin.value &&
            destination.value &&
            origin.value !== destination.value
        ) {

            form.elements.route_name.value =

                origin.selectedOptions[0]
                    .textContent.trim()
                    .replace(/\s*\(Inactive\)$/, '') +

                ' - ' +

                destination.selectedOptions[0]
                    .textContent.trim()
                    .replace(/\s*\(Inactive\)$/, '');

        }

    }


    // ==========================================
    // RESET FORM
    // ==========================================

    function resetForm() {

        form.reset();

        form.elements.route_id.value = '';

        stopsContainer.replaceChildren();

        $('routeFormError').hidden = true;

        updateStopNumbers();

    }


    // ==========================================
    // ADD NEW ROUTE
    // ==========================================

    function newRoute() {

        if (busy || loading) {

            return;

        }

        resetForm();

        $('routeTitle').textContent = 'Add New Route';

        modal.showModal();

    }


    // ==========================================
    // EDIT ROUTE
    // ==========================================

    async function editRoute(id) {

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

            resetForm();

            const route = result.data.route;

            $('routeTitle').textContent = 'Edit Route';

            const fields = [

                'route_id',

                'route_name',

                'origin_id',

                'destination_id',

                'distance_km',

                'estimated_duration_minutes',

                'route_status'

            ];

            for (const field of fields) {

                form.elements[field].value =
                    route[field] ?? '';

            }

            for (const stop of result.data.stops) {

                addStop(stop);

            }

            modal.showModal();

            if (Number(result.data.trip_count) > 0) {

                formError(
                    'This route has trip records. ' +
                    'Only eligible status changes are allowed.'
                );

            }

        } catch (error) {

            showMessage(error.message);

        } finally {

            busy = false;

        }

    }


    // ==========================================
    // ROUTE DETAIL GRID
    // ==========================================

    function detailGrid(fields) {

        const grid = document.createElement('div');

        grid.className = 'route-detail-grid';

        for (const [label, value] of fields) {

            const item = document.createElement('div');

            item.className = 'route-detail-item';

            const span = document.createElement('span');

            span.textContent = label;

            const strong = document.createElement('strong');

            strong.textContent = value ?? 'N/A';

            item.append(span, strong);

            grid.append(item);

        }

        return grid;

    }


    // ==========================================
    // ROUTE TIMELINE ITEM
    // ==========================================

    function timelineItem(
        name,
        description,
        className = '',
        coordinates = null
    ) {

        const item = document.createElement('div');

        item.className =
            'timeline-stop ' + className;

        const title = document.createElement('strong');

        title.textContent = name;

        const text = document.createElement('p');

        text.textContent = description;

        item.append(title, text);

        if (
            coordinates &&
            coordinates.latitude !== null &&
            coordinates.longitude !== null
        ) {

            const lat = Number(coordinates.latitude);

            const lng = Number(coordinates.longitude);

            if (
                Number.isFinite(lat) &&
                Number.isFinite(lng) &&
                lat >= -90 &&
                lat <= 90 &&
                lng >= -180 &&
                lng <= 180
            ) {

                const link = document.createElement('a');

                link.href =

                    'https://www.openstreetmap.org/' +

                    '?mlat=' + encodeURIComponent(lat) +

                    '&mlon=' + encodeURIComponent(lng) +

                    '#map=15/' + lat + '/' + lng;

                link.target = '_blank';

                link.rel = 'noopener noreferrer';

                link.textContent = 'View Location';

                item.append(link);

            }

        }

        return item;

    }


    // ==========================================
    // VIEW ROUTE DETAILS
    // ==========================================

    async function viewRoute(id) {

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

            const route = result.data.route;

            const stops = result.data.stops;

            $('routeDetails').replaceChildren(

                detailGrid([

                    ['Route Name', route.route_name],

                    ['Origin', route.origin_name],

                    ['Destination', route.destination_name],

                    [
                        'Distance',
                        Number(route.distance_km).toFixed(2) +
                        ' km'
                    ],

                    [
                        'Estimated Duration',
                        formatDuration(
                            route.estimated_duration_minutes
                        )
                    ],

                    ['Status', route.route_status],

                    ['Intermediate Stops', stops.length],

                    ['Associated Trips', result.data.trip_count]

                ])

            );


            // CREATE ROUTE TIMELINE

            const timeline = document.createElement('div');

            timeline.className = 'route-timeline';

            timeline.append(

                timelineItem(
                    route.origin_name,
                    'Starting Point',
                    'origin'
                )

            );

            stops.forEach(function (stop, index) {

                timeline.append(

                    timelineItem(
                        stop.stop_name,
                        'Intermediate Stop ' + (index + 1),
                        '',
                        stop
                    )

                );

            });

            timeline.append(

                timelineItem(
                    route.destination_name,
                    'Final Destination',
                    'destination'
                )

            );

            $('routeDetailStops').replaceChildren(timeline);

            detailModal.showModal();

        } catch (error) {

            showMessage(error.message);

        } finally {

            busy = false;

        }

    }


    // ==========================================
    // DELETE ROUTE
    // ==========================================

    async function deleteRoute(route) {

        if (busy || loading) {

            return;

        }

        const confirmed = window.confirm(

            'Delete ' + route.route_name +

            '? Its intermediate stops will also be removed.'

        );

        if (!confirmed) {

            return;

        }

        busy = true;

        try {

            const result = await api(

                'DELETE',

                {
                    route_id: route.route_id
                }

            );

            showMessage(result.message, 'success');

            await loadRoutes();

        } catch (error) {

            showMessage(error.message);

        } finally {

            busy = false;

        }

    }


    // ==========================================
    // SAVE ROUTE
    // ==========================================

    form.addEventListener('submit', async function (event) {

        event.preventDefault();

        if (busy || loading) {

            return;

        }

        const data = Object.fromEntries(
            new FormData(form)
        );

        data.stops = collectStops();

        if (data.origin_id === data.destination_id) {

            formError(
                'Origin and destination must be different.'
            );

            return;

        }

        if (data.route_status === 'active') {

            const originActive =
                form.elements.origin_id
                    .selectedOptions[0]?.dataset.active;

            const destinationActive =
                form.elements.destination_id
                    .selectedOptions[0]?.dataset.active;

            if (
                originActive !== '1' ||
                destinationActive !== '1'
            ) {

                formError(
                    'An active route requires active destinations.'
                );

                return;

            }

        }

        busy = true;

        $('saveRoute').disabled = true;

        $('cancelRoute').disabled = true;

        $('addStop').disabled = true;

        $('saveRoute').textContent = 'Saving...';

        $('routeFormError').hidden = true;

        try {

            const method = data.route_id

                ? 'PATCH'

                : 'POST';

            const result = await api(method, data);

            modal.close();

            showMessage(result.message, 'success');

            await loadRoutes();

        } catch (error) {

            formError(error.message);

        } finally {

            busy = false;

            $('saveRoute').disabled = false;

            $('cancelRoute').disabled = false;

            $('saveRoute').textContent = 'Save Route';

            updateStopNumbers();

        }

    });


    // ==========================================
    // BUTTON EVENTS
    // ==========================================

    $('addRoute').addEventListener('click', newRoute);

    $('addStop').addEventListener('click', function () {

        if (!busy) {

            addStop();

        }

    });

    $('cancelRoute').addEventListener('click', function () {

        if (!busy) {

            modal.close();

        }

    });

    $('closeRouteDetails').addEventListener(

        'click',

        () => detailModal.close()

    );

    modal.addEventListener('cancel', function (event) {

        if (busy) {

            event.preventDefault();

        }

    });


    // ==========================================
    // ORIGIN AND DESTINATION EVENTS
    // ==========================================

    form.elements.origin_id.addEventListener(

        'change',

        generateRouteName

    );

    form.elements.destination_id.addEventListener(

        'change',

        generateRouteName

    );


    // ==========================================
    // SEARCH AND FILTER
    // ==========================================

    $('searchRoute').addEventListener('input', render);

    $('filterRouteStatus').addEventListener('change', render);

    $('refreshRoutes').addEventListener('click', function () {

        if (!busy) {

            loadRoutes();

        }

    });


    // ==========================================
    // INITIAL LOAD
    // ==========================================

    loadRoutes();

});

/* ==========================================
   MODERN ROUTE NETWORK WORKSPACE
========================================== */

(function () {

    'use strict';

    function initializeRouteWorkspace() {

        const page = document.querySelector('.route-page');

        const filters = document.querySelector('.route-filters');

        const statusFilter = document.getElementById(
            'filterRouteStatus'
        );

        const rows = document.getElementById('routeRows');

        if (!page || !filters || !statusFilter || !rows) {
            return;
        }

        if (page.dataset.workspaceReady) {
            return;
        }

        page.dataset.workspaceReady = 'true';

        // ==========================================
        // GRID AND LIST VIEW
        // ==========================================

        const toggle = document.createElement('div');

        toggle.className = 'rn-view-toggle';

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
                'rn-grid-view',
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
                    'sakayta-route-view',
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
                'sakayta-route-view'
            ) || 'grid';

        } catch (error) {
            // Use default grid view.
        }

        setView(savedView);

        // ==========================================
        // STATUS FILTER TABS
        // ==========================================

        const tabs = document.createElement('div');

        tabs.className = 'rn-status-tabs';

        tabs.innerHTML = `
            <button type="button" data-status="">
                <i class="bi bi-grid"></i>
                All Routes
            </button>

            <button type="button" data-status="active">
                <i class="bi bi-check-circle"></i>
                Active
            </button>

            <button type="button" data-status="inactive">
                <i class="bi bi-x-circle"></i>
                Inactive
            </button>
        `;

        filters.insertAdjacentElement('afterend', tabs);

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

        statusFilter.addEventListener('change', syncTabs);

        syncTabs();

        // ==========================================
        // ROUTE CARD ARTWORK
        // ==========================================

        function createRouteArtwork() {

            const artwork = document.createElement('div');

            artwork.className = 'rn-card-art';

            artwork.setAttribute('aria-hidden', 'true');

            artwork.innerHTML = `
                <svg viewBox="0 0 320 100" fill="none">

                    <path d="M25 70
                             C90 70 80 20 160 50
                             S245 80 295 25"
                          stroke="#087F68"
                          stroke-width="3"
                          stroke-dasharray="7 7"
                          stroke-linecap="round"/>

                    <circle cx="25" cy="70" r="12"
                            fill="#087F68"/>

                    <circle cx="25" cy="70" r="5"
                            fill="#FFFFFF"/>

                    <circle cx="295" cy="25" r="12"
                            fill="#142D28"/>

                    <circle cx="295" cy="25" r="5"
                            fill="#FFFFFF"/>

                    <g>

                        <rect x="125" y="25"
                              width="75" height="37"
                              rx="8" fill="#087F68"/>

                        <rect x="133" y="32"
                              width="59" height="15"
                              rx="3" fill="#FFFFFF"/>

                        <path d="M152 32 V47 M173 32 V47"
                              stroke="#087F68"
                              stroke-width="3"/>

                        <rect x="125" y="53"
                              width="75" height="5"
                              fill="#B9DCD0"/>

                        <circle cx="141" cy="63" r="8"
                                fill="#142D28"/>

                        <circle cx="184" cy="63" r="8"
                                fill="#142D28"/>

                    </g>

                </svg>
            `;

            return artwork;

        }

        function enhanceRows() {

            Array.from(rows.children).forEach(row => {

                if (
                    row.tagName !== 'TR' ||
                    row.cells.length !== 8 ||
                    row.dataset.routeEnhanced
                ) {
                    return;
                }

                row.dataset.routeEnhanced = 'true';

                row.cells[0].appendChild(
                    createRouteArtwork()
                );

            });

        }

        // Watch new records after searching,
        // filtering, adding, editing or refreshing.

        const observer = new MutationObserver(function () {

            enhanceRows();

        });

        observer.observe(rows, {
            childList: true
        });

        enhanceRows();

    }

    if (document.readyState === 'loading') {

        document.addEventListener(
            'DOMContentLoaded',
            initializeRouteWorkspace
        );

    } else {

        initializeRouteWorkspace();

    }

})();
