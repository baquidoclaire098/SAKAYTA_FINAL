document.addEventListener('DOMContentLoaded', function () {

    const page = document.querySelector(
        '.driver-pickup-page'
    );

    if (!page) {
        return;
    }

    const cards = Array.from(
        page.querySelectorAll('.dp-request-card')
    );

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;


    // ==========================================
    // ANIMATED BANNER
    // ==========================================

    function createBanner() {

        if (page.querySelector('.dp-banner')) {
            return;
        }

        const banner = document.createElement('section');

        banner.className = 'dp-banner';

        banner.innerHTML = `

            <div class="dp-banner-content">

                <span class="dp-banner-label">
                    SAKAYTA · PASSENGER COORDINATION
                </span>

                <h1>Every passenger matters.</h1>

                <p>
                    Coordinate pickup locations and manage
                    passenger requests for your assigned
                    transportation trips in one workspace.
                </p>

                <div class="dp-banner-tag">

                    <i class="bi bi-geo-alt-fill"></i>

                    Connecting passengers to their destinations

                </div>

            </div>

            <div class="dp-banner-art"
                 aria-hidden="true">

                <svg viewBox="0 0 320 230"
                     xmlns="http://www.w3.org/2000/svg">

                    <circle cx="160"
                            cy="115"
                            r="100"
                            fill="#ffffff"
                            opacity=".05"/>

                    <circle cx="160"
                            cy="115"
                            r="80"
                            fill="none"
                            stroke="#ffffff"
                            stroke-opacity=".08"
                            stroke-width="2"/>

                    <path
                        class="dp-art-route"
                        d="M10 200
                           Q0 30 130 65
                           T310 25"
                        fill="none"
                        stroke="#87b9a9"
                        stroke-width="3"
                        stroke-dasharray="7 9"/>

                    <g class="dp-art-pin">

                        <path
                            d="M260 15
                               C220 15 220 55 260 95
                               C300 55 300 15 260 15Z"
                            fill="#49b89b"/>

                        <circle cx="260"
                                cy="44"
                                r="13"
                                fill="#142d28"/>

                    </g>

                    <g class="dp-art-card">

                        <rect x="35"
                              y="65"
                              width="190"
                              height="145"
                              rx="19"
                              fill="#16483c"
                              opacity=".6"
                              transform="rotate(-9 130 137)"/>

                        <rect x="45"
                              y="60"
                              width="190"
                              height="145"
                              rx="19"
                              fill="#eaf5f0"
                              stroke="#a7f3d0"
                              stroke-width="2"/>

                        <circle cx="90"
                                cy="108"
                                r="27"
                                fill="#087f68"/>

                        <circle cx="90"
                                cy="99"
                                r="9"
                                fill="#ffffff"/>

                        <path
                            d="M73 124
                               Q73 110 90 110
                               Q107 110 107 124Z"
                            fill="#ffffff"/>

                        <rect x="130"
                              y="88"
                              width="83"
                              height="11"
                              rx="5"
                              fill="#87b9a9"/>

                        <rect x="130"
                              y="110"
                              width="62"
                              height="8"
                              rx="4"
                              fill="#b8d9ce"/>

                        <rect x="63"
                              y="146"
                              width="154"
                              height="39"
                              rx="10"
                              fill="#087f68"/>

                        <path
                            d="M127 164
                               L137 174
                               L154 156"
                            stroke="#ffffff"
                            stroke-width="4"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            fill="none"/>

                    </g>

                    <circle cx="20"
                            cy="40"
                            r="5"
                            fill="#a7f3d0"/>

                    <circle cx="290"
                            cy="180"
                            r="7"
                            fill="#49b89b"/>

                    <circle cx="270"
                            cy="205"
                            r="3"
                            fill="#a7f3d0"/>

                </svg>

            </div>

        `;

        page.prepend(banner);

    }


    // ==========================================
    // FILTER TABS
    // ==========================================

    function createFilterTabs() {

        const filterCard = page.querySelector(
            '.dp-filter-card'
        );

        const statusFilter = document.getElementById(
            'driverPickupStatus'
        );

        const clearButton = document.getElementById(
            'clearPickupFilters'
        );

        if (
            !filterCard ||
            !statusFilter ||
            filterCard.querySelector('.dp-filter-tabs')
        ) {
            return;
        }

        const filters = filterCard.querySelector(
            '.dp-filters'
        );

        if (!filters) {
            return;
        }

        const statuses = [

            {
                value: '',
                label: 'All Requests'
            },

            {
                value: 'pending',
                label: 'Pending'
            },

            {
                value: 'confirmed',
                label: 'Confirmed'
            },

            {
                value: 'picked_up',
                label: 'Picked Up'
            },

            {
                value: 'completed',
                label: 'Completed'
            },

            {
                value: 'rejected',
                label: 'Rejected'
            },

            {
                value: 'cancelled',
                label: 'Cancelled'
            }

        ];

        const tabs = document.createElement('div');

        tabs.className = 'dp-filter-tabs';

        tabs.setAttribute('role', 'group');

        tabs.setAttribute(
            'aria-label',
            'Filter passenger requests by status'
        );

        statuses.forEach(function (status) {

            const count = cards.filter(function (card) {

                return (
                    !status.value ||
                    card.dataset.status === status.value
                );

            }).length;

            const button = document.createElement('button');

            button.type = 'button';

            button.className = 'dp-filter-tab';

            button.dataset.status = status.value;

            button.textContent = status.label;

            const badge = document.createElement('span');

            badge.className = 'dp-tab-count';

            badge.textContent = count;

            button.appendChild(badge);

            button.addEventListener('click', function () {

                statusFilter.value = status.value;

                statusFilter.dispatchEvent(
                    new Event('change', {
                        bubbles: true
                    })
                );

                syncTabs();

            });

            tabs.appendChild(button);

        });


        function syncTabs() {

            tabs.querySelectorAll('.dp-filter-tab')
                .forEach(function (button) {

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

        filters.before(tabs);

        statusFilter.addEventListener(
            'change',
            syncTabs
        );

        if (clearButton) {

            clearButton.addEventListener(
                'click',
                function () {

                    setTimeout(syncTabs, 0);

                }
            );

        }

        syncTabs();

    }


    // ==========================================
    // PASSENGER AVATAR INITIALS
    // ==========================================

    function updatePassengerAvatars() {

        cards.forEach(function (card) {

            const avatar = card.querySelector(
                '.dp-avatar'
            );

            const name = card.querySelector(
                '.dp-passenger h3'
            );

            if (!avatar || !name) {
                return;
            }

            const fullName = name.textContent.trim();

            const words = fullName
                .split(/\s+/)
                .filter(Boolean);

            const initials = words.length > 1
                ? (
                    words[0].charAt(0) +
                    words[words.length - 1].charAt(0)
                ).toUpperCase()
                : fullName.slice(0, 2).toUpperCase();

            if (initials) {

                avatar.textContent = initials;

                avatar.setAttribute(
                    'aria-hidden',
                    'true'
                );

            }

        });

    }


    // ==========================================
    // ROUTE VISUALIZATION
    // ==========================================

    function createRouteLines() {

        cards.forEach(function (card) {

            const passenger = card.querySelector(
                '.dp-passenger'
            );

            if (!passenger) {
                return;
            }

            const content = passenger.lastElementChild;

            if (
                !content ||
                content.querySelector('.dp-route-line')
            ) {
                return;
            }

            const line = document.createElement('div');

            line.className = 'dp-route-line';

            line.setAttribute('aria-hidden', 'true');

            line.innerHTML = `

                <span class="dp-route-dot"></span>

                <span class="dp-route-dash"></span>

                <i class="bi bi-bus-front"></i>

                <span class="dp-route-dash"></span>

                <span class="dp-route-dot end"></span>

            `;

            content.appendChild(line);

        });

    }


    // ==========================================
    // ANIMATED STATISTICS
    // ==========================================

    function animateCounters() {

        if (reduceMotion) {
            return;
        }

        const counters = page.querySelectorAll(
            '.dp-stat-card h2'
        );

        counters.forEach(function (counter, index) {

            const originalText =
                counter.textContent.trim();

            const target = Number(
                originalText.replace(/,/g, '')
            );

            if (
                !Number.isSafeInteger(target) ||
                target <= 0
            ) {
                return;
            }

            counter.textContent = '0';

            counter.setAttribute(
                'aria-label',
                originalText
            );

            setTimeout(function () {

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

                    counter.textContent = Math.round(
                        target * eased
                    ).toLocaleString('en-US');

                    if (progress < 1) {

                        requestAnimationFrame(update);

                    } else {

                        counter.textContent = originalText;

                    }

                }

                requestAnimationFrame(update);

            }, index * 120);

        });

    }


    // ==========================================
    // MODAL ICON DESIGN
    // ==========================================

    function initializeModalIcons() {

        const modal = document.getElementById(
            'driverPickupModal'
        );

        if (!modal) {
            return;
        }

        const iconBox = modal.querySelector(
            '.dp-modal-icon'
        );

        if (!iconBox) {
            return;
        }

        const icons = {

            confirm: 'bi-check-circle',

            reject: 'bi-x-circle',

            pickup: 'bi-person-check',

            no_show: 'bi-person-x'

        };

        page.querySelectorAll('.dp-action-btn')
            .forEach(function (button) {

                button.addEventListener(
                    'click',
                    function () {

                        const action = button.dataset.action;

                        const danger =
                            action === 'reject' ||
                            action === 'no_show';

                        iconBox.classList.toggle(
                            'danger',
                            danger
                        );

                        const icon = document.createElement('i');

                        icon.className =
                            'bi ' +
                            (
                                icons[action] ||
                                'bi-question-circle'
                            );

                        iconBox.replaceChildren(icon);

                    }
                );

            });

    }


    // ==========================================
    // INITIALIZE DESIGN
    // ==========================================

    createBanner();

    createFilterTabs();

    updatePassengerAvatars();

    createRouteLines();

    animateCounters();

    initializeModalIcons();

});
