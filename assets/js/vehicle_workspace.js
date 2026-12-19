
document.addEventListener('DOMContentLoaded', function () {

    const page = document.querySelector('.vehicle-page');

    if (!page) {
        return;
    }

    const $ = id => document.getElementById(id);

    const stats = page.querySelector('.vehicle-stats');

    const rows = $('vehicleRows');

    const typeFilter = $('filterType');

    const reducedMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)'
    ).matches;

    if (!stats || !rows || !typeFilter) {
        return;
    }


    // ==========================================
    // VEHICLE ILLUSTRATIONS
    // ==========================================

    const busSVG = `

        <svg viewBox="0 0 280 130"
             xmlns="http://www.w3.org/2000/svg"
             aria-hidden="true">

            <ellipse cx="140" cy="113"
                     rx="120" ry="9"
                     fill="#142D28"
                     opacity=".08"/>

            <rect x="12" y="12"
                  width="256" height="92"
                  rx="15"
                  fill="#FFFFFF"
                  stroke="#A7C7B9"
                  stroke-width="2"/>

            <rect x="22" y="24"
                  width="236" height="42"
                  rx="7"
                  fill="#37665A"/>

            <path d="M66 24 V66
                     M112 24 V66
                     M158 24 V66
                     M204 24 V66"
                  stroke="#FFFFFF"
                  stroke-width="5"/>

            <path d="M12 76 H268 V91 H12Z"
                  fill="#087F68"/>

            <rect x="242" y="76"
                  width="19" height="7"
                  rx="3" fill="#FDE68A"/>

            <circle cx="60" cy="104" r="19"
                    fill="#142D28"/>

            <circle cx="220" cy="104" r="19"
                    fill="#142D28"/>

            <circle cx="60" cy="104" r="8"
                    fill="#A7C7B9"/>

            <circle cx="220" cy="104" r="8"
                    fill="#A7C7B9"/>

            <text x="140" y="86"
                  text-anchor="middle"
                  fill="#FFFFFF"
                  font-size="9"
                  font-weight="bold"
                  font-family="Arial">
                SAKAYTA
            </text>

        </svg>

    `;


    const vanSVG = `

        <svg viewBox="0 0 280 130"
             xmlns="http://www.w3.org/2000/svg"
             aria-hidden="true">

            <ellipse cx="140" cy="113"
                     rx="115" ry="9"
                     fill="#142D28"
                     opacity=".08"/>

            <path d="M16 48
                     Q16 22 43 22
                     H172
                     L222 59
                     H251
                     Q265 59 265 76
                     V103
                     H16Z"
                  fill="#FFFFFF"
                  stroke="#A7C7B9"
                  stroke-width="2"/>

            <path d="M39 31 H85 V59 H28Z
                     M94 31 H137 V59 H94Z
                     M146 31 H169 L207 59 H146Z"
                  fill="#487B6B"/>

            <path d="M16 77 H265 V89 H16Z"
                  fill="#087F68"/>

            <rect x="244" y="69"
                  width="17" height="8"
                  rx="3"
                  fill="#FDE68A"/>

            <circle cx="65" cy="103" r="19"
                    fill="#142D28"/>

            <circle cx="219" cy="103" r="19"
                    fill="#142D28"/>

            <circle cx="65" cy="103" r="8"
                    fill="#A7C7B9"/>

            <circle cx="219" cy="103" r="8"
                    fill="#A7C7B9"/>

            <text x="140" y="85"
                  text-anchor="middle"
                  fill="#FFFFFF"
                  font-size="9"
                  font-weight="bold"
                  font-family="Arial">
                SAKAYTA
            </text>

        </svg>

    `;


    // ==========================================
    // PAGE HEADING
    // ==========================================

    const heading = page.querySelector(
        '.vehicle-heading > div'
    );

    if (heading) {

        const eyebrow = document.createElement('span');

        eyebrow.className = 'vf-eyebrow';

        eyebrow.textContent = 'FLEET ADMINISTRATION';

        heading.prepend(eyebrow);

        const description = heading.querySelector('p');

        if (description) {

            description.textContent =
                'Manage and monitor your transportation fleet.';

        }

    }


    // ==========================================
    // MAIN STATISTICS BANNER
    // ==========================================

    const totalCounter = $('count-total');

    const totalCard = totalCounter.closest('.v-stat');

    totalCard.classList.add('vf-hero');

    $('count-available')
        .closest('.v-stat')
        .classList.add('vf-available');

    $('count-unavailable')
        .closest('.v-stat')
        .classList.add('vf-unavailable');

    $('count-maintenance')
        .closest('.v-stat')
        .classList.add('vf-maintenance');


    const heroContent = document.createElement('div');

    heroContent.className = 'vf-hero-content';

    const heroLabel = document.createElement('span');

    heroLabel.className = 'vf-hero-label';

    heroLabel.textContent = 'SAKAYTA FLEET';

    const heroTitle = document.createElement('h3');

    heroTitle.className = 'vf-hero-title';

    heroTitle.textContent = 'Registered Vehicles';

    const heroDescription = document.createElement('p');

    heroDescription.className = 'vf-hero-description';

    heroDescription.textContent =
        'Keeping every journey moving through organized and reliable fleet management.';

    heroContent.append(
        heroLabel,
        totalCounter,
        heroTitle,
        heroDescription
    );

    totalCard.replaceChildren(heroContent);


    // ==========================================
    // HERO BUS AND VAN ARTWORK
    // ==========================================

    const heroArt = document.createElement('div');

    heroArt.className = 'vf-hero-art';

    heroArt.setAttribute('aria-hidden', 'true');

    heroArt.innerHTML = `

        <svg viewBox="0 0 420 250"
             xmlns="http://www.w3.org/2000/svg">

            <circle cx="230" cy="120" r="115"
                    fill="#FFFFFF"
                    opacity=".04"/>

            <circle cx="230" cy="120" r="90"
                    stroke="#397361"
                    fill="none"
                    stroke-dasharray="6 8"/>

            <path class="vf-road-line"
                  d="M10 224 H410"
                  stroke="#80B9A5"
                  stroke-width="3"
                  stroke-dasharray="15 12"/>

            <g class="vf-hero-bus">

                <rect x="18" y="35"
                      width="280" height="135"
                      rx="22"
                      fill="#D6EAE0"/>

                <rect x="32" y="49"
                      width="252" height="62"
                      rx="9"
                      fill="#37665A"/>

                <path d="M83 49 V111
                         M134 49 V111
                         M185 49 V111
                         M236 49 V111"
                      stroke="#D6EAE0"
                      stroke-width="6"/>

                <path d="M18 125 H298 V145 H18Z"
                      fill="#087F68"/>

                <circle cx="70" cy="170" r="24"
                        fill="#142D28"
                        stroke="#80B9A5"
                        stroke-width="5"/>

                <circle cx="250" cy="170" r="24"
                        fill="#142D28"
                        stroke="#80B9A5"
                        stroke-width="5"/>

                <circle cx="70" cy="170" r="9"
                        fill="#B5D8CA"/>

                <circle cx="250" cy="170" r="9"
                        fill="#B5D8CA"/>

            </g>

            <g class="vf-hero-van">

                <path d="M170 155
                         Q170 124 200 124
                         H300
                         L345 159
                         H385
                         Q400 159 400 175
                         V207
                         H170Z"
                      fill="#FFFFFF"
                      stroke="#142D28"
                      stroke-width="3"/>

                <path d="M200 134 H245 V159 H187Z
                         M253 134 H296 L329 159 H253Z"
                      fill="#80B9A5"/>

                <path d="M171 180 H399 V192 H171Z"
                      fill="#087F68"/>

                <circle cx="215" cy="207" r="21"
                        fill="#142D28"
                        stroke="#B5D8CA"
                        stroke-width="4"/>

                <circle cx="356" cy="207" r="21"
                        fill="#142D28"
                        stroke="#B5D8CA"
                        stroke-width="4"/>

                <circle cx="215" cy="207" r="8"
                        fill="#80B9A5"/>

                <circle cx="356" cy="207" r="8"
                        fill="#80B9A5"/>

            </g>

        </svg>

    `;

    totalCard.append(heroArt);


    // ==========================================
    // FLEET COMPOSITION PANEL
    // ==========================================

    const composition = document.createElement('section');

    composition.className = 'vf-composition';

    composition.innerHTML = `

        <div class="vf-composition-header">

            <div>

                <h2>Fleet Composition</h2>

                <p>Distribution of registered vehicle types.</p>

            </div>

            <div class="vf-composition-icon">

                <i class="bi bi-pie-chart"></i>

            </div>

        </div>

        <div class="vf-composition-track"
             aria-hidden="true">

            <div id="vfBusSegment"
                 class="vf-composition-segment
                        vf-bus-segment"></div>

            <div id="vfVanSegment"
                 class="vf-composition-segment
                        vf-van-segment"></div>

            <div id="vfOtherSegment"
                 class="vf-composition-segment
                        vf-other-segment"></div>

        </div>

        <div class="vf-composition-legend">

            <div class="vf-legend-item">

                <div class="vf-legend-dot"
                     style="background:#087F68"></div>

                <strong id="vfBusCount">—</strong>

                <span>Buses</span>

            </div>

            <div class="vf-legend-item">

                <div class="vf-legend-dot"
                     style="background:#80B9A5"></div>

                <strong id="vfVanCount">—</strong>

                <span>Vans</span>

            </div>

            <div class="vf-legend-item"
                 id="vfOtherLegend"
                 hidden>

                <div class="vf-legend-dot"
                     style="background:#94A3B8"></div>

                <strong id="vfOtherCount">—</strong>

                <span>Other vehicles</span>

            </div>

        </div>

    `;

    stats.insertAdjacentElement(
        'afterend',
        composition
    );


    // ==========================================
    // RECEIVE ACTUAL FLEET DATA
    // ==========================================

    document.addEventListener(
        'sakayta:fleet-updated',
        function (event) {

            const vehicles = event.detail;

            if (!Array.isArray(vehicles)) {
                return;
            }

            const total = vehicles.length;

            const buses = vehicles.filter(
                vehicle =>
                    String(vehicle.type_name)
                        .trim()
                        .toLowerCase() === 'bus'
            ).length;

            const vans = vehicles.filter(
                vehicle =>
                    String(vehicle.type_name)
                        .trim()
                        .toLowerCase() === 'van'
            ).length;

            const other = total - buses - vans;

            $('vfBusCount').textContent = buses;

            $('vfVanCount').textContent = vans;

            $('vfOtherCount').textContent = other;

            $('vfOtherLegend').hidden = other === 0;

            requestAnimationFrame(function () {

                $('vfBusSegment').style.width =
                    total ? buses / total * 100 + '%' : '0%';

                $('vfVanSegment').style.width =
                    total ? vans / total * 100 + '%' : '0%';

                $('vfOtherSegment').style.width =
                    total ? other / total * 100 + '%' : '0%';

            });

        }
    );


    // ==========================================
    // DIRECTORY HEADER
    // ==========================================

    const directoryHeader = page.querySelector(
        '.admin-card-header'
    );

    const directoryTitle = directoryHeader.querySelector('h2');

    const titleWrapper = document.createElement('div');

    directoryTitle.textContent = 'Vehicle Directory';

    const description = document.createElement('p');

    description.className = 'vf-directory-description';

    description.textContent =
        'Manage registered buses and vans.';

    titleWrapper.append(
        directoryTitle,
        description
    );

    directoryHeader.prepend(titleWrapper);


    // ==========================================
    // GRID AND LIST VIEW
    // ==========================================

    const viewToggle = document.createElement('div');

    viewToggle.className = 'vf-view-toggle';

    viewToggle.setAttribute('role', 'group');

    viewToggle.setAttribute(
        'aria-label',
        'Vehicle directory view'
    );

    function createViewButton(icon, label) {

        const button = document.createElement('button');

        button.type = 'button';

        button.className = 'vf-view-button';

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

    viewToggle.append(
        gridButton,
        listButton
    );

    directoryHeader.append(viewToggle);

    function setView(view) {

        const grid = view === 'grid';

        page.classList.toggle('vf-grid-view', grid);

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
                'sakayta-fleet-view',
                view
            );

        } catch (error) {
            // Storage is optional.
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
            'sakayta-fleet-view'
        ) || 'grid';

    } catch (error) {
        // Default to grid.
    }

    setView(
        savedView === 'list' ? 'list' : 'grid'
    );


    // ==========================================
    // VEHICLE TYPE TABS
    // ==========================================

    const tabs = document.createElement('div');

    tabs.className = 'vf-type-tabs';

    tabs.setAttribute('role', 'group');

    tabs.setAttribute('aria-label', 'Vehicle types');

    const tabButtons = [];

    function updateTabs() {

        tabButtons.forEach(function (button) {

            const selected =
                button.dataset.type === typeFilter.value;

            button.classList.toggle(
                'active',
                selected
            );

            button.setAttribute(
                'aria-pressed',
                String(selected)
            );

        });

    }

    Array.from(typeFilter.options).forEach(
        function (option) {

            const button = document.createElement('button');

            button.type = 'button';

            button.className = 'vf-type-tab';

            button.dataset.type = option.value;

            const typeName = option.textContent.trim();

            const icon = document.createElement('i');

            icon.className = !option.value
                ? 'bi bi-grid'
                : 'bi bi-bus-front';

            let label = typeName;

            if (!option.value) {
                label = 'All Vehicles';
            } else if (typeName.toLowerCase() === 'bus') {
                label = 'Buses';
            } else if (typeName.toLowerCase() === 'van') {
                label = 'Vans';
            }

            button.append(
                icon,
                document.createTextNode(label)
            );

            button.addEventListener('click', function () {

                typeFilter.value = option.value;

                typeFilter.dispatchEvent(
                    new Event('change', {
                        bubbles: true
                    })
                );

                updateTabs();

            });

            tabButtons.push(button);

            tabs.append(button);

        }
    );

    const filters = page.querySelector('.v-filters');

    filters.parentNode.insertBefore(
        tabs,
        filters
    );

    typeFilter.classList.add('vf-hidden-filter');

    typeFilter.addEventListener(
        'change',
        updateTabs
    );

    updateTabs();


    // ==========================================
    // DIRECTORY FOOTER
    // ==========================================

    const footer = document.createElement('div');

    footer.className = 'vf-directory-footer';

    footer.textContent = 'Loading fleet records...';

    $('vehicleEmpty').insertAdjacentElement(
        'afterend',
        footer
    );


    // ==========================================
    // ENHANCE VEHICLE CARDS
    // ==========================================

    
