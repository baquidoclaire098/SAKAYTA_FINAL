
document.addEventListener('DOMContentLoaded', function () {

    const $ = id => document.getElementById(id);

    const page = document.querySelector('.destination-page');
    const form = $('destinationForm');
    const modal = $('destinationModal');
    const detailModal = $('destinationDetailModal');

    const csrf = document.querySelector(
        'meta[name="csrf-token"]'
    )?.content || '';

    if (!page || !form || !modal || !detailModal) {
        return;
    }

    let destinations = [];
    let busy = false;
    let loading = false;
    let countersAnimated = false;

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;


    // ==========================================
    // CREATE MODERN WORKSPACE
    // ==========================================

    function initializeWorkspace() {

        const heading = page.querySelector(
            '.destination-heading > div'
        );

        const eyebrow = document.createElement('span');

        eyebrow.className = 'dx-eyebrow';
        eyebrow.textContent = 'TRANSPORT NETWORK';

        heading.prepend(eyebrow);


        // DESTINATION BANNER

        const banner = document.createElement('section');

        banner.className = 'dx-banner';

        banner.innerHTML = `
            <div class="dx-banner-content">

                <span class="dx-banner-label">
                    <i class="bi bi-compass"></i>
                    DESTINATION EXPLORER
                </span>

                <h2>
                    Connecting places.<br>
                    Creating journeys.
                </h2>

                <p>
                    Manage and organize transportation
                    destinations across Davao Oriental.
                </p>

                <div class="dx-banner-total">

                    <strong id="dxBannerTotal">—</strong>

                    <span>
                        Registered<br>
                        destinations
                    </span>

                </div>

            </div>

            <div class="dx-map-art" aria-hidden="true">

                <svg viewBox="0 0 320 240"
                     xmlns="http://www.w3.org/2000/svg">

                    <path
                        d="M25 55 L110 25 L200 55
                           L295 25 L295 185 L200 215
                           L110 185 L25 215 Z"
                        fill="#28604F"
                        stroke="#639D8A"
                        stroke-width="2"/>

                    <path
                        d="M110 25 V185
                           M200 55 V215"
                        stroke="#639D8A"
                        stroke-width="2"
                        fill="none"/>

                    <path
                        d="M25 95 L110 125 L200 95 L295 120
                           M25 165 L110 145 L200 175 L295 145
                           M65 40 L75 195
                           M155 40 L150 200
                           M250 40 L240 200"
                        stroke="#75AD98"
                        stroke-width="7"
                        opacity=".22"
                        fill="none"/>

                    <path
                        class="dx-route-line"
                        d="M65 170
                           Q140 165 110 110
                           T200 85
                           T260 65"
                        stroke="#A1E6C8"
                        stroke-width="4"
                        stroke-dasharray="8 7"
                        stroke-linecap="round"
                        fill="none"/>

                    <g transform="translate(65 150)">
                        <g class="dx-map-pin">
                            <ellipse
                                cy="25"
                                rx="15"
                                ry="5"
                                fill="#102D25"
                                opacity=".5"/>

                            <path
                                d="M0 23
                                   Q-22 0 -16 -13
                                   A18 18 0 1 1 16 -13
                                   Q22 0 0 23Z"
                                fill="#8BE0BE"/>

                            <circle
                                cy="-8"
                                r="7"
                                fill="#142D28"/>
                        </g>
                    </g>

                    <g transform="translate(160 90)">
                        <g class="dx-map-pin"
                           style="animation-delay:500ms">

                            <ellipse
                                cy="25"
                                rx="15"
                                ry="5"
                                fill="#102D25"
                                opacity=".5"/>

                            <path
                                d="M0 23
                                   Q-22 0 -16 -13
                                   A18 18 0 1 1 16 -13
                                   Q22 0 0 23Z"
                                fill="#FFFFFF"/>

                            <circle
                                cy="-8"
                                r="7"
                                fill="#087F68"/>
                        </g>
                    </g>

                    <g transform="translate(260 45)">
                        <g class="dx-map-pin"
                           style="animation-delay:1000ms">

                            <ellipse
                                cy="25"
                                rx="15"
                                ry="5"
                                fill="#102D25"
                                opacity=".5"/>

                            <path
                                d="M0 23
                                   Q-22 0 -16 -13
                                   A18 18 0 1 1 16 -13
                                   Q22 0 0 23Z"
                                fill="#8BE0BE"/>

                            <circle
                                cy="-8"
                                r="7"
                                fill="#142D28"/>
                        </g>
                    </g>

                </svg>

            </div>
        `;

        page.querySelector('.destination-stats')
            .before(banner);


        // DIRECTORY HEADING

        const directoryHeader = page.querySelector(
            '.admin-card-header'
        );

        const title = directoryHeader.querySelector('h2');

        const titleGroup = document.createElement('div');

        title.textContent = 'Destination Directory';

        const subtitle = document.createElement('p');

        subtitle.className = 'dx-directory-subtitle';

        subtitle.textContent =
            'Explore and manage registered destinations.';

        titleGroup.append(title, subtitle);

        const controls = document.createElement('div');

        controls.className = 'dx-directory-controls';

        controls.append($('refreshDestinations'));


        // GRID AND LIST VIEW

        const toggle = document.createElement('div');

        toggle.className = 'dx-view-toggle';

        const gridButton = document.createElement('button');

        gridButton.type = 'button';
        gridButton.className = 'dx-view-button';
        gridButton.title = 'Grid View';
        gridButton.setAttribute('aria-label', 'Grid View');

        gridButton.innerHTML =
            '<i class="bi bi-grid-fill"></i>';

        const listButton = document.createElement('button');

        listButton.type = 'button';
        listButton.className = 'dx-view-button';
        listButton.title = 'List View';
        listButton.setAttribute('aria-label', 'List View');

        listButton.innerHTML =
            '<i class="bi bi-list-ul"></i>';

        toggle.append(gridButton, listButton);
        controls.append(toggle);

        directoryHeader.replaceChildren(
            titleGroup,
            controls
        );

        function setView(view) {

            const grid = view === 'grid';

            page.classList.toggle('dx-grid-view', grid);

            gridButton.classList.toggle('active', grid);
            listButton.classList.toggle('active', !grid);

            gridButton.setAttribute(
                'aria-pressed',
                String(grid)
            );

            listButton.setAttribute(
                'aria-pressed',
                String(!grid)
            );

            try {

                localStorage.setItem(
                    'sakayta-destination-view',
                    view
                );

            } catch (error) {
                // Continue if localStorage is unavailable.
            }

        }

        gridButton.addEventListener(
            'click',
            () => setView('grid')
        );

        listButton.addEventListener(
            'click',
            () => setView('list')
        );

        let savedView = 'grid';

        try {

            savedView = localStorage.getItem(
                'sakayta-destination-view'
            ) || 'grid';

        } catch (error) {
            // Default to grid view.
        }

        setView(savedView === 'list' ? 'list' : 'grid');


        // STATUS TABS

        const tabs = document.createElement('div');

        tabs.className = 'dx-status-tabs';

        const statusSelect = $('destinationStatus');

        const options = [
            ['All Destinations', '', 'geo-alt'],
            ['Active', '1', 'check-circle'],
            ['Inactive', '0', 'x-circle']
        ];

        for (const [label, value, icon] of options) {

            const button = document.createElement('button');

            button.type = 'button';
            button.className = 'dx-status-tab';
            button.dataset.status = value;

            const i = document.createElement('i');

            i.className = 'bi bi-' + icon;

            button.append(
                i,
                document.createTextNode(label)
            );

            button.addEventListener('click', function () {

                statusSelect.value = value;

                statusSelect.dispatchEvent(
                    new Event('change')
                );

            });

            tabs.append(button);

        }

        page.querySelector('.destination-filters')
            .before(tabs);

        statusSelect.hidden = true;

        function syncTabs() {

            tabs.querySelectorAll('button').forEach(
                function (button) {

                    const active =
                        button.dataset.status ===
                        statusSelect.value;

                    button.classList.toggle(
                        'active',
                        active
                    );

                    button.setAttribute(
                        'aria-pressed',
                        String(active)
                    );

                }
            );

        }

        statusSelect.addEventListener('change', syncTabs);

        syncTabs();

    }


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
                '../api/destinations.php' + query,
                {
                    method,
                    credentials: 'same-origin',

                    headers: {
                        Accept: 'application/json',

                        ...(data ? {
                            'Content-Type':
                                'application/json'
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
                    result.message ||
                    'Unable to process request.'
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

        const element = $('destinationMessage');

        element.textContent = text;
        element.className = type;
        element.hidden = false;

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

        let start = null;

        function frame(timestamp) {

            if (start === null) {
                start = timestamp;
            }

            const progress = Math.min(
                (timestamp - start) / duration,
                1
            );

            const eased =
                1 - Math.pow(1 - progress, 3);

            element.textContent = Math.round(
                target * eased
            );

            if (progress < 1) {

                element._dxFrame =
                    requestAnimationFrame(frame);

            }

        }

        cancelAnimationFrame(element._dxFrame || 0);

        element._dxFrame =
            requestAnimationFrame(frame);

    }

    function updateStats() {

        const active = destinations.filter(
            destination =>
                Number(destination.is_active) === 1
        ).length;

        const counts = {
            totalDestinations: destinations.length,
            activeDestinations: active,
            inactiveDestinations:
                destinations.length - active,
            dxBannerTotal: destinations.length
        };

        for (const [id, value] of Object.entries(counts)) {

            const element = $(id);

            if (!element) {
                continue;
            }

            if (!countersAnimated) {

                animateCounter(element, value);

            } else {

                cancelAnimationFrame(
                    element._dxFrame || 0
                );

                element.textContent = value;

            }

        }

        countersAnimated = true;

    }


    // ==========================================
    // FORMAT COORDINATES
    // ==========================================

    function formatCoordinate(value) {

        if (
            value === null ||
            value === undefined ||
            value === ''
        ) {

            return 'N/A';

        }

        const number = Number(value);

        return Number.isFinite(number)
            ? number.toFixed(6)
            : 'N/A';

    }


    // ==========================================
    // CARD MAP ILLUSTRATION
    // ==========================================

    
// ==========================================
// SIMPLE DESTINATION CARD ARTWORK
// ==========================================

function createArtwork() {

    const artwork = document.createElement('div');

    artwork.className = 'dx-card-art';

    artwork.setAttribute('aria-hidden', 'true');

    artwork.innerHTML = `
        <span class="dx-art-label">
            DAVAO ORIENTAL
        </span>

        <div class="dx-location-icon">
            <i class="bi bi-geo-alt-fill"></i>
        </div>
    `;

    return artwork;

}



    // ==========================================
    // TABLE CELL AND ACTION BUTTON
    // ==========================================

    function cell(value, className = '') {

        const td = document.createElement('td');

        td.textContent = value ?? 'N/A';
        td.className = className;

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

        button.className =
            'dest-icon-btn ' + className;

        button.title = label;

        button.setAttribute('aria-label', label);

        const i = document.createElement('i');

        i.className = 'bi bi-' + icon;

        button.append(i);

        button.addEventListener('click', callback);

        return button;

    }


    // ==========================================
    // RENDER DESTINATIONS
    // ==========================================

    function render() {

        const search = $('searchDestination')
            .value.trim().toLowerCase();

        const status = $('destinationStatus').value;

        const filtered = destinations.filter(
            function (destination) {

                const matchesSearch = [
                    destination.destination_name,
                    destination.municipality
                ].some(function (value) {

                    return String(value ?? '')
                        .toLowerCase()
                        .includes(search);

                });

                const matchesStatus =
                    status === '' ||
                    String(destination.is_active) === status;

                return matchesSearch && matchesStatus;

            }
        );

        const rows = $('destinationRows');

        rows.replaceChildren();

        $('destinationEmpty').hidden =
            filtered.length > 0;

        $('destinationEmptyText').textContent =
            destinations.length
                ? 'No matching destinations found.'
                : 'No destinations registered yet.';

        $('destinationCount').textContent =
            'Showing ' + filtered.length +
            ' of ' + destinations.length +
            ' destinations';


        // CREATE DESTINATION CARDS

        filtered.forEach(function (destination, index) {

            const tr = document.createElement('tr');

            tr.style.setProperty(
                '--dx-delay',
                Math.min(index, 8) * 120 + 'ms'
            );


            // DESTINATION ID

            tr.append(
                cell(
                    '#DST-' +
                    String(destination.destination_id)
                        .padStart(5, '0')
                )
            );


            // MAP ARTWORK AND NAME

            const nameCell = document.createElement('td');

            const name = document.createElement('div');

            name.className = 'destination-name';

            const icon = document.createElement('i');

            icon.className = 'bi bi-geo-alt-fill';

            const nameText = document.createElement('span');

            nameText.textContent =
                destination.destination_name;

            name.append(icon, nameText);

            nameCell.append(
                createArtwork(),
                name
            );

            tr.append(nameCell);


            // MUNICIPALITY

            tr.append(
                cell(destination.municipality)
            );


            // COORDINATES

            tr.append(
                cell(
                    formatCoordinate(destination.latitude),
                    'destination-coordinate'
                ),

                cell(
                    formatCoordinate(destination.longitude),
                    'destination-coordinate'
                )
            );


            // STATUS

            const statusCell =
                document.createElement('td');

            const badge =
                document.createElement('span');

            const active =
                Number(destination.is_active) === 1;

            badge.className =
                'admin-status ' +
                (active ? 'active' : 'inactive');

            badge.textContent =
                active ? 'Active' : 'Inactive';

            statusCell.append(badge);

            tr.append(statusCell);


            // ACTIONS

            const actions = document.createElement('td');

            actions.append(

                actionButton(
                    'View ' + destination.destination_name,
                    'eye',
                    () => viewDestination(destination)
                ),

                actionButton(
                    'Edit ' + destination.destination_name,
                    'pencil-square',
                    () => editDestination(destination)
                ),

                actionButton(
                    'Delete ' + destination.destination_name,
                    'trash',
                    () => deleteDestination(destination),
                    'delete'
                )

            );

            tr.append(actions);

            rows.append(tr);

        });

    }


    // ==========================================
    // LOAD DESTINATIONS
    // ==========================================

    async function loadDestinations() {

        if (loading) {
            return;
        }

        loading = true;

        $('refreshDestinations').disabled = true;

        try {

            const result = await api();

            if (!Array.isArray(result.data?.destinations)) {

                throw new Error(
                    'Invalid destination records received.'
                );

            }

            destinations = result.data.destinations;

            updateStats();

            render();

        } catch (error) {

            showMessage(error.message);

            $('destinationEmpty').hidden = false;

            $('destinationEmptyText').textContent =
                'Unable to load destinations.';

            $('destinationCount').textContent =
                'Unable to refresh destination records.';

        } finally {

            loading = false;

            $('refreshDestinations').disabled = false;

        }

    }


    // ==========================================
    // ADD OR EDIT DESTINATION
    // ==========================================

    function editDestination(destination = null) {

        if (busy || loading) {
            return;
        }

        form.reset();

        $('destinationFormError').hidden = true;

        $('destinationTitle').textContent =
            destination
                ? 'Edit Destination'
                : 'Add New Destination';

        form.elements.destination_id.value =
            destination?.destination_id ?? '';

        if (destination) {

            const fields = [
                'destination_name',
                'municipality',
                'latitude',
                'longitude',
                'is_active'
            ];

            for (const field of fields) {

                form.elements[field].value =
                    destination[field] ?? '';

            }

        }

        modal.showModal();

    }


    // ==========================================
    // VIEW DESTINATION
    // ==========================================

    async function viewDestination(destination) {

        if (busy || loading) {
            return;
        }

        busy = true;

        try {

            const result = await api(
                'GET',
                null,
                '?id=' + encodeURIComponent(
                    destination.destination_id
                )
            );

            const record = result.data.destination;

            const fields = [

                [
                    'Destination Name',
                    record.destination_name
                ],

                [
                    'Municipality / City',
                    record.municipality
                ],

                [
                    'Latitude',
                    formatCoordinate(record.latitude)
                ],

                [
                    'Longitude',
                    formatCoordinate(record.longitude)
                ],

                [
                    'Status',
                    Number(record.is_active) === 1
                        ? 'Active'
                        : 'Inactive'
                ],

                [
                    'Associated Routes',
                    result.data.route_count
                ]

            ];

            const grid = document.createElement('div');

            grid.className = 'destination-detail-grid';

            for (const [label, value] of fields) {

                const item = document.createElement('div');

                item.className =
                    'destination-detail-item';

                const span = document.createElement('span');

                span.textContent = label;

                const strong =
                    document.createElement('strong');

                strong.textContent = value ?? 'N/A';

                item.append(span, strong);

                grid.append(item);

            }

            $('destinationDetails').replaceChildren(grid);


            // ACTUAL LOCATION LINK

            const latitude = Number(record.latitude);
            const longitude = Number(record.longitude);

            if (

                record.latitude !== null &&
                record.latitude !== '' &&
                record.longitude !== null &&
                record.longitude !== '' &&

                Number.isFinite(latitude) &&
                Number.isFinite(longitude) &&

                latitude >= -90 &&
                latitude <= 90 &&
                longitude >= -180 &&
                longitude <= 180

            ) {

                const mapLink =
                    document.createElement('a');

                mapLink.className =
                    'destination-map-link';

                mapLink.href =
                    'https://www.openstreetmap.org/' +
                    '?mlat=' + encodeURIComponent(latitude) +
                    '&mlon=' + encodeURIComponent(longitude) +
                    '#map=15/' + latitude + '/' + longitude;

                mapLink.target = '_blank';

                mapLink.rel = 'noopener noreferrer';

                const icon = document.createElement('i');

                icon.className = 'bi bi-map';

                mapLink.append(
                    icon,
                    document.createTextNode(
                        'View Location on OpenStreetMap'
                    )
                );

                $('destinationDetails').append(mapLink);

            }

            detailModal.showModal();

        } catch (error) {

            showMessage(error.message);

        } finally {

            busy = false;

        }

    }


    // ==========================================
    // DELETE DESTINATION
    // ==========================================

    async function deleteDestination(destination) {

        if (busy || loading) {
            return;
        }

        const confirmed = window.confirm(
            'Delete ' +
            destination.destination_name +
            '? This action cannot be undone.'
        );

        if (!confirmed) {
            return;
        }

        busy = true;

        try {

            const result = await api(
                'DELETE',
                {
                    destination_id:
                        destination.destination_id
                }
            );

            showMessage(result.message, 'success');

            await loadDestinations();

        } catch (error) {

            showMessage(error.message);

        } finally {

            busy = false;

        }

    }


    // ==========================================
    // SAVE DESTINATION
    // ==========================================

    form.addEventListener(
        'submit',
        async function (event) {

            event.preventDefault();

            if (busy || loading) {
                return;
            }

            busy = true;

            $('saveDestination').disabled = true;
            $('cancelDestination').disabled = true;

            $('saveDestination').textContent =
                'Saving...';

            $('destinationFormError').hidden = true;

            try {

                const data = Object.fromEntries(
                    new FormData(form)
                );

                const method = data.destination_id
                    ? 'PATCH'
                    : 'POST';

                const result = await api(method, data);

                modal.close();

                showMessage(
                    result.message,
                    'success'
                );

                await loadDestinations();

            } catch (error) {

                $('destinationFormError').textContent =
                    error.message;

                $('destinationFormError').hidden = false;

            } finally {

                busy = false;

                $('saveDestination').disabled = false;

                $('cancelDestination').disabled = false;

                $('saveDestination').textContent =
                    'Save Destination';

            }

        }
    );


    // ==========================================
    // MODAL EVENTS
    // ==========================================

    $('addDestination').addEventListener(
        'click',
        () => editDestination()
    );

    $('cancelDestination').addEventListener(
        'click',
        function () {

            if (!busy) {
                modal.close();
            }

        }
    );

    $('closeDestinationDetails').addEventListener(
        'click',
        () => detailModal.close()
    );

    modal.addEventListener(
        'cancel',
        function (event) {

            if (busy) {
                event.preventDefault();
            }

        }
    );


    // ==========================================
    // SEARCH AND FILTER
    // ==========================================

    $('searchDestination').addEventListener(
        'input',
        render
    );

    $('destinationStatus').addEventListener(
        'change',
        render
    );

    $('refreshDestinations').addEventListener(
        'click',
        function () {

            if (!busy) {
                loadDestinations();
            }

        }
    );


    // ==========================================
    // INITIALIZE
    // ==========================================

    initializeWorkspace();

    loadDestinations();

});
