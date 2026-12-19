document.addEventListener('DOMContentLoaded', function () {

    const page = document.querySelector(
        '.driver-trips-page'
    );

    if (!page) {
        return;
    }

    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    const cards = Array.from(
        page.querySelectorAll('.dt-trip-card')
    );


    // ==========================================
    // PREMIUM ANIMATED BANNER
    // ==========================================

    function createBanner() {

        if (page.querySelector('.dt-banner')) {
            return;
        }

        const banner = document.createElement('section');

        banner.className = 'dt-banner';

        banner.innerHTML = `

            <div class="dt-banner-content">

                <span class="dt-banner-label">
                    SAKAYTA · TRIP OPERATIONS
                </span>

                <h1>Your trips, your journey.</h1>

                <p>
                    Manage your schedules, passengers
                    and assigned transportation trips
                    in one organized workspace.
                </p>

                <div class="dt-banner-tag">

                    <i class="bi bi-signpost-split"></i>

                    Ready for your next journey

                </div>

            </div>

            <div class="dt-banner-art"
                 aria-hidden="true">

                <svg viewBox="0 0 320 210"
                     xmlns="http://www.w3.org/2000/svg">

                    <circle cx="170"
                            cy="100"
                            r="95"
                            fill="#ffffff"
                            opacity=".05"/>

                    <path
                        d="M20 145 Q0 35 120 45 T280 20"
                        stroke="#87b9a9"
                        stroke-width="3"
                        stroke-dasharray="7 9"
                        fill="none"/>

                    <g class="dt-art-pin">

                        <path
                            d="M270 12
                               C240 12 240 42 270 68
                               C300 42 300 12 270 12Z"
                            fill="#49b89b"/>

                        <circle cx="270"
                                cy="33"
                                r="9"
                                fill="#142d28"/>

                    </g>

                    <g class="dt-art-bus">

                        <rect x="25"
                              y="75"
                              width="235"
                              height="100"
                              rx="18"
                              fill="#49b89b"
                              stroke="#a7f3d0"
                              stroke-width="2"/>

                        <rect x="36" y="87"
                              width="48" height="44"
                              rx="5"
                              fill="#d1fae5"/>

                        <rect x="91" y="87"
                              width="48" height="44"
                              rx="5"
                              fill="#d1fae5"/>

                        <rect x="146" y="87"
                              width="48" height="44"
                              rx="5"
                              fill="#d1fae5"/>

                        <rect x="201" y="87"
                              width="48" height="44"
                              rx="5"
                              fill="#d1fae5"/>

                        <rect x="31" y="145"
                              width="223" height="9"
                              rx="3"
                              fill="#eaf5f0"/>

                        <circle cx="75"
                                cy="175"
                                r="19"
                                fill="#142d28"
                                stroke="#91b8ad"
                                stroke-width="3"/>

                        <circle cx="215"
                                cy="175"
                                r="19"
                                fill="#142d28"
                                stroke="#91b8ad"
                                stroke-width="3"/>

                        <circle cx="75"
                                cy="175"
                                r="7"
                                fill="#d1e5de"/>

                        <circle cx="215"
                                cy="175"
                                r="7"
                                fill="#d1e5de"/>

                        <text x="145"
                              y="142"
                              text-anchor="middle"
                              font-size="10"
                              font-weight="700"
                              fill="#142d28">
                            SAKAYTA
                        </text>

                    </g>

                    <path class="dt-art-road"
                          d="M5 203 H315"
                          stroke="#a7f3d0"
                          stroke-width="2"
                          stroke-dasharray="12 8"/>

                </svg>

            </div>

        `;

        page.prepend(banner);

    }


    // ==========================================
    // STATUS FILTER TABS
    // ==========================================

    function createFilterTabs() {

        const filterCard = page.querySelector(
            '.dt-filter-card'
        );

        const statusFilter = document.getElementById(
            'driverTripStatus'
        );

        const clearButton = document.getElementById(
            'clearDriverTripFilters'
        );

        if (
            !filterCard ||
            !statusFilter ||
            filterCard.querySelector('.dt-filter-tabs')
        ) {
            return;
        }

        const statuses = [

            { value: '', label: 'All Trips' },

            { value: 'scheduled', label: 'Scheduled' },

            { value: 'boarding', label: 'Boarding' },

            { value: 'departed', label: 'Departed' },

            { value: 'completed', label: 'Completed' },

            { value: 'cancelled', label: 'Cancelled' }

        ];

        const tabs = document.createElement('div');

        tabs.className = 'dt-filter-tabs';

        tabs.setAttribute('role', 'group');

        tabs.setAttribute(
            'aria-label',
            'Filter trips by status'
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

            button.className = 'dt-filter-tab';

            button.dataset.status = status.value;

            button.textContent = status.label;

            const badge = document.createElement('span');

            badge.className = 'dt-tab-count';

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

            tabs.querySelectorAll('.dt-filter-tab')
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

        const filters = filterCard.querySelector(
            '.dt-filters'
        );

        if (!filters) {
            return;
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
    // ROUTE VISUALIZATION
    // ==========================================

    function createRouteLines() {

        cards.forEach(function (card) {

            const route = card.querySelector(
                '.dt-route'
            );

            if (!route) {
                return;
            }

            const content = route.lastElementChild;

            if (
                !content ||
                content.querySelector('.dt-route-line')
            ) {
                return;
            }

            const line = document.createElement('div');

            line.className = 'dt-route-line';

            line.setAttribute('aria-hidden', 'true');

            line.innerHTML = `

                <span class="dt-route-dot"></span>

                <span class="dt-route-dash"></span>

                <i class="bi bi-bus-front"
                   style="color:#087f68"></i>

                <span class="dt-route-dash"></span>

                <span class="dt-route-dot end"></span>

            `;

            content.appendChild(line);

        });

    }


    // ==========================================
    // ANIMATED STATISTICS COUNTERS
    // ==========================================

    function animateCounters() {

        if (reduceMotion) {
            return;
        }

        const counters = page.querySelectorAll(
            '.dt-stat-card h2'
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
    // INITIALIZE UI
    // ==========================================

    createBanner();

    createFilterTabs();

    createRouteLines();

    animateCounters();

});
