
document.addEventListener('DOMContentLoaded', function () {

    const page = document.querySelector('.users-page');

    if (!page) {
        return;
    }

    const $ = id => document.getElementById(id);

    const stats = page.querySelector('.users-stats');

    const rows = $('userRows');

    const roleFilter = $('roleFilter');

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    if (!stats || !rows || !roleFilter) {
        return;
    }


    // ==========================================
    // PAGE HEADING
    // ==========================================

    const heading = page.querySelector('.users-heading');

    if (heading) {

        const eyebrow = document.createElement('span');

        eyebrow.className = 'ub-eyebrow';

        eyebrow.textContent = 'ACCOUNT ADMINISTRATION';

        heading.prepend(eyebrow);

    }


    // ==========================================
    // GET EXISTING STATISTICS CARDS
    // ==========================================

    const totalCard = $('count-total')
        .closest('.user-stat-card');

    const passengerCard = $('count-passenger')
        .closest('.user-stat-card');

    const driverCard = $('count-driver')
        .closest('.user-stat-card');

    const activeCard = $('count-active')
        .closest('.user-stat-card');

    totalCard.classList.add('ub-community');

    passengerCard.classList.add('ub-passenger');

    driverCard.classList.add('ub-driver');

    activeCard.classList.add('ub-active');


    // ==========================================
    // COMMUNITY CARD
    // ==========================================

    const totalCounter = $('count-total');

    const communityContent = document.createElement('div');

    communityContent.className = 'ub-community-content';

    const communityLabel = document.createElement('span');

    communityLabel.className = 'ub-community-label';

    communityLabel.textContent = 'SAKAYTA COMMUNITY';

    const communityTitle = document.createElement('h3');

    communityTitle.className = 'ub-community-title';

    communityTitle.textContent = 'Registered Users';

    const communityDescription = document.createElement('p');

    communityDescription.className =
        'ub-community-description';

    communityDescription.textContent =
        'Connecting passengers and drivers in one transportation platform.';

    communityContent.append(
        communityLabel,
        totalCounter,
        communityTitle,
        communityDescription
    );

    totalCard.replaceChildren(communityContent);


    // ==========================================
    // CUSTOM COMMUNITY SVG
    // ==========================================

    const artwork = document.createElement('div');

    artwork.className = 'ub-community-art';

    artwork.setAttribute('aria-hidden', 'true');

    artwork.innerHTML = `

        <svg viewBox="0 0 260 270"
             xmlns="http://www.w3.org/2000/svg">

            <circle cx="130" cy="135" r="120"
                    fill="#FFFFFF" opacity=".035"/>

            <circle cx="130" cy="135" r="100"
                    fill="none"
                    stroke="#397361"/>

            <circle cx="130" cy="135" r="78"
                    fill="none"
                    stroke="#397361"
                    stroke-dasharray="5 7"/>

            <path class="ub-connection"
                  d="M55 65 L200 90 L125 205 Z"
                  fill="none"
                  stroke="#91D5BD"
                  stroke-width="2"
                  stroke-dasharray="6 7"/>

            <g class="ub-person-one">

                <circle cx="55" cy="65" r="37"
                        fill="#B5D8CA"
                        stroke="#142D28"
                        stroke-width="5"/>

                <circle cx="55" cy="54" r="11"
                        fill="#FFFFFF"/>

                <path d="M35 85 Q35 65 55 65
                         Q75 65 75 85Z"
                      fill="#FFFFFF"/>

            </g>

            <g class="ub-person-two">

                <circle cx="200" cy="90" r="40"
                        fill="#80B9A5"
                        stroke="#142D28"
                        stroke-width="5"/>

                <circle cx="200" cy="77" r="12"
                        fill="#FFFFFF"/>

                <path d="M178 112 Q178 89 200 89
                         Q222 89 222 112Z"
                      fill="#FFFFFF"/>

            </g>

            <g class="ub-person-three">

                <circle cx="125" cy="195" r="49"
                        fill="#087F68"
                        stroke="#142D28"
                        stroke-width="5"/>

                <circle cx="125" cy="180" r="14"
                        fill="#FFFFFF"/>

                <path d="M98 220 Q98 193 125 193
                         Q152 193 152 220Z"
                      fill="#FFFFFF"/>

                <circle cx="165" cy="230" r="21"
                        fill="#D8F3E6"
                        stroke="#142D28"
                        stroke-width="4"/>

                <path d="M155 230 L162 237 L175 222"
                      stroke="#087F68"
                      stroke-width="4"
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      fill="none"/>

            </g>

        </svg>

    `;

    totalCard.append(artwork);


    // ==========================================
    // ADD PENDING AND INACTIVE STATISTICS
    // ==========================================

    function createStat(id, label, icon, className) {

        const card = document.createElement('div');

        card.className = 'user-stat-card ' + className;

        const iconBox = document.createElement('div');

        iconBox.className = 'user-stat-icon';

        const iconElement = document.createElement('i');

        iconElement.className = 'bi bi-' + icon;

        iconBox.append(iconElement);

        const content = document.createElement('div');

        const caption = document.createElement('span');

        caption.textContent = label;

        const counter = document.createElement('h2');

        counter.id = 'count-' + id;

        counter.textContent = '—';

        content.append(caption, counter);

        card.append(iconBox, content);

        return card;

    }

    const inactiveCard = createStat(
        'inactive',
        'Inactive Accounts',
        'person-x-fill',
        'ub-inactive'
    );

    const pendingCard = createStat(
        'pending',
        'Pending Accounts',
        'clock-history',
        'ub-pending'
    );

    stats.replaceChildren(
        totalCard,
        activeCard,
        inactiveCard,
        passengerCard,
        driverCard,
        pendingCard
    );


    // ==========================================
    // PROGRESS BARS
    // ==========================================

    function createProgress(card) {

        const progress = document.createElement('div');

        progress.className = 'ub-progress';

        progress.setAttribute('aria-hidden', 'true');

        const fill = document.createElement('span');

        fill.className = 'ub-progress-fill';

        progress.append(fill);

        card.append(progress);

        return fill;

    }

    const passengerProgress = createProgress(passengerCard);

    const driverProgress = createProgress(driverCard);

    function readCount(id) {

        const element = $(id);

        const value = Number(
            element.textContent.replace(/,/g, '')
        );

        return Number.isFinite(value) ? value : 0;

    }

    function updateProgress() {

        const total = readCount('count-total');

        const passengers = readCount('count-passenger');

        const drivers = readCount('count-driver');

        passengerProgress.style.width = total > 0
            ? Math.min(passengers / total * 100, 100) + '%'
            : '0%';

        driverProgress.style.width = total > 0
            ? Math.min(drivers / total * 100, 100) + '%'
            : '0%';

    }


    // ==========================================
    // ACCOUNT DIRECTORY HEADING
    // ==========================================

    const directoryHeader = page.querySelector(
        '.admin-card-header'
    );

    if (directoryHeader) {

        const title = directoryHeader.querySelector('h2');

        const description = directoryHeader.querySelector('p');

        if (title) {
            title.textContent = 'Account Directory';
        }

        if (description) {
            description.textContent =
                'View and manage registered accounts.';
        }

    }


    // ==========================================
    // GRID AND LIST VIEW TOGGLE
    // ==========================================

    const refreshButton = $('refreshUsers');

    const controls = document.createElement('div');

    controls.className = 'ub-directory-controls';

    const toggle = document.createElement('div');

    toggle.className = 'ub-view-toggle';

    toggle.setAttribute('role', 'group');

    toggle.setAttribute('aria-label', 'Directory view');

    function createViewButton(icon, label) {

        const button = document.createElement('button');

        button.type = 'button';

        button.className = 'ub-view-btn';

        button.title = label;

        button.setAttribute('aria-label', label);

        const i = document.createElement('i');

        i.className = 'bi bi-' + icon;

        button.append(i);

        return button;

    }

    const gridButton = createViewButton(
        'grid-fill',
        'Grid View'
    );

    const listButton = createViewButton(
        'list-ul',
        'List View'
    );

    toggle.append(gridButton, listButton);

    controls.append(toggle);

    if (refreshButton && refreshButton.parentNode) {

        refreshButton.parentNode.insertBefore(
            controls,
            refreshButton
        );

        controls.append(refreshButton);

    }

    function setView(view) {

        const grid = view === 'grid';

        page.classList.toggle('ub-grid-view', grid);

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
                'sakayta-user-directory-view',
                view
            );

        } catch (error) {
            // View remains functional without storage.
        }

    }

    gridButton.addEventListener('click', function () {
        setView('grid');
    });

    listButton.addEventListener('click', function () {
        setView('list');
    });

    let savedView = 'grid';

    try {

        savedView = localStorage.getItem(
            'sakayta-user-directory-view'
        ) || 'grid';

    } catch (error) {
        // Use the default grid view.
    }

    setView(savedView === 'list' ? 'list' : 'grid');


    // ==========================================
    // ROLE FILTER TABS
    // ==========================================

    const roleTabs = document.createElement('div');

    roleTabs.className = 'ub-role-tabs';

    roleTabs.setAttribute('role', 'group');

    roleTabs.setAttribute('aria-label', 'Filter user roles');

    const tabButtons = [];

    const roleOptions = [
        ['', 'All Users', 'people'],
        ['passenger', 'Passengers', 'person'],
        ['driver', 'Drivers', 'bus-front']
    ];

    function updateRoleTabs() {

        tabButtons.forEach(function (button) {

            const selected =
                button.dataset.role === roleFilter.value;

            button.classList.toggle('active', selected);

            button.setAttribute(
                'aria-pressed',
                String(selected)
            );

        });

    }

    roleOptions.forEach(function (option) {

        const [value, label, icon] = option;

        const button = document.createElement('button');

        button.type = 'button';

        button.className = 'ub-role-tab';

        button.dataset.role = value;

        const i = document.createElement('i');

        i.className = 'bi bi-' + icon;

        button.append(
            i,
            document.createTextNode(label)
        );

        button.addEventListener('click', function () {

            roleFilter.value = value;

            roleFilter.dispatchEvent(
                new Event('change', { bubbles: true })
            );

            updateRoleTabs();

        });

        tabButtons.push(button);

        roleTabs.append(button);

    });

    const filters = page.querySelector('.user-filters');

    if (filters) {

        filters.parentNode.insertBefore(
            roleTabs,
            filters
        );

        roleFilter.classList.add('ub-filter-hidden');

    }

    roleFilter.addEventListener('change', updateRoleTabs);

    updateRoleTabs();


    // ==========================================
    // INITIALS AVATARS
    // ==========================================

    function getInitials(name) {

        return String(name || 'User')
            .trim()
            .split(/\s+/)
            .slice(0, 2)
            .map(word => Array.from(word)[0] || '')
            .join('')
            .toUpperCase();

    }

    function enhanceRows() {

        Array.from(rows.children).forEach(
            function (row, index) {

                if (row.dataset.bentoReady === 'true') {
                    return;
                }

                const name = row.querySelector(
                    '.user-table-info strong'
                );

                const avatar = row.querySelector(
                    '.user-table-avatar'
                );

                const role = row.querySelector('.user-role');

                if (!name || !avatar) {
                    return;
                }

                avatar.textContent = getInitials(
                    name.textContent
                );

                const roleName = role
                    ? role.textContent.trim().toLowerCase()
                    : '';

                if (
                    ['passenger', 'driver', 'admin']
                        .includes(roleName)
                ) {

                    avatar.classList.add(roleName);

                }

                row.style.setProperty(
                    '--ub-card-delay',
                    Math.min(index, 8) * 120 + 'ms'
                );

                row.dataset.bentoReady = 'true';

            }
        );

    }

    const rowObserver = new MutationObserver(function () {

        enhanceRows();

        updateProgress();

    });

    rowObserver.observe(rows, {
        childList: true
    });

    enhanceRows();


    // ==========================================
    // SMOOTH STATISTICS COUNTERS
    // ==========================================

    const animatedCounters = new WeakSet();

    const counterIds = [
        'count-total',
        'count-active',
        'count-inactive',
        'count-passenger',
        'count-driver',
        'count-pending'
    ];

    function animateCounter(element) {

        if (animatedCounters.has(element)) {
            return;
        }

        const target = Number(
            element.textContent.replace(/,/g, '')
        );

        if (
            !Number.isSafeInteger(target) ||
            target < 0
        ) {
            return;
        }

        animatedCounters.add(element);

        if (target === 0 || reducedMotion) {
            return;
        }

        const duration = 1600;

        const startTime = performance.now();

        let lastValue = element.textContent;

        function animate(timestamp) {

            // Stop if the original users.js updates
            // the counter while animation is running.

            if (element.textContent !== lastValue) {
                return;
            }

            const progress = Math.min(
                (timestamp - startTime) / duration,
                1
            );

            const eased = 1 - Math.pow(
                1 - progress,
                3
            );

            lastValue = String(
                Math.floor(target * eased)
            );

            element.textContent = lastValue;

            if (progress < 1) {

                requestAnimationFrame(animate);

            } else {

                element.textContent = String(target);

                updateProgress();

            }

        }

        requestAnimationFrame(animate);

    }

    counterIds.forEach(function (id) {

        const counter = $(id);

        if (!counter) {
            return;
        }

        const observer = new MutationObserver(
            function () {

                if (!animatedCounters.has(counter)) {

                    updateProgress();

                    animateCounter(counter);

                }

            }
        );

        observer.observe(counter, {
            childList: true,
            characterData: true,
            subtree: true
        });

        animateCounter(counter);

    });

    updateProgress();

});