function enhanceRows() {

    Array.from(rows.children).forEach(function (row, index) {

        if (row.dataset.fleetReady === 'true') {
            return;
        }

        const firstCell = row.cells[0];

        if (!firstCell) {
            return;
        }

        const originalText = firstCell.textContent.trim();

        // AUTOMATIC VEHICLE TYPE DETECTION

        const match = originalText.match(/\(([^)]+)\)\s*$/);

        const typeName =
            row.dataset.vehicleType ||
            (match ? match[1] : '');

        const name =
            row.dataset.vehicleName ||
            originalText.replace(/\s*\([^)]+\)\s*$/, '');

        const type = typeName.trim().toLowerCase();

        // VEHICLE IMAGE CONTAINER

        const artwork = document.createElement('div');

        artwork.className = 'vf-card-art';

        artwork.setAttribute('aria-hidden', 'true');

        // REALISTIC VEHICLE IMAGE

        if (type === 'bus' || type === 'van') {

            const image = document.createElement('img');

            image.className = 'vf-real-vehicle';

            image.src =
                '/sakayta/assets/images/vehicles/' +
                type + '.png';

            image.alt =
                type === 'bus'
                    ? 'Passenger Bus'
                    : 'Passenger Van';

            image.addEventListener('error', function () {

                console.error(
                    'Vehicle image failed to load:',
                    image.src
                );

            });

            artwork.append(image);

        } else {

            const icon = document.createElement('i');

            icon.className = 'bi bi-truck';

            icon.style.cssText =
                'display:block;' +
                'text-align:center;' +
                'font-size:70px;' +
                'color:#087F68;' +
                'padding:30px;';

            artwork.append(icon);

        }

        // VEHICLE TYPE LABEL

        const typeLabel = document.createElement('span');

        typeLabel.className = 'vf-card-type';

        typeLabel.textContent = typeName || 'Vehicle';

        artwork.prepend(typeLabel);

        // VEHICLE NAME

        const vehicleName = document.createElement('strong');

        vehicleName.className = 'vf-vehicle-name';

        vehicleName.textContent = typeName
            ? name + ' (' + typeName + ')'
            : name;

        firstCell.replaceChildren(
            artwork,
            vehicleName
        );

        // CARD ANIMATION

        row.style.setProperty(
            '--vf-delay',
            Math.min(index, 8) * 130 + 'ms'
        );

        row.dataset.fleetReady = 'true';

    });

    const totalText = $('count-total').textContent;

    footer.textContent =
        'Showing ' + rows.children.length +
        ' of ' + totalText + ' vehicles';

}


    // ==========================================
    // ANIMATED STATISTICS
    // ==========================================

    const animated = new WeakSet();

    function animateCounter(element) {

        if (animated.has(element)) {
            return;
        }

        const target = Number(element.textContent);

        if (
            !Number.isSafeInteger(target) ||
            target < 0
        ) {
            return;
        }

        animated.add(element);

        if (target === 0 || reducedMotion) {
            return;
        }

        const duration = 1600;

        const start = performance.now();

        let lastValue = element.textContent;

        function frame(timestamp) {

            if (element.textContent !== lastValue) {
                return;
            }

            const progress = Math.min(
                (timestamp - start) / duration,
                1
            );

            const eased =
                1 - Math.pow(1 - progress, 3);

            lastValue = String(
                Math.floor(target * eased)
            );

            element.textContent = lastValue;

            if (progress < 1) {

                requestAnimationFrame(frame);

            } else {

                element.textContent = String(target);

                enhanceRows();

            }

        }

        requestAnimationFrame(frame);

    }

    [
        'count-total',
        'count-available',
        'count-unavailable',
        'count-maintenance'

    ].forEach(function (id) {

        const counter = $(id);

        const observer = new MutationObserver(
            function () {
                animateCounter(counter);
            }
        );

        observer.observe(counter, {
            childList: true,
            characterData: true,
            subtree: true
        });

        animateCounter(counter);

    });


    // ==========================================
    // MODAL DECORATION
    // ==========================================

    [
        ['vehicleModal', 'bus-front'],
        ['detailModal', 'card-checklist']

    ].forEach(function (item) {

        const dialog = $(item[0]);

        if (!dialog) {
            return;
        }

        const title = dialog.querySelector('h2');

        if (!title) {
            return;
        }

        const iconBox = document.createElement('div');

        iconBox.className = 'vf-modal-icon';

        const icon = document.createElement('i');

        icon.className = 'bi bi-' + item[1];

        iconBox.append(icon);

        title.before(iconBox);

    });


    // ==========================================
    // CUSTOM DELETE CONFIRMATION
    // ==========================================

    const deleteDialog = document.createElement('dialog');

    deleteDialog.className = 'v-modal vf-delete-modal';

    deleteDialog.setAttribute(
        'aria-labelledby',
        'vfDeleteTitle'
    );

    deleteDialog.innerHTML = `

        <div class="vf-delete-icon">

            <i class="bi bi-trash3"></i>

        </div>

        <h2 id="vfDeleteTitle">Delete Vehicle?</h2>

        <p class="vf-delete-description"
           id="vfDeleteText"></p>

        <div class="v-actions">

            <button type="button"
                    class="v-secondary"
                    id="vfCancelDelete">

                Cancel

            </button>

            <button type="button"
                    class="v-primary vf-delete-confirm"
                    id="vfConfirmDelete">

                Delete Vehicle

            </button>

        </div>

    `;

    document.body.append(deleteDialog);

    window.confirmFleetDeletion = function (vehicle) {

        if (deleteDialog.open) {
            return Promise.resolve(false);
        }

        $('vfDeleteText').textContent =
            'Are you sure you want to delete ' +
            vehicle.vehicle_name +
            ' (' + vehicle.plate_number + ')? ' +
            'This action cannot be undone.';

        return new Promise(function (resolve) {

            deleteDialog.returnValue = 'cancel';

            $('vfCancelDelete').onclick = function () {

                deleteDialog.close('cancel');

            };

            $('vfConfirmDelete').onclick = function () {

                deleteDialog.close('confirm');

            };

            deleteDialog.addEventListener(
                'close',
                function () {

                    resolve(
                        deleteDialog.returnValue === 'confirm'
                    );

                },
                { once: true }
            );

            deleteDialog.showModal();

            $('vfCancelDelete').focus();

        });

    };

});
