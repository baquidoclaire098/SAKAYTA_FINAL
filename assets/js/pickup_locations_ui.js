document.addEventListener('DOMContentLoaded', function () {

    const page = document.querySelector(
        '.pickup-location-page'
    );

    if (!page) {
        return;
    }

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;


    // ==========================================
    // ANIMATED NAVIGATION BANNER
    // ==========================================

    function createBanner() {

        if (page.querySelector('.pl-banner')) {
            return;
        }

        const banner = document.createElement('section');

        banner.className = 'pl-banner';

        banner.innerHTML = `

            <div class="pl-banner-content">

                <span class="pl-banner-label">
                    SAKAYTA · PICKUP NAVIGATION
                </span>

                <h1>Navigate with confidence.</h1>

                <p>
                    Locate passengers and coordinate pickup
                    points for your assigned trips through
                    one interactive navigation workspace.
                </p>

                <div class="pl-banner-tag">

                    <i class="bi bi-geo-alt-fill"></i>

                    Smarter passenger coordination

                </div>

            </div>

            <div class="pl-banner-art"
                 aria-hidden="true">

                <svg viewBox="0 0 340 260"
                     xmlns="http://www.w3.org/2000/svg">

                    <circle cx="170"
                            cy="130"
                            r="115"
                            fill="#ffffff"
                            opacity=".05"/>

                    <g class="pl-art-map">

                        <path
                            d="M20 75
                               L115 40
                               L220 80
                               L320 40
                               L320 200
                               L220 240
                               L115 200
                               L20 235Z"
                            fill="#eaf5f0"
                            stroke="#ffffff"
                            stroke-width="2"/>

                        <path
                            d="M115 40
                               L220 80
                               L220 240
                               L115 200Z"
                            fill="#b8d9ce"/>

                        <path
                            d="M20 125
                               L115 90
                               L220 130
                               L320 90"
                            fill="none"
                            stroke="#ffffff"
                            stroke-width="9"/>

                        <path
                            d="M65 60
                               L65 220"
                            stroke="#ffffff"
                            stroke-width="7"/>

                        <path
                            d="M260 65
                               L260 224"
                            stroke="#ffffff"
                            stroke-width="7"/>

                        <path
                            class="pl-art-route"
                            d="M45 190
                               Q85 85 145 145
                               T285 85"
                            fill="none"
                            stroke="#087f68"
                            stroke-width="6"
                            stroke-linecap="round"
                            stroke-dasharray="9 8"/>

                        <g transform="translate(75 95)">

                            <g class="pl-art-pin">

                                <path
                                    d="M0 -30
                                       C-35 -30 -35 5 0 35
                                       C35 5 35 -30 0 -30Z"
                                    fill="#087f68"
                                    stroke="#ffffff"
                                    stroke-width="2"/>

                                <circle cy="-9"
                                        r="10"
                                        fill="#ffffff"/>

                            </g>

                        </g>

                        <g transform="translate(175 105)">

                            <g class="pl-art-pin second">

                                <path
                                    d="M0 -30
                                       C-35 -30 -35 5 0 35
                                       C35 5 35 -30 0 -30Z"
                                    fill="#087f68"
                                    stroke="#ffffff"
                                    stroke-width="2"/>

                                <circle cy="-9"
                                        r="10"
                                        fill="#ffffff"/>

                            </g>

                        </g>

                        <g transform="translate(280 55)">

                            <g class="pl-art-pin third">

                                <path
                                    d="M0 -30
                                       C-35 -30 -35 5 0 35
                                       C35 5 35 -30 0 -30Z"
                                    fill="#49b89b"
                                    stroke="#ffffff"
                                    stroke-width="2"/>

                                <circle cy="-9"
                                        r="10"
                                        fill="#ffffff"/>

                            </g>

                        </g>

                        <!-- VEHICLE -->

                        <g transform="translate(115 168)">

                            <rect width="85"
                                  height="42"
                                  rx="9"
                                  fill="#142d28"/>

                            <rect x="8"
                                  y="7"
                                  width="20"
                                  height="16"
                                  rx="3"
                                  fill="#a7f3d0"/>

                            <rect x="34"
                                  y="7"
                                  width="42"
                                  height="16"
                                  rx="3"
                                  fill="#a7f3d0"/>

                            <rect x="7"
                                  y="30"
                                  width="71"
                                  height="5"
                                  rx="2"
                                  fill="#49b89b"/>

                            <circle cx="18"
                                    cy="42"
                                    r="9"
                                    fill="#334155"/>

                            <circle cx="68"
                                    cy="42"
                                    r="9"
                                    fill="#334155"/>

                            <circle cx="18"
                                    cy="42"
                                    r="4"
                                    fill="#cbd5e1"/>

                            <circle cx="68"
                                    cy="42"
                                    r="4"
                                    fill="#cbd5e1"/>

                        </g>

                    </g>

                </svg>

            </div>

        `;

        page.prepend(banner);

    }


    // ==========================================
    // PASSENGER STATUS TABS
    // ==========================================

    function createStatusTabs() {

        const filter = document.getElementById(
            'pickupLocationStatus'
        );

        if (
            !filter ||
            page.querySelector('.pl-filter-tabs')
        ) {
            return;
        }

        const tabs = document.createElement('div');

        tabs.className = 'pl-filter-tabs';

        tabs.setAttribute('role', 'group');

        tabs.setAttribute(
            'aria-label',
            'Passenger pickup status'
        );

        const statuses = [

            {
                value: '',
                label: 'All Locations',
                icon: 'bi-geo-alt'
            },

            {
                value: 'confirmed',
                label: 'Waiting for Pickup',
                icon: 'bi-hourglass-split'
            },

            {
                value: 'picked_up',
                label: 'Picked Up',
                icon: 'bi-person-check'
            }

        ];

        statuses.forEach(function (status) {

            const button = document.createElement('button');

            button.type = 'button';

            button.className = 'pl-filter-tab';

            button.dataset.status = status.value;

            const icon = document.createElement('i');

            icon.className = 'bi ' + status.icon;

            icon.setAttribute('aria-hidden', 'true');

            button.appendChild(icon);

            button.appendChild(
                document.createTextNode(status.label)
            );

            button.addEventListener('click', function () {

                filter.value = status.value;

                filter.dispatchEvent(

                    new Event('change', {

                        bubbles: true

                    })

                );

                syncTabs();

            });

            tabs.appendChild(button);

        });


        function syncTabs() {

            tabs.querySelectorAll('.pl-filter-tab')
                .forEach(function (button) {

                    const active =
                        button.dataset.status === filter.value;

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

        filter.before(tabs);

        filter.hidden = true;

        filter.addEventListener(
            'change',
            syncTabs
        );

        syncTabs();

    }


    // ==========================================
    // ADD ROUTE STOP LEGEND
    // ==========================================

    function addRouteStopLegend() {

        const legend = page.querySelector(
            '.pl-map-legend'
        );

        if (
            !legend ||
            legend.querySelector('.pl-legend-dot.stop')
        ) {
            return;
        }

        const item = document.createElement('span');

        const dot = document.createElement('i');

        dot.className = 'pl-legend-dot stop';

        item.appendChild(dot);

        item.appendChild(
            document.createTextNode('Route Stop')
        );

        legend.appendChild(item);

    }


    // ==========================================
    // PASSENGER ACTION BUTTON ICONS
    // ==========================================

    function initializePassengerCards() {

        const list = document.getElementById(
            'pickupPassengerList'
        );

        if (!list) {
            return;
        }

        function decorateCards() {

            list.querySelectorAll('.pl-passenger-item')
                .forEach(function (card) {

                    if (card.dataset.uiReady === 'true') {
                        return;
                    }

                    card.dataset.uiReady = 'true';

                    const viewButton = card.querySelector(
                        '.pl-passenger-actions button'
                    );

                    const externalLink = card.querySelector(
                        '.pl-passenger-actions a'
                    );

                    if (viewButton) {

                        const icon = document.createElement('i');

                        icon.className = 'bi bi-geo-alt-fill';

                        icon.setAttribute(
                            'aria-hidden',
                            'true'
                        );

                        viewButton.prepend(icon);

                    }

                    if (externalLink) {

                        const icon = document.createElement('i');

                        icon.className = 'bi bi-box-arrow-up-right';

                        icon.setAttribute(
                            'aria-hidden',
                            'true'
                        );

                        externalLink.prepend(icon);

                    }

                });

        }

        const observer = new MutationObserver(
            decorateCards
        );

        observer.observe(list, {

            childList: true

        });

        decorateCards();

    }


    // ==========================================
    // STATISTIC UPDATE ANIMATION
    // ==========================================

    function initializeStatistics() {

        if (reduceMotion) {
            return;
        }

        const ids = [

            'totalPickupLocations',

            'waitingPassengers',

            'pickedUpPassengers'

        ];

        ids.forEach(function (id) {

            const counter = document.getElementById(id);

            if (!counter) {
                return;
            }

            const observer = new MutationObserver(function () {

                if (typeof counter.animate !== 'function') {
                    return;
                }

                counter.getAnimations().forEach(function (animation) {

                    animation.cancel();

                });

                counter.animate(

                    [

                        {
                            opacity: .4,
                            transform: 'translateY(8px)'
                        },

                        {
                            opacity: 1,
                            transform: 'translateY(0)'
                        }

                    ],

                    {
                        duration: 850,
                        easing: 'ease-out'
                    }

                );

            });

            observer.observe(counter, {

                childList: true,

                characterData: true,

                subtree: true

            });

        });

    }


    // ==========================================
    // INITIALIZE WORKSPACE
    // ==========================================

    createBanner();

    createStatusTabs();

    addRouteStopLegend();

    initializePassengerCards();

    initializeStatistics();

});
