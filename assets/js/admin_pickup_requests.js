
document.addEventListener('DOMContentLoaded', function () {

    // ==========================================
    // ELEMENTS
    // ==========================================

    const $ = id => document.getElementById(id);

    const searchInput = $('pickupSearch');
    const statusFilter = $('pickupStatusFilter');
    const dateFilter = $('pickupDateFilter');

    const clearButton = $('clearPickupFilters');

    const rowsContainer = $('pickupRows');
    const cardGrid = $('pickupCardGrid');

    const tableWrapper = $('pickupTableWrapper');

    const emptyState = $('pickupEmpty');
    const countDisplay = $('pickupCount');

    const detailModal = $('pickupDetailModal');
    const modalContent = $('pickupModalContent');

    const requestDataElement = $('pickupRequestData');

    if (
        !searchInput ||
        !statusFilter ||
        !dateFilter ||
        !rowsContainer ||
        !cardGrid ||
        !requestDataElement
    ) {
        console.error('Pickup Requests elements are missing.');
        return;
    }


    // ==========================================
    // LOAD REQUEST DATA
    // ==========================================

    let requests = [];

    try {

        requests = JSON.parse(
            requestDataElement.textContent
        );

        if (!Array.isArray(requests)) {
            requests = [];
        }

    } catch (error) {

        console.error('Unable to read pickup request data:', error);

        requests = [];

    }


    let currentView = 'grid';


    // ==========================================
    // HELPER FUNCTIONS
    // ==========================================

    function escapeHTML(value) {

        return String(value ?? '').replace(
            /[&<>"']/g,
            character => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            })[character]
        );

    }


    function formatDate(value) {

        if (!value) {
            return 'N/A';
        }

        const date = new Date(
            String(value).replace(' ', 'T')
        );

        if (Number.isNaN(date.getTime())) {
            return value;
        }

        return date.toLocaleDateString('en-PH', {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        });

    }


    function formatTime(value) {

        if (!value) {
            return 'N/A';
        }

        const parts = String(value).split(':');

        if (parts.length < 2) {
            return value;
        }

        let hour = parseInt(parts[0], 10);
        const minute = parts[1];

        if (Number.isNaN(hour)) {
            return value;
        }

        const period = hour >= 12 ? 'PM' : 'AM';

        hour = hour % 12 || 12;

        return String(hour).padStart(2, '0') +
            ':' + minute + ' ' + period;

    }


    function formatCurrency(value) {

        return '₱' + Number(value || 0).toLocaleString(
            'en-PH',
            {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }
        );

    }


    function formatStatus(status) {

        const labels = {
            pending: 'Pending',
            confirmed: 'Confirmed',
            picked_up: 'Picked Up',
            completed: 'Completed',
            cancelled: 'Cancelled',
            rejected: 'Rejected'
        };

        return labels[status] || status || 'Unknown';

    }


    function formatRequestId(id) {

        return '#PR-' + String(id).padStart(5, '0');

    }


    // ==========================================
    // SEARCH REQUEST
    // ==========================================

    function matchesSearch(request, search) {

        if (!search) {
            return true;
        }

        const searchableFields = [

            request.request_id,
            request.passenger_name,
            request.passenger_phone,
            request.driver_name,
            request.driver_phone,
            request.route_name,
            request.vehicle_name,
            request.plate_number,
            request.type_name,
            request.request_status,
            request.pickup_location,
            request.pickup_address,
            request.landmark

        ];

        return searchableFields.some(function (value) {

            return String(value ?? '')
                .toLowerCase()
                .includes(search);

        });

    }


    // ==========================================
    // FILTER REQUESTS
    // ==========================================

    function getFilteredRequests() {

        const search = searchInput.value
            .trim()
            .toLowerCase();

        const status = statusFilter.value;

        const date = dateFilter.value;

        return requests.filter(function (request) {

            const matchesText = matchesSearch(
                request,
                search
            );

            const matchesStatus =
                !status ||
                request.request_status === status;

            const matchesDate =
                !date ||
                String(request.departure_date || '') === date;

            return matchesText &&
                matchesStatus &&
                matchesDate;

        });

    }


    // ==========================================
    // UPDATE REQUEST COUNT
    // ==========================================

    function updateCount(filtered) {

        if (!countDisplay) {
            return;
        }

        countDisplay.textContent =
            'Showing ' + filtered.length +
            ' of ' + requests.length +
            ' requests';

    }


    // ==========================================
    // UPDATE EMPTY STATE
    // ==========================================

    function updateEmptyState(filtered) {

        if (!emptyState) {
            return;
        }

        emptyState.hidden = filtered.length > 0;

        const heading = emptyState.querySelector('h3');
        const paragraph = emptyState.querySelector('p');

        if (filtered.length === 0) {

            if (heading) {
                heading.textContent = requests.length
                    ? 'No Matching Pickup Requests'
                    : 'No Pickup Requests Found';
            }

            if (paragraph) {
                paragraph.textContent = requests.length
                    ? 'Try changing your search or filter.'
                    : 'Passenger pickup requests will appear here.';
            }

        }

    }


    // ==========================================
    // RENDER TABLE ROWS
    // ==========================================

    function renderTable(filtered) {

        const rows = rowsContainer.querySelectorAll(
            '.pickup-row'
        );

        rows.forEach(function (row) {

            row.hidden = true;

        });

        filtered.forEach(function (request) {

            const row = Array.from(rows).find(
                item =>
                    String(item.dataset.requestId) ===
                    String(request.request_id)
            );

            if (row) {
                row.hidden = false;
            }

        });

    }


    // ==========================================
    // CREATE GRID CARD
    // ==========================================

    function createCard(request) {

        const card = document.createElement('article');

        card.className = 'pc-request-card';

        const status = escapeHTML(
            request.request_status
        );

        const id = escapeHTML(
            formatRequestId(request.request_id)
        );

        const passenger = escapeHTML(
            request.passenger_name
        );

        const phone = escapeHTML(
            request.passenger_phone || 'N/A'
        );

        const route = escapeHTML(
            request.route_name
        );

        const vehicle = escapeHTML(
            request.vehicle_name
        );

        const plate = escapeHTML(
            request.plate_number
        );

        const driver = escapeHTML(
            request.driver_name
        );

        const travelDate = escapeHTML(
            formatDate(request.departure_date)
        );

        const travelTime = escapeHTML(
            formatTime(request.departure_time)
        );

        const seats = Number(
            request.number_of_seats || 0
        );

        const fare = escapeHTML(
            formatCurrency(request.total_fare)
        );

        card.innerHTML = `

            <div class="pc-request-card-top">

                <strong class="pickup-id">
                    ${id}
                </strong>

                <span class="pickup-status ${status}">
                    ${escapeHTML(formatStatus(status))}
                </span>

            </div>

            <div class="pc-request-card-person">

                <div class="pc-card-avatar">
                    <i class="bi bi-person-fill"></i>
                </div>

                <div>

                    <strong>${passenger}</strong>

                    <small>
                        <i class="bi bi-telephone"></i>
                        ${phone}
                    </small>

                </div>

            </div>

            <div class="pc-request-card-route">

                <div>
                    <i class="bi bi-signpost-2"></i>
                    <span>${route}</span>
                </div>

                <div>
                    <i class="bi bi-car-front"></i>
                    <span>${vehicle} | ${plate}</span>
                </div>

                <div>
                    <i class="bi bi-person-badge"></i>
                    <span>${driver}</span>
                </div>

            </div>

            <div class="pc-request-card-info">

                <div>
                    <small>Travel Date</small>
                    <strong>${travelDate}</strong>
                </div>

                <div>
                    <small>Departure</small>
                    <strong>${travelTime}</strong>
                </div>

                <div>
                    <small>Seats</small>
                    <strong>${seats}</strong>
                </div>

                <div>
                    <small>Estimated Fare</small>
                    <strong>${fare}</strong>
                </div>

            </div>

            <button type="button"
                    class="pickup-view-btn pc-card-view"
                    data-request-id="${escapeHTML(request.request_id)}">

                <i class="bi bi-eye"></i>
                View Details

            </button>

        `;

        return card;

    }


    // ==========================================
    // RENDER GRID
    // ==========================================

    function renderGrid(filtered) {

        cardGrid.replaceChildren();

        filtered.forEach(function (request) {

            cardGrid.append(
                createCard(request)
            );

        });

    }


    // ==========================================
    // MAIN RENDER
    // ==========================================

    function render() {

        const filtered = getFilteredRequests();

        renderTable(filtered);

        renderGrid(filtered);

        updateCount(filtered);

        updateEmptyState(filtered);

    }


    // ==========================================
    // STATUS TABS
    // ==========================================

    function updateStatusTabs(status) {

        const tabs = document.querySelectorAll(
            '.pc-status-tabs button[data-status]'
        );

        tabs.forEach(function (button) {

            const active =
                button.dataset.status === status;

            button.classList.toggle(
                'active',
                active
            );

            button.setAttribute(
                'aria-pressed',
                active ? 'true' : 'false'
            );

        });

    }


    document.querySelectorAll(
        '.pc-status-tabs button[data-status]'
    ).forEach(function (button) {

        button.addEventListener('click', function () {

            const status = this.dataset.status || '';

            statusFilter.value = status;

            updateStatusTabs(status);

            render();

        });

    });


    // ==========================================
    // STATUS SELECT FILTER
    // ==========================================

    statusFilter.addEventListener('change', function () {

        updateStatusTabs(this.value);

        render();

    });


    // ==========================================
    // SEARCH FILTER
    // ==========================================

    searchInput.addEventListener('input', function () {

        render();

    });


    // ==========================================
    // DATE FILTER
    // ==========================================

    dateFilter.addEventListener('change', function () {

        render();

    });


    // ==========================================
    // CLEAR FILTERS
    // ==========================================

    clearButton.addEventListener('click', function () {

        searchInput.value = '';

        statusFilter.value = '';

        dateFilter.value = '';

        updateStatusTabs('');

        render();

    });


    // ==========================================
    // GRID AND LIST VIEW
    // ==========================================

    const viewButtons = document.querySelectorAll(
        '.pc-view-toggle button[data-view]'
    );


    function changeView(view) {

        currentView = view;

        const isGrid = view === 'grid';

        tableWrapper.hidden = isGrid;

        cardGrid.hidden = !isGrid;

        viewButtons.forEach(function (button) {

            const active =
                button.dataset.view === view;

            button.classList.toggle(
                'active',
                active
            );

            button.setAttribute(
                'aria-pressed',
                active ? 'true' : 'false'
            );

        });

    }


    viewButtons.forEach(function (button) {

        button.addEventListener('click', function () {

            changeView(this.dataset.view);

        });

    });


    // ==========================================
    // REQUEST DETAILS MODAL
    // ==========================================

    function detailItem(label, value) {

        const item = document.createElement('div');

        item.className = 'pickup-detail-item';

        const title = document.createElement('span');

        title.textContent = label;

        const content = document.createElement('strong');

        content.textContent =
            value === null ||
            value === undefined ||
            value === ''
                ? 'N/A'
                : value;

        item.append(title, content);

        return item;

    }


    function detailSection(title, fields) {

        const section = document.createElement('section');

        section.className = 'pickup-detail-section';

        const heading = document.createElement('h3');

        heading.textContent = title;

        const grid = document.createElement('div');

        grid.className = 'pickup-detail-grid';

        fields.forEach(function (field) {

            grid.append(
                detailItem(field[0], field[1])
            );

        });

        section.append(heading, grid);

        return section;

    }


    function showRequestDetails(request) {

        modalContent.replaceChildren();

        $('modalRequestId').textContent =
            formatRequestId(request.request_id);


        // PASSENGER INFORMATION

        modalContent.append(
            detailSection(
                'Passenger Information',
                [
                    ['Passenger Name', request.passenger_name],
                    ['Phone Number', request.passenger_phone],
                    ['Number of Seats', request.number_of_seats]
                ]
            )
        );


        // TRIP INFORMATION

        modalContent.append(
            detailSection(
                'Trip Information',
                [
                    ['Route', request.route_name],
                    ['Vehicle', request.vehicle_name],
                    ['Vehicle Type', request.type_name],
                    ['Plate Number', request.plate_number],
                    ['Travel Date', formatDate(request.departure_date)],
                    ['Departure Time', formatTime(request.departure_time)],
                    ['Trip Status', request.trip_status]
                ]
            )
        );


        // DRIVER INFORMATION

        modalContent.append(
            detailSection(
                'Driver Information',
                [
                    ['Driver Name', request.driver_name],
                    ['Driver Phone', request.driver_phone]
                ]
            )
        );


        // REQUEST INFORMATION

        modalContent.append(
            detailSection(
                'Request Information',
                [
                    ['Request ID', formatRequestId(request.request_id)],
                    ['Request Status', formatStatus(request.request_status)],
                    ['Estimated Fare per Seat', formatCurrency(request.fare)],
                    ['Total Estimated Fare', formatCurrency(request.total_fare)],
                    ['Requested At', request.requested_at || 'N/A']
                ]
            )
        );


        // PICKUP LOCATION IF AVAILABLE

        const locationFields = [

            ['Pickup Location', request.pickup_location],
            ['Pickup Address', request.pickup_address],
            ['Landmark', request.landmark]

        ].filter(function (field) {

            return field[1] !== undefined &&
                field[1] !== null &&
                field[1] !== '';

        });

        if (locationFields.length > 0) {

            modalContent.append(
                detailSection(
                    'Pickup Location Information',
                    locationFields
                )
            );

        }


        detailModal.showModal();

    }


    // ==========================================
    // VIEW BUTTON EVENTS
    // ==========================================

    document.addEventListener('click', function (event) {

        const button = event.target.closest(
            '.pickup-view-btn'
        );

        if (!button) {
            return;
        }

        const requestId = button.dataset.requestId;

        const request = requests.find(
            item =>
                String(item.request_id) ===
                String(requestId)
        );

        if (!request) {
            return;
        }

        showRequestDetails(request);

    });


    // ==========================================
    // CLOSE DETAILS MODAL
    // ==========================================

    function closeDetails() {

        if (detailModal.open) {
            detailModal.close();
        }

    }


    $('closePickupModal').addEventListener(
        'click',
        closeDetails
    );

    $('closePickupDetails').addEventListener(
        'click',
        closeDetails
    );


    // ==========================================
    // INITIALIZE
    // ==========================================

    updateStatusTabs('');

    changeView('grid');

    render();

});
