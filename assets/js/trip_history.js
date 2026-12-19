
document.addEventListener('DOMContentLoaded', function () {

    const page = document.querySelector(
        '.passenger-history-page'
    );

    if (!page) return;

    const statusFilter = document.getElementById(
        'historyStatusFilter'
    );

    const historyRows = Array.from(
        page.querySelectorAll('.history-row')
    );

    const noHistoryResults = document.getElementById(
        'noHistoryResults'
    );

    const tableWrapper = page.querySelector(
        '.history-table-wrapper'
    );

    const cardHeader = page.querySelector(
        '.history-card-header'
    );

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    let currentStatus = 'all';
    let currentView = 'cards';

    const tripCards = [];


    // ==========================================
    // ANIMATED BANNER
    // ==========================================

    const banner = document.createElement('section');

    banner.className = 'ph-banner';

    banner.innerHTML = `
        <div class="ph-banner-content">

            <span class="ph-banner-label">
                SAKAYTA · TRAVEL HISTORY
            </span>

            <h1>Every journey tells a story.</h1>

            <p>
                Revisit your previous journeys and
                explore your travel records in one place.
            </p>

            <a href="find_ride.php"
               class="history-ride-btn">

                <i class="bi bi-search"></i>
                Find a Ride

            </a>

        </div>

        <div class="ph-banner-art"
             aria-hidden="true">

            <svg viewBox="0 0 320 260"
                 xmlns="http://www.w3.org/2000/svg">

                <circle cx="160"
                        cy="130"
                        r="118"
                        fill="#FFFFFF"
                        opacity=".06"/>

                <circle cx="160"
                        cy="130"
                        r="100"
                        fill="none"
                        stroke="#FFFFFF"
                        opacity=".15"/>

                <!-- TRAVEL RECORD -->

                <g class="ph-ticket-art">

                    <g transform="rotate(-9 150 125)">

                        <rect x="65"
                              y="35"
                              width="160"
                              height="190"
                              rx="16"
                              fill="#B6DCD0"/>

                        <rect x="80"
                              y="23"
                              width="160"
                              height="190"
                              rx="16"
                              fill="#FFFFFF"/>

                        <rect x="96"
                              y="42"
                              width="128"
                              height="42"
                              rx="9"
                              fill="#EAF5F0"/>

                        <rect x="110"
                              y="52"
                              width="85"
                              height="8"
                              rx="4"
                              fill="#087F68"/>

                        <rect x="110"
                              y="67"
                              width="55"
                              height="5"
                              rx="2"
                              fill="#B6DCD0"/>

                        <circle cx="110"
                                cy="108"
                                r="10"
                                fill="#087F68"/>

                        <path d="M105 108
                                 L109 112
                                 L116 104"
                              fill="none"
                              stroke="#FFFFFF"
                              stroke-width="2.5"/>

                        <rect x="130"
                              y="104"
                              width="80"
                              height="8"
                              rx="4"
                              fill="#B6DCD0"/>

                        <circle cx="110"
                                cy="140"
                                r="10"
                                fill="#087F68"/>

                        <path d="M105 140
                                 L109 144
                                 L116 136"
                              fill="none"
                              stroke="#FFFFFF"
                              stroke-width="2.5"/>

                        <rect x="130"
                              y="136"
                              width="80"
                              height="8"
                              rx="4"
                              fill="#B6DCD0"/>

                        <circle cx="110"
                                cy="172"
                                r="10"
                                fill="#087F68"/>

                        <path d="M105 172
                                 L109 176
                                 L116 168"
                              fill="none"
                              stroke="#FFFFFF"
                              stroke-width="2.5"/>

                        <rect x="130"
                              y="168"
                              width="80"
                              height="8"
                              rx="4"
                              fill="#B6DCD0"/>

                    </g>

                </g>

                <!-- HISTORY CLOCK -->

                <g class="ph-clock-art">

                    <circle cx="250"
                            cy="185"
                            r="44"
                            fill="#087F68"
                            stroke="#FFFFFF"
                            stroke-width="5"/>

                    <path d="M250 158
                             V185
                             L270 197"
                          fill="none"
                          stroke="#FFFFFF"
                          stroke-width="5"
                          stroke-linecap="round"/>

                    <circle cx="250"
                            cy="185"
                            r="4"
                            fill="#FFFFFF"/>

                </g>

                <!-- VEHICLE -->

                <g class="ph-bus-art">

                    <rect x="25"
                          y="180"
                          width="120"
                          height="54"
                          rx="12"
                          fill="#FFFFFF"/>

                    <rect x="35"
                          y="188"
                          width="27"
                          height="23"
                          rx="4"
                          fill="#087F68"/>

                    <rect x="68"
                          y="188"
                          width="27"
                          height="23"
                          rx="4"
                          fill="#087F68"/>

                    <rect x="101"
                          y="188"
                          width="34"
                          height="23"
                          rx="4"
                          fill="#087F68"/>

                    <rect x="25"
                          y="220"
                          width="120"
                          height="7"
                          fill="#49B89B"/>

                    <circle cx="49"
                            cy="233"
                            r="12"
                            fill="#142D28"
                            stroke="#FFFFFF"
                            stroke-width="3"/>

                    <circle cx="120"
                            cy="233"
                            r="12"
                            fill="#142D28"
                            stroke="#FFFFFF"
                            stroke-width="3"/>

                </g>

            </svg>

        </div>
    `;

    page.prepend(banner);


    // ==========================================
    // ANIMATED STATISTICS
    // ==========================================

    function animateCounters() {

        page.querySelectorAll('.history-stat-card h2')
            .forEach(function (counter) {

                const target = Number(
                    counter.textContent.trim()
                );

                if (!Number.isFinite(target)) return;

                if (reducedMotion || target === 0) {
                    counter.textContent = target;
                    return;
                }

                let startTime = null;

                const duration = 1800;

                function update(timestamp) {

                    if (startTime === null) {
                        startTime = timestamp;
                    }

                    const progress = Math.min(
                        (timestamp - startTime) / duration,
                        1
                    );

                    const eased =
                        1 - Math.pow(1 - progress, 3);

                    counter.textContent = Math.floor(
                        target * eased
                    );

                    if (progress < 1) {

                        requestAnimationFrame(update);

                    } else {

                        counter.textContent = target;

                    }

                }

                requestAnimationFrame(update);

            });

    }

    animateCounters();


    // ==========================================
    // SAFE ELEMENT HELPERS
    // ==========================================

    function createElement(tag, className, text) {

        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text !== undefined) {
            element.textContent = text;
        }

        return element;

    }

    function createIcon(className) {

        const icon = createElement('i', className);

        icon.setAttribute('aria-hidden', 'true');

        return icon;

    }

    function cleanText(element) {

        return element
            ? element.textContent.replace(/\s+/g, ' ').trim()
            : '';

    }


    // ==========================================
    // OPEN TRIP DETAILS
    // ==========================================

    function openTripDetails(modalId) {

        const modal = document.getElementById(modalId);

        if (modal && !modal.open) {

            modal.showModal();

        }

    }


    // ==========================================
    // CREATE DETAIL CARD
    // ==========================================

    function createDetail(label, value, iconClass, subtext) {

        const detail = createElement(
            'div',
            'ph-detail'
        );

        const heading = createElement('span');

        heading.append(
            createIcon(iconClass),
            document.createTextNode(label)
        );

        detail.append(
            heading,
            createElement('strong', '', value)
        );

        if (subtext) {

            detail.append(
                createElement('small', '', subtext)
            );

        }

        return detail;

    }


    // ==========================================
    // GENERATE MODERN TRIP CARDS
    // ==========================================

    const cardList = createElement(
        'div',
        'ph-card-list'
    );

    historyRows.forEach(function (row) {

        const cells = row.querySelectorAll('td');

        if (cells.length < 8) return;

        const requestId = cleanText(cells[0]);

        const routeElement = cells[1].querySelector(
            '.history-route strong'
        );

        const routeCopy = routeElement
            ? routeElement.cloneNode(true)
            : null;

        if (routeCopy) {

            routeCopy.querySelectorAll('i')
                .forEach(function (icon) {

                    icon.replaceWith(
                        document.createTextNode(' → ')
                    );

                });

        }

        const route = cleanText(routeCopy || cells[1]);

        const vehicle = cleanText(
            cells[2].querySelector('.history-vehicle')
        );

        const plate = cleanText(
            cells[2].querySelector('small')
        );

        const date = cleanText(
            cells[3].querySelector('strong')
        );

        const time = cleanText(
            cells[3].querySelector('small')
        );

        const seats = cleanText(cells[4]);

        const fare = cleanText(cells[5]);

        const status = row.dataset.status;

        const statusLabel = cleanText(cells[6]);

        const originalButton = cells[7].querySelector(
            '.view-history-btn'
        );

        const modalId = originalButton
            ? originalButton.dataset.modalId
            : '';

        const vehicleIcon = vehicle.toLowerCase() === 'bus'
            ? 'bi bi-bus-front-fill'
            : 'bi bi-car-front-fill';


        // CARD

        const card = createElement(
            'article',
            'ph-trip-card'
        );

        card.dataset.status = status;


        // HEADER

        const header = createElement(
            'div',
            'ph-trip-header'
        );

        const iconBox = createElement(
            'div',
            'ph-trip-icon'
        );

        iconBox.append(
            createIcon(vehicleIcon)
        );

        const title = createElement(
            'div',
            'ph-trip-title'
        );

        title.append(
            createElement(
                'span',
                '',
                'REQUEST ' + requestId
            ),
            createElement(
                'h3',
                '',
                route
            )
        );

        const badge = createElement(
            'span',
            'history-status ' + status,
            statusLabel
        );

        header.append(
            iconBox,
            title,
            badge
        );


        // ROUTE LINE

        const routeLine = createElement(
            'div',
            'ph-route-line'
        );

        routeLine.setAttribute('aria-hidden', 'true');

        const routeVehicle = createElement(
            'span',
            'ph-route-bus'
        );

        routeVehicle.append(
            createIcon(vehicleIcon)
        );

        routeLine.append(
            createElement('span', 'ph-route-dot'),
            routeVehicle,
            createElement('span', 'ph-route-dot')
        );


        // DETAILS

        const details = createElement(
            'div',
            'ph-trip-details'
        );

        details.append(

            createDetail(
                'Travel Date',
                date,
                'bi bi-calendar-event',
                time
            ),

            createDetail(
                'Vehicle',
                vehicle,
                vehicleIcon,
                plate
            ),

            createDetail(
                'Requested Seats',
                seats + ' seat(s)',
                'bi bi-people'
            )

        );


        // FOOTER

        const footer = createElement(
            'div',
            'ph-trip-footer'
        );

        const fareBox = createElement(
            'div',
            'ph-fare'
        );

        fareBox.append(
            createElement(
                'span',
                '',
                'Estimated Fare'
            ),
            createElement(
                'strong',
                '',
                fare
            )
        );

        footer.append(fareBox);

        if (modalId) {

            const viewButton = createElement(
                'button',
                'view-history-btn'
            );

            viewButton.type = 'button';

            viewButton.append(
                createIcon('bi bi-eye'),
                document.createTextNode('View Details')
            );

            viewButton.addEventListener(
                'click',
                function () {

                    openTripDetails(modalId);

                }
            );

            footer.append(viewButton);

        }

        card.append(
            header,
            routeLine,
            details,
            footer
        );

        cardList.append(card);

        tripCards.push(card);

    });


    if (tableWrapper) {

        tableWrapper.after(cardList);

    }


    // ==========================================
    // RECORD COUNT
    // ==========================================

    const recordCount = createElement(
        'div',
        'ph-record-count'
    );

    recordCount.setAttribute('aria-live', 'polite');

    if (historyRows.length > 0) {

        const historyCard = page.querySelector(
            '.history-card'
        );

        if (historyCard) {

            historyCard.append(recordCount);

        }

    }


    // ==========================================
    // STATUS TABS
    // ==========================================

    const tabs = createElement(
        'div',
        'ph-tabs'
    );

    const statuses = [

        {
            value: 'all',
            label: 'All Records',
            icon: 'bi bi-grid'
        },

        {
            value: 'completed',
            label: 'Completed',
            icon: 'bi bi-check-circle'
        },

        {
            value: 'cancelled',
            label: 'Cancelled',
            icon: 'bi bi-x-circle'
        }

    ];

    statuses.forEach(function (status) {

        const count = status.value === 'all'
            ? historyRows.length
            : historyRows.filter(function (row) {

                return row.dataset.status === status.value;

            }).length;

        const button = createElement(
            'button',
            'ph-tab'
        );

        button.type = 'button';

        button.dataset.status = status.value;

        button.append(
            createIcon(status.icon),
            createElement('span', '', status.label),
            createElement('span', 'ph-tab-count', count)
        );

        button.addEventListener('click', function () {

            currentStatus = status.value;

            if (statusFilter) {

                statusFilter.value = status.value;

            }

            filterHistory();

        });

        tabs.append(button);

    });


    // ==========================================
    // CARD / TABLE VIEW SWITCH
    // ==========================================

    const viewSwitch = createElement(
        'div',
        'ph-view-switch'
    );

    const cardViewButton = createElement(
        'button',
        'ph-view-btn'
    );

    cardViewButton.type = 'button';
    cardViewButton.title = 'Card view';

    cardViewButton.setAttribute(
        'aria-label',
        'Card view'
    );

    cardViewButton.append(
        createIcon('bi bi-grid-fill')
    );

    const tableViewButton = createElement(
        'button',
        'ph-view-btn'
    );

    tableViewButton.type = 'button';
    tableViewButton.title = 'Table view';

    tableViewButton.setAttribute(
        'aria-label',
        'Table view'
    );

    tableViewButton.append(
        createIcon('bi bi-list-ul')
    );

    viewSwitch.append(
        cardViewButton,
        tableViewButton
    );

    if (historyRows.length > 0) {

        tabs.append(viewSwitch);

    }

    if (cardHeader) {

        cardHeader.append(tabs);

        const originalFilter = cardHeader.querySelector(
            '.history-filter'
        );

        if (originalFilter) {

            originalFilter.hidden = true;

        }

    }


    function updateView() {

        const isCardView = currentView === 'cards';

        if (tableWrapper) {

            tableWrapper.hidden = isCardView;

        }

        cardList.hidden = !isCardView;

        cardViewButton.classList.toggle(
            'active',
            isCardView
        );

        tableViewButton.classList.toggle(
            'active',
            !isCardView
        );

        cardViewButton.setAttribute(
            'aria-pressed',
            String(isCardView)
        );

        tableViewButton.setAttribute(
            'aria-pressed',
            String(!isCardView)
        );

    }

    cardViewButton.addEventListener('click', function () {

        currentView = 'cards';

        updateView();

    });

    tableViewButton.addEventListener('click', function () {

        currentView = 'table';

        updateView();

    });


    // ==========================================
    // FILTER HISTORY
    // ==========================================

    function filterHistory() {

        let visibleCount = 0;

        historyRows.forEach(function (row) {

            const visible =
                currentStatus === 'all' ||
                row.dataset.status === currentStatus;

            row.hidden = !visible;

            if (visible) {

                visibleCount++;

            }

        });

        tripCards.forEach(function (card) {

            const visible =
                currentStatus === 'all' ||
                card.dataset.status === currentStatus;

            card.hidden = !visible;

        });

        if (noHistoryResults) {

            noHistoryResults.hidden =
                visibleCount !== 0;

        }

        tabs.querySelectorAll('.ph-tab')
            .forEach(function (button) {

                const active =
                    button.dataset.status === currentStatus;

                button.classList.toggle(
                    'active',
                    active
                );

                button.setAttribute(
                    'aria-pressed',
                    String(active)
                );

            });

        recordCount.textContent =
            'Showing ' + visibleCount +
            ' of ' + historyRows.length +
            ' travel records';

    }

    if (statusFilter) {

        statusFilter.addEventListener(
            'change',
            function () {

                currentStatus = this.value;

                filterHistory();

            }
        );

    }

    currentStatus = statusFilter
        ? statusFilter.value
        : 'all';

    updateView();

    filterHistory();


    // ==========================================
    // ORIGINAL TABLE VIEW BUTTONS
    // ==========================================

    historyRows.forEach(function (row) {

        const button = row.querySelector(
            '.view-history-btn'
        );

        if (!button) return;

        button.addEventListener('click', function () {

            openTripDetails(this.dataset.modalId);

        });

    });


    // ==========================================
    // CLOSE TRIP DETAILS MODALS
    // ==========================================

    document.querySelectorAll(
        '.close-history-modal, .history-modal-close-btn'
    ).forEach(function (button) {

        button.addEventListener('click', function () {

            const modal = this.closest('.history-modal');

            if (modal && modal.open) {

                modal.close();

            }

        });

    });


    // ==========================================
    // CLOSE MODAL OUTSIDE
    // ==========================================

    document.querySelectorAll('.history-modal')
        .forEach(function (modal) {

            modal.addEventListener(
                'click',
                function (event) {

                    if (event.target !== modal) return;

                    const rect = modal.getBoundingClientRect();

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

        });


    // ==========================================
    // MODAL DETAIL ICONS
    // ==========================================

    const detailIcons = [

        'bi bi-calendar-event',
        'bi bi-clock',
        'bi bi-car-front',
        'bi bi-bus-front',
        'bi bi-card-text',
        'bi bi-person',
        'bi bi-people',
        'bi bi-wallet2'

    ];

    document.querySelectorAll('.history-modal')
        .forEach(function (modal) {

            modal.querySelectorAll(
                '.history-modal-grid > div > span'
            ).forEach(function (label, index) {

                if (detailIcons[index]) {

                    label.prepend(
                        createIcon(detailIcons[index])
                    );

                }

            });

            const fare = modal.querySelector(
                '.history-modal-fare'
            );

            if (fare) {

                const note = createElement(
                    'p',
                    'ph-fare-note',
                    'This amount is an estimated fare only. ' +
                    'It does not represent a verified payment ' +
                    'or an outstanding balance.'
                );

                fare.after(note);

            }

        });

});
