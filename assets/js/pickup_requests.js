document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    const $ = id => document.getElementById(id);

    const search = $('pickupSearch');
    const statusFilter = $('pickupStatusFilter');
    const dateFilter = $('pickupDateFilter');
    const clearFilters = $('clearPickupFilters');

    const tableWrapper = $('pickupTableWrapper');
    const cardGrid = $('pickupCardGrid');

    const emptyState = $('pickupEmpty');
    const requestCount = $('pickupCount');

    const modal = $('pickupDetailModal');
    const modalContent = $('pickupModalContent');

    const dataElement = $('pickupRequestData');

    if (
        !search ||
        !statusFilter ||
        !dateFilter ||
        !tableWrapper ||
        !cardGrid ||
        !modal ||
        !dataElement
    ) {
        console.error(
            'Admin pickup request workspace elements are missing.'
        );

        return;
    }

    let requests = [];

    try {

        requests = JSON.parse(
            dataElement.textContent || '[]'
        );

        if (!Array.isArray(requests)) {
            throw new Error('Invalid request data.');
        }

    } catch (error) {

        console.error(error);

        return;
    }

    const rows = Array.from(
        document.querySelectorAll('.pickup-row')
    );

    const statusLabels = {
        pending: 'Pending',
        confirmed: 'Confirmed',
        picked_up: 'Picked Up',
        completed: 'Completed',
        cancelled: 'Cancelled',
        rejected: 'Rejected'
    };

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    let currentView = 'grid';


    // ==========================================
    // ELEMENT HELPER
    // ==========================================

    function createElement(
        tag,
        className = '',
        text = null
    ) {

        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text !== null) {
            element.textContent = text;
        }

        return element;
    }


    function icon(name) {

        const element = createElement(
            'i',
            'bi bi-' + name
        );

        element.setAttribute(
            'aria-hidden',
            'true'
        );

        return element;
    }


    // ==========================================
    // FORMAT REQUEST ID
    // ==========================================

    function requestId(id) {

        return '#PR-' +
            String(id).padStart(5, '0');
    }


    // ==========================================
    // FORMAT CURRENCY
    // ==========================================

    function money(value) {

        if (
            value === null ||
            value === undefined ||
            value === '' ||
            !Number.isFinite(Number(value))
        ) {
            return 'N/A';
        }

        return new Intl.NumberFormat(
            'en-PH',
            {
                style: 'currency',
                currency: 'PHP'
            }
        ).format(Number(value));
    }


    // ==========================================
    // FORMAT DATE AND TIME
    // ==========================================

    function formatDateTime(date, time = '') {

        if (!date) {
            return 'Not recorded';
        }

        const raw = time

            ? date + 'T' + time

            : String(date).replace(' ', 'T');

        const normalized =
            /^\d{4}-\d{2}-\d{2}$/.test(raw)

                ? raw + 'T00:00:00'

                : raw;

        const parsed = new Date(
            normalized + '+08:00'
        );

        if (Number.isNaN(parsed.getTime())) {
            return String(date);
        }

        return new Intl.DateTimeFormat(
            'en-PH',
            {
                timeZone: 'Asia/Manila',
                month: 'short',
                day: 'numeric',
                year: 'numeric',
                hour: 'numeric',
                minute: '2-digit',
                hour12: true
            }
        ).format(parsed);
    }


    // ==========================================
    // GET PASSENGER INITIALS
    // ==========================================

    function initials(name) {

        return String(name || 'Passenger')
            .trim()
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map(word => word.charAt(0))
            .join('')
            .toUpperCase() || 'P';
    }


    // ==========================================
    // STATUS BADGE
    // ==========================================

    function statusBadge(status) {

        const badge = createElement(
            'span',
            'pickup-status',
            statusLabels[status] || status || 'Unknown'
        );

        if (
            Object.prototype.hasOwnProperty.call(
                statusLabels,
                status
            )
        ) {
            badge.classList.add(status);
        }

        return badge;
    }


    // ==========================================
    // ANIMATED STATISTICS
    // ==========================================

    function animateStatistics() {

        document.querySelectorAll(
            '.pickup-stat [data-count]'
        ).forEach(function (element) {

            const target = Number(
                element.dataset.count
            ) || 0;

            if (reducedMotion || target === 0) {

                element.textContent = target;

                return;
            }

            const start = performance.now();

            const duration = 1800;

            element.textContent = '0';

            function update(now) {

                const progress = Math.min(
                    (now - start) / duration,
                    1
                );

                const eased =
                    1 - Math.pow(1 - progress, 3);

                element.textContent = Math.round(
                    target * eased
                );

                if (progress < 1) {

                    requestAnimationFrame(update);

                } else {

                    element.textContent = target;
                }
            }

            requestAnimationFrame(update);

        });
    }


    // ==========================================
    // CREATE CARD INFORMATION ITEM
    // ==========================================

    function cardInfo(label, value, iconName) {

        const item = createElement(
            'div',
            'pc-card-info'
        );

        const heading = createElement('small');

        heading.append(

            icon(iconName),

            document.createTextNode(label)
        );

        const content = createElement(
            'strong',
            '',
            value ?? 'N/A'
        );

        item.append(heading, content);

        return item;
    }


    // ==========================================
    // CREATE LOCATION ROW
    // ==========================================

    function locationRow(label, value, iconName) {

        const row = createElement(
            'div',
            'pc-location-row'
        );

        const content = createElement('div');

        content.append(

            createElement(
                'small',
                '',
                label
            ),

            createElement(
                'strong',
                '',
                value || 'Not available'
            )
        );

        row.append(

            icon(iconName),

            content
        );

        return row;
    }


    // ==========================================
    // CREATE REQUEST CARD
    // ==========================================

    function createRequestCard(request) {

        const card = createElement(
            'article',
            'pc-request-card'
        );

        card.dataset.requestId =
            request.request_id;

        card.dataset.status =
            request.request_status;

        card.dataset.date =
            request.departure_date;


        // CARD HEADER

        const top = createElement(
            'div',
            'pc-card-top'
        );

        top.append(

            createElement(
                'strong',
                'pickup-id',
                requestId(request.request_id)
            ),

            statusBadge(
                request.request_status
            )
        );


        // CARD BODY

        const body = createElement(
            'div',
            'pc-card-body'
        );


        // PASSENGER INFORMATION

        const passenger = createElement(
            'div',
            'pc-passenger-info'
        );

        const avatar = createElement(
            'div',
            'pc-avatar',
            initials(request.passenger_name)
        );

        const passengerText =
            createElement('div');

        passengerText.append(

            createElement(
                'h3',
                '',
                request.passenger_name || 'Passenger'
            ),

            createElement(
                'p',
                '',
                request.passenger_phone || 'No contact number'
            )
        );

        passenger.append(
            avatar,
            passengerText
        );


        // PICKUP LOCATION AND ROUTE

        const location = createElement(
            'div',
            'pc-location-box'
        );

        location.append(

            locationRow(
                'PICKUP LOCATION',
                request.pickup_address,
                'geo-alt-fill'
            ),

            createElement(
                'div',
                'pc-location-connector'
            ),

            locationRow(
                'ASSIGNED ROUTE',
                request.route_name,
                'signpost-split-fill'
            )
        );


        // TRIP INFORMATION

        const info = createElement(
            'div',
            'pc-card-info-grid'
        );

        info.append(

            cardInfo(
                'Assigned Driver',
                request.driver_name,
                'person-badge'
            ),

            cardInfo(
                'Vehicle',
                [
                    request.vehicle_name,
                    request.plate_number
                ].filter(Boolean).join(' | ') || 'N/A',
                'bus-front'
            ),

            cardInfo(
                'Travel Schedule',
                formatDateTime(
                    request.departure_date,
                    request.departure_time
                ),
                'calendar-event'
            ),

            cardInfo(
                'Requested Seats',
                String(
                    request.number_of_seats ?? 'N/A'
                ),
                'people'
            )
        );


        // CARD FOOTER

        const footer = createElement(
            'div',
            'pc-card-footer'
        );

        const fare = createElement(
            'div',
            'pc-card-fare'
        );

        fare.append(

            createElement(
                'small',
                '',
                'Estimated Fare'
            ),

            createElement(
                'strong',
                '',
                money(request.total_fare)
            )
        );

        const viewButton = createElement(
            'button',
            'pickup-view-btn'
        );

        viewButton.type = 'button';

        viewButton.dataset.requestId =
            request.request_id;

        viewButton.append(

            icon('eye'),

            document.createTextNode(
                'View Details'
            )
        );

        footer.append(
            fare,
            viewButton
        );

        body.append(
            passenger,
            location,
            info,
            footer
        );

        card.append(
            top,
            body
        );

        return card;
    }


    // ==========================================
    // RENDER REQUEST CARDS
    // ==========================================

    function renderCards() {

        const fragment =
            document.createDocumentFragment();

        requests.forEach(function (request) {

            fragment.append(
                createRequestCard(request)
            );

        });

        cardGrid.replaceChildren(fragment);
    }


    // ==========================================
    // SYNCHRONIZE STATUS TABS
    // ==========================================

    function syncStatusTabs() {

        document.querySelectorAll(
            '.pc-status-tabs button'
        ).forEach(function (button) {

            const active =
                button.dataset.status ===
                statusFilter.value;

            button.classList.toggle(
                'active',
                active
            );

            button.setAttribute(
                'aria-pressed',
                String(active)
            );

        });
    }


    // ==========================================
    // FILTER REQUESTS
    // ==========================================

    function filterRequests() {

        const keyword = search.value
            .trim()
            .toLowerCase();

        const status = statusFilter.value;

        const date = dateFilter.value;

        const visibleIds = new Set();

        requests.forEach(function (request) {

            const matchesSearch = [

                requestId(request.request_id),

                request.passenger_name,

                request.passenger_phone,

                request.driver_name,

                request.route_name,

                request.vehicle_name,

                request.plate_number,

                request.type_name,

                request.pickup_address

            ].some(function (value) {

                return String(value ?? '')
                    .toLowerCase()
                    .includes(keyword);

            });

            const matchesStatus =

                !status ||

                request.request_status === status;

            const matchesDate =

                !date ||

                request.departure_date === date;

            if (
                matchesSearch &&
                matchesStatus &&
                matchesDate
            ) {

                visibleIds.add(
                    String(request.request_id)
                );
            }
        });


        // FILTER TABLE ROWS

        rows.forEach(function (row) {

            row.hidden = !visibleIds.has(
                row.dataset.requestId
            );

        });


        // FILTER GRID CARDS

        cardGrid.querySelectorAll(
            '.pc-request-card'
        ).forEach(function (card) {

            card.hidden = !visibleIds.has(
                card.dataset.requestId
            );

        });

        const count = visibleIds.size;

        emptyState.hidden = count !== 0;

        tableWrapper.hidden =
            currentView !== 'list' || count === 0;

        cardGrid.hidden =
            currentView !== 'grid' || count === 0;

        emptyState.querySelector('h3').textContent =

            requests.length === 0

                ? 'No Pickup Requests Yet'

                : 'No Matching Requests';

        emptyState.querySelector('p').textContent =

            requests.length === 0

                ? 'Passenger pickup requests will appear here once passengers submit a request.'

                : 'Try changing your search keyword or selected filters.';

        requestCount.textContent =

            'Showing ' +

            count +

            ' of ' +

            requests.length +

            ' requests';

        syncStatusTabs();
    }


    // ==========================================
    // GRID AND LIST VIEW
    // ==========================================

    function setView(view) {

        currentView = view === 'list'

            ? 'list'

            : 'grid';

        document.querySelectorAll(
            '.pc-view-toggle button'
        ).forEach(function (button) {

            const active =
                button.dataset.view === currentView;

            button.classList.toggle(
                'active',
                active
            );

            button.setAttribute(
                'aria-pressed',
                String(active)
            );

        });

        try {

            localStorage.setItem(
                'sakayta-admin-pickup-view',
                currentView
            );

        } catch (error) {

            // View remains functional
            // without localStorage.
        }

        filterRequests();
    }


    // ==========================================
    // CREATE MODAL DETAIL ITEM
    // ==========================================

    function detailItem(label, value) {

        const item = createElement(
            'div',
            'pickup-detail-item'
        );

        const heading = createElement(
            'span',
            '',
            label
        );

        const content = createElement(
            'strong',
            '',
            value === null ||
            value === undefined ||
            value === ''

                ? 'Not available'

                : value
        );

        item.append(
            heading,
            content
        );

        return item;
    }


    // ==========================================
    // CREATE MODAL SECTION
    // ==========================================

    function detailSection(
        title,
        iconName,
        fields
    ) {

        const section = createElement(
            'section',
            'pickup-detail-section'
        );

        const heading = createElement('h3');

        heading.append(

            icon(iconName),

            document.createTextNode(title)
        );

        const grid = createElement(
            'div',
            'pickup-detail-grid'
        );

        fields.forEach(function ([label, value]) {

            grid.append(
                detailItem(label, value)
            );

        });

        section.append(
            heading,
            grid
        );

        return section;
    }


    // ==========================================
    // VALIDATE PICKUP COORDINATES
    // ==========================================

    function validCoordinates(latitude, longitude) {

        if (

            latitude === null ||

            longitude === null ||

            latitude === undefined ||

            longitude === undefined ||

            String(latitude).trim() === '' ||

            String(longitude).trim() === ''

        ) {
            return false;
        }

        const lat = Number(latitude);

        const lng = Number(longitude);

        return (

            Number.isFinite(lat) &&

            Number.isFinite(lng) &&

            lat >= -90 &&

            lat <= 90 &&

            lng >= -180 &&

            lng <= 180
        );
    }


    // ==========================================
    // CREATE TIMELINE ITEM
    // ==========================================

    function timelineItem(
        title,
        description,
        iconName
    ) {

        const item = createElement(
            'div',
            'pc-timeline-item'
        );

        const symbol = createElement(
            'div',
            'pc-timeline-icon'
        );

        symbol.append(
            icon(iconName)
        );

        const content = createElement(
            'div',
            'pc-timeline-content'
        );

        content.append(

            createElement(
                'strong',
                '',
                title
            ),

            createElement(
                'span',
                '',
                description
            )
        );

        item.append(
            symbol,
            content
        );

        return item;
    }


    // ==========================================
    // REQUEST TIMELINE
    // ==========================================

    function createTimeline(request) {

        const section = createElement(
            'section',
            'pickup-detail-section'
        );

        const heading = createElement('h3');

        heading.append(

            icon('clock-history'),

            document.createTextNode(
                'Request Timeline'
            )
        );

        const timeline = createElement(
            'div',
            'pc-timeline'
        );


        // REQUEST SUBMITTED

        timeline.append(

            timelineItem(

                'Request Submitted',

                formatDateTime(
                    request.requested_at
                ),

                'clipboard-check'
            )
        );


        // CONFIRMATION RECORD

        if (request.confirmed_at) {

            timeline.append(

                timelineItem(

                    'Driver Confirmed Request',

                    formatDateTime(
                        request.confirmed_at
                    ),

                    'check-circle'
                )
            );
        }


        // PICKUP RECORD

        if (request.picked_up_at) {

            timeline.append(

                timelineItem(

                    'Passenger Picked Up',

                    formatDateTime(
                        request.picked_up_at
                    ),

                    'geo-alt-fill'
                )
            );
        }


        // CURRENT STATUS

        timeline.append(

            timelineItem(

                'Current Status: ' +

                (
                    statusLabels[
                        request.request_status
                    ] || request.request_status
                ),

                request.updated_at

                    ? 'Last record update: ' +

                      formatDateTime(
                          request.updated_at
                      )

                    : 'Update time not recorded',

                'activity'
            )
        );

        section.append(

            heading,

            timeline,

            createElement(

                'p',

                'pc-timeline-note',

                'Timeline displays recorded request timestamps. The last update is not necessarily the exact time of a status change.'
            )
        );

        return section;
    }


    // ==========================================
    // VIEW REQUEST DETAILS
    // ==========================================

    function viewRequest(id) {

        const request = requests.find(

            item =>

                String(item.request_id) ===
                String(id)
        );

        if (!request) {
            return;
        }

        $('modalRequestId').textContent =
            requestId(request.request_id);

        modalContent.replaceChildren();


        // ==========================================
        // MODAL SUMMARY
        // ==========================================

        const summary = createElement(
            'div',
            'pc-modal-summary'
        );

        const summaryText = createElement('div');

        summaryText.append(

            createElement(
                'h3',
                '',
                request.passenger_name || 'Passenger'
            ),

            createElement(
                'p',
                '',
                request.route_name || 'Route unavailable'
            )
        );

        summary.append(

            summaryText,

            statusBadge(
                request.request_status
            )
        );

        modalContent.append(summary);


        // ==========================================
        // PASSENGER DETAILS
        // ==========================================

        modalContent.append(

            detailSection(

                'Passenger Information',

                'person-circle',

                [

                    [
                        'Passenger Name',
                        request.passenger_name
                    ],

                    [
                        'Contact Number',
                        request.passenger_phone
                    ],

                    [
                        'Requested Seats',
                        request.number_of_seats
                    ],

                    [
                        'Estimated Total Fare',
                        money(request.total_fare)
                    ]
                ]
            )
        );


        // ==========================================
        // TRIP DETAILS
        // ==========================================

        modalContent.append(

            detailSection(

                'Trip and Vehicle Information',

                'bus-front',

                [

                    [
                        'Assigned Route',
                        request.route_name
                    ],

                    [
                        'Vehicle Name',
                        request.vehicle_name
                    ],

                    [
                        'Vehicle Type',
                        request.type_name
                    ],

                    [
                        'Plate Number',
                        request.plate_number
                    ],

                    [
                        'Assigned Driver',
                        request.driver_name
                    ],

                    [
                        'Driver Contact Number',
                        request.driver_phone
                    ],

                    [
                        'Travel Schedule',

                        formatDateTime(
                            request.departure_date,
                            request.departure_time
                        )
                    ],

                    [
                        'Trip Status',
                        request.trip_status
                    ],

                    [
                        'Fare per Passenger',
                        money(request.fare)
                    ]
                ]
            )
        );


        // ==========================================
        // PICKUP LOCATION
        // ==========================================

        const location = detailSection(

            'Pickup Location',

            'geo-alt-fill',

            [

                [
                    'Pickup Address',
                    request.pickup_address
                ],

                [
                    'Latitude',
                    request.pickup_latitude
                ],

                [
                    'Longitude',
                    request.pickup_longitude
                ]
            ]
        );

        if (

            validCoordinates(

                request.pickup_latitude,

                request.pickup_longitude

            )

        ) {

            const mapLink = createElement(
                'a',
                'pc-map-link'
            );

            const coordinates =

                Number(request.pickup_latitude) +

                ',' +

                Number(request.pickup_longitude);

            mapLink.href =

                'https://www.google.com/maps/search/?api=1&query=' +

                encodeURIComponent(coordinates);

            mapLink.target = '_blank';

            mapLink.rel = 'noopener noreferrer';

            mapLink.append(

                icon('map'),

                document.createTextNode(
                    'View Pickup Location'
                ),

                icon('box-arrow-up-right')
            );

            location.append(mapLink);
        }

        modalContent.append(location);


        // ==========================================
        // NOTES
        // ==========================================

        modalContent.append(

            detailSection(

                'Passenger and Driver Notes',

                'chat-left-text',

                [

                    [
                        'Passenger Notes',

                        request.passenger_notes ||

                        'No passenger notes.'
                    ],

                    [
                        'Driver Notes',

                        request.driver_notes ||

                        'No driver notes.'
                    ]
                ]
            )
        );


        // ==========================================
        // TIMELINE
        // ==========================================

        modalContent.append(
            createTimeline(request)
        );

        if (!modal.open) {

            modal.showModal();
        }

        modal.scrollTop = 0;
    }


    // ==========================================
    // SEARCH EVENTS
    // ==========================================

    search.addEventListener(
        'input',
        filterRequests
    );

    statusFilter.addEventListener(
        'change',
        filterRequests
    );

    dateFilter.addEventListener(
        'change',
        filterRequests
    );


    // ==========================================
    // CLEAR FILTERS
    // ==========================================

    clearFilters.addEventListener(
        'click',
        function () {

            search.value = '';

            statusFilter.value = '';

            dateFilter.value = '';

            filterRequests();

        }
    );


    // ==========================================
    // STATUS TAB EVENTS
    // ==========================================

    document.querySelectorAll(
        '.pc-status-tabs button'
    ).forEach(function (button) {

        button.addEventListener(
            'click',
            function () {

                statusFilter.value =
                    button.dataset.status;

                filterRequests();

            }
        );

    });


    // ==========================================
    // VIEW TOGGLE EVENTS
    // ==========================================

    document.querySelectorAll(
        '.pc-view-toggle button'
    ).forEach(function (button) {

        button.addEventListener(
            'click',
            function () {

                setView(
                    button.dataset.view
                );

            }
        );

    });


    // ==========================================
    // OPEN DETAILS MODAL
    // ==========================================

    document.querySelector(
        '.pc-directory'
    ).addEventListener(

        'click',

        function (event) {

            const button = event.target.closest(
                '.pickup-view-btn'
            );

            if (!button) {
                return;
            }

            viewRequest(
                button.dataset.requestId
            );

        }
    );


    // ==========================================
    // CLOSE DETAILS MODAL
    // ==========================================

    $('closePickupModal').addEventListener(

        'click',

        function () {

            modal.close();

        }
    );

    $('closePickupDetails').addEventListener(

        'click',

        function () {

            modal.close();

        }
    );

    modal.addEventListener(

        'click',

        function (event) {

            if (event.target !== modal) {
                return;
            }

            const rect =
                modal.getBoundingClientRect();

            const outside =

                event.clientX < rect.left ||

                event.clientX > rect.right ||

                event.clientY < rect.top ||

                event.clientY > rect.bottom;

            if (outside) {

                modal.close();
            }

        }
    );


    // ==========================================
    // INITIALIZE WORKSPACE
    // ==========================================

    renderCards();

    animateStatistics();

    let savedView = 'grid';

    try {

        savedView = localStorage.getItem(

            'sakayta-admin-pickup-view'

        ) || 'grid';

    } catch (error) {

        // Default grid view.
    }

    setView(savedView);

});
