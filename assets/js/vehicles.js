
document.addEventListener('DOMContentLoaded', function () {

    // ==========================================
    // ELEMENTS
    // ==========================================

    const $ = id => document.getElementById(id);

    const form = $('vehicleForm');
    const modal = $('vehicleModal');
    const detail = $('detailModal');

    const csrf = document.querySelector(
        'meta[name="csrf-token"]'
    )?.content || '';

    if (!form || !modal || !detail) {
        return;
    }

    let vehicles = [];
    let busy = false;


    // ==========================================
    // REST API REQUEST
    // ==========================================

    async function api(
        method = 'GET',
        data = null,
        query = ''
    ) {

        const controller = new AbortController();

        const timeout = setTimeout(function () {
            controller.abort();
        }, 15000);

        try {

            const response = await fetch(
                '../api/vehicles.php' + query,
                {
                    method: method,

                    credentials: 'same-origin',

                    headers: {
                        Accept: 'application/json',

                        ...(data
                            ? {
                                'Content-Type':
                                    'application/json'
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

            const result = await response.json();

            if (!response.ok || !result.success) {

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

    function message(text, type = 'error') {

        const element = $('vehicleMessage');

        element.textContent = text;
        element.className = type;
        element.hidden = false;

    }


    // ==========================================
    // UPDATE STATISTICS
    // ==========================================

    function updateStatistics() {

        const keys = [
            'total',
            'available',
            'unavailable',
            'maintenance'
        ];

        for (const key of keys) {

            const count = key === 'total'

                ? vehicles.length

                : vehicles.filter(function (vehicle) {

                    return vehicle.vehicle_status === key;

                }).length;

            const counter = $('count-' + key);

            if (counter) {

                counter.textContent = count;

            }

        }

        updateFleetComposition();

    }


    // ==========================================
    // FLEET COMPOSITION
    // ==========================================

    function updateFleetComposition() {

        const total = vehicles.length;

        const buses = vehicles.filter(function (vehicle) {

            return String(vehicle.type_name || '')
                .trim()
                .toLowerCase() === 'bus';

        }).length;

        const vans = vehicles.filter(function (vehicle) {

            return String(vehicle.type_name || '')
                .trim()
                .toLowerCase() === 'van';

        }).length;

        const other = total - buses - vans;


        // UPDATE COUNTS

        if ($('vfBusCount')) {
            $('vfBusCount').textContent = buses;
        }

        if ($('vfVanCount')) {
            $('vfVanCount').textContent = vans;
        }

        if ($('vfOtherCount')) {
            $('vfOtherCount').textContent = other;
        }

        if ($('vfOtherLegend')) {
            $('vfOtherLegend').hidden = other === 0;
        }


        // UPDATE COMPOSITION BAR

        requestAnimationFrame(function () {

            if ($('vfBusSegment')) {

                $('vfBusSegment').style.width =
                    total
                        ? (buses / total * 100) + '%'
                        : '0%';

            }

            if ($('vfVanSegment')) {

                $('vfVanSegment').style.width =
                    total
                        ? (vans / total * 100) + '%'
                        : '0%';

            }

            if ($('vfOtherSegment')) {

                $('vfOtherSegment').style.width =
                    total
                        ? (other / total * 100) + '%'
                        : '0%';

            }

        });

    }


    // ==========================================
    // DIRECTORY FOOTER
    // ==========================================

    function updateDirectoryFooter(visibleCount) {

        const footer = document.querySelector(
            '.vf-directory-footer'
        );

        if (footer) {

            footer.textContent =
                'Showing ' + visibleCount +
                ' of ' + vehicles.length +
                ' vehicles';

        }

    }


    // ==========================================
    // REALISTIC VEHICLE IMAGE
    // ==========================================

    function createVehicleArtwork(vehicle) {

        const typeName = String(
            vehicle.type_name || ''
        ).trim();

        const type = typeName.toLowerCase();

        const artwork = document.createElement('div');

        artwork.className = 'vf-card-art';


        // VEHICLE TYPE LABEL

        const typeLabel = document.createElement('span');

        typeLabel.className = 'vf-card-type';

        typeLabel.textContent =
            typeName || 'Vehicle';

        artwork.append(typeLabel);


        // REALISTIC BUS OR VAN IMAGE

        if (type === 'bus' || type === 'van') {

            const image = document.createElement('img');

            image.className = 'vf-real-vehicle';

            image.src =
                '/sakayta/assets/images/vehicles/' +
                type + '.png';

            image.alt =
                type === 'bus'
                    ? 'Passenger bus illustration'
                    : 'Passenger van illustration';

            image.loading = 'eager';

            image.decoding = 'async';


            // FALLBACK IF IMAGE CANNOT LOAD

            image.addEventListener('error', function () {

                console.error(
                    'Unable to load vehicle image:',
                    image.src
                );

                image.remove();

                const fallback =
                    document.createElement('div');

                fallback.style.cssText =
                    'display:flex;' +
                    'align-items:center;' +
                    'justify-content:center;' +
                    'height:100%;' +
                    'color:#087F68;' +
                    'font-size:65px;';

                const icon =
                    document.createElement('i');

                icon.className = 'bi bi-bus-front';

                fallback.append(icon);

                artwork.append(fallback);

            }, { once: true });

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

        return artwork;

    }


    // ==========================================
    // RENDER VEHICLE DIRECTORY
    // ==========================================

    function render() {

        updateStatistics();

        const search = $('searchVehicle')
            .value.trim().toLowerCase();

        const type = $('filterType').value;

        const status = $('filterStatus').value;


        // SEARCH AND FILTER

        const rows = vehicles.filter(function (vehicle) {

            const matchesType =
                !type ||
                String(vehicle.type_id) === type;

            const matchesStatus =
                !status ||
                vehicle.vehicle_status === status;

            const matchesSearch = [

                vehicle.vehicle_name,
                vehicle.plate_number,
                vehicle.unit_number,
                vehicle.operator_name

            ].some(function (value) {

                return String(value ?? '')
                    .toLowerCase()
                    .includes(search);

            });

            return matchesType &&
                matchesStatus &&
                matchesSearch;

        });


        // CLEAR TABLE

        const vehicleRows = $('vehicleRows');

        vehicleRows.replaceChildren();

        $('vehicleEmpty').hidden = rows.length > 0;

        $('vehicleEmpty').textContent =

            vehicles.length

                ? 'No matching vehicles.'

                : 'No registered vehicles yet.';


        // CREATE VEHICLE ROWS

        rows.forEach(function (vehicle, rowIndex) {

            const tr = document.createElement('tr');

            tr.dataset.vehicleType =
                vehicle.type_name || '';

            tr.dataset.vehicleName =
                vehicle.vehicle_name || '';

            tr.dataset.fleetReady = 'true';

            tr.style.setProperty(
                '--vf-delay',
                Math.min(rowIndex, 8) * 130 + 'ms'
            );

            const values = [

                vehicle.vehicle_name +
                    ' (' + vehicle.type_name + ')',

                vehicle.plate_number,

                vehicle.unit_number || 'N/A',

                vehicle.operator_name || 'N/A',

                vehicle.seating_capacity,

                vehicle.vehicle_status

            ];


            // CREATE TABLE CELLS

            values.forEach(function (value, index) {

                const td = document.createElement('td');


                // VEHICLE IMAGE AND NAME

                if (index === 0) {

                    const artwork =
                        createVehicleArtwork(vehicle);

                    const name =
                        document.createElement('strong');

                    name.className = 'vf-vehicle-name';

                    name.textContent = value;

                    td.append(artwork, name);

                }


                // VEHICLE STATUS

                else if (index === 5) {

                    const span =
                        document.createElement('span');

                    span.className =
                        'admin-status ' +
                        vehicle.vehicle_status;

                    span.textContent =
                        vehicle.vehicle_status;

                    td.append(span);

                }


                // OTHER VEHICLE INFORMATION

                else {

                    td.textContent = value;

                }

                tr.append(td);

            });


            // ==========================================
            // ACTION BUTTONS
            // ==========================================

            const actionCell =
                document.createElement('td');

            const actions = [

                [
                    'View',
                    'eye',
                    () => view(vehicle)
                ],

                [
                    'Edit',
                    'pencil-square',
                    () => edit(vehicle)
                ],

                [
                    'Delete',
                    'trash',
                    () => remove(vehicle)
                ]

            ];

            for (const [label, icon, action] of actions) {

                const button =
                    document.createElement('button');

                button.type = 'button';

                button.className =

                    'v-icon ' +

                    (label === 'Delete'
                        ? 'delete'
                        : '');

                button.title = label;

                button.setAttribute(
                    'aria-label',
                    label + ' ' + vehicle.vehicle_name
                );

                const i =
                    document.createElement('i');

                i.className = 'bi bi-' + icon;

                button.append(i);

                button.addEventListener(
                    'click',
                    action
                );

                actionCell.append(button);

            }

            tr.append(actionCell);

            vehicleRows.append(tr);

        });


        // UPDATE DIRECTORY COUNT

        updateDirectoryFooter(rows.length);

    }


    // ==========================================
    // LOAD VEHICLES
    // ==========================================

    async function load() {

        try {

            const result = await api();

            if (!Array.isArray(result.data?.vehicles)) {

                throw new Error(
                    'Invalid vehicle records received.'
                );

            }

            vehicles = result.data.vehicles;

            render();

        } catch (error) {

            message(error.message);

            $('vehicleEmpty').hidden = false;

            $('vehicleEmpty').textContent =
                'Unable to load vehicles.';

            const footer = document.querySelector(
                '.vf-directory-footer'
            );

            if (footer) {

                footer.textContent =
                    'Unable to refresh fleet records.';

            }

        }

    }


    // ==========================================
    // ADD OR EDIT VEHICLE
    // ==========================================

    function edit(vehicle = null) {

        if (busy) {
            return;
        }

        form.reset();

        $('formError').hidden = true;

        $('vehicleTitle').textContent =

            vehicle

                ? 'Edit Vehicle'

                : 'Add New Vehicle';

        form.elements.vehicle_id.value =

            vehicle?.vehicle_id ?? '';

        if (vehicle) {

            const fields = [

                'vehicle_name',

                'type_id',

                'plate_number',

                'unit_number',

                'operator_name',

                'seating_capacity',

                'vehicle_status'

            ];

            for (const key of fields) {

                form.elements[key].value =

                    vehicle[key] ?? '';

            }

        }

        modal.showModal();

    }


    // ==========================================
    // VIEW VEHICLE DETAILS
    // ==========================================

    async function view(vehicle) {

        if (busy) {
            return;
        }

        busy = true;

        try {

            const result = await api(

                'GET',

                null,

                '?id=' +
                    encodeURIComponent(
                        vehicle.vehicle_id
                    )

            );

            const data = result.data;

            $('vehicleDetails').replaceChildren();

            $('authorizedDrivers').replaceChildren();


            // VEHICLE INFORMATION

            const fields = [

                ['Vehicle', 'vehicle_name'],

                ['Type', 'type_name'],

                ['Plate Number', 'plate_number'],

                ['Unit Number', 'unit_number'],

                ['Operator', 'operator_name'],

                ['Seating Capacity', 'seating_capacity'],

                ['Status', 'vehicle_status']

            ];

            for (const [label, key] of fields) {

                const p =
                    document.createElement('p');

                const strong =
                    document.createElement('strong');

                strong.textContent = label + ': ';

                p.append(strong);

                p.append(
                    String(data.vehicle[key] ?? 'N/A')
                );

                $('vehicleDetails').append(p);

            }


            // AUTHORIZED DRIVERS

            const drivers = Array.isArray(data.drivers)

                ? data.drivers

                : [];

            for (const driver of drivers) {

                const p =
                    document.createElement('p');

                p.textContent =

                    driver.full_name +

                    ' — ' +

                    driver.account_status +

                    ' | License expiry: ' +

                    driver.license_expiry;

                $('authorizedDrivers').append(p);

            }

            if (!drivers.length) {

                $('authorizedDrivers').textContent =

                    'No approved driver authorizations.';

            }

            detail.showModal();

        } catch (error) {

            message(error.message);

        } finally {

            busy = false;

        }

    }


    // ==========================================
    // DELETE VEHICLE
    // ==========================================

    async function remove(vehicle) {

        if (busy) {
            return;
        }

        busy = true;

        try {

            const confirmed =

                typeof window.confirmFleetDeletion
                    === 'function'

                    ? await window.confirmFleetDeletion(
                        vehicle
                    )

                    : window.confirm(

                        'Delete ' +

                        vehicle.vehicle_name +

                        ' (' +

                        vehicle.plate_number +

                        ')? This cannot be undone.'

                    );

            if (!confirmed) {
                return;
            }

            const result = await api(

                'DELETE',

                {
                    vehicle_id: vehicle.vehicle_id
                }

            );

            message(result.message, 'success');

            await load();

        } catch (error) {

            message(error.message);

        } finally {

            busy = false;

        }

    }


    // ==========================================
    // SAVE VEHICLE
    // ==========================================

    form.addEventListener(
        'submit',
        async function (event) {

            event.preventDefault();

            if (busy) {
                return;
            }

            busy = true;

            $('saveVehicle').disabled = true;

            $('closeVehicle').disabled = true;

            $('saveVehicle').textContent =
                'Saving...';

            $('formError').hidden = true;

            try {

                const data = Object.fromEntries(
                    new FormData(form)
                );

                const method = data.vehicle_id

                    ? 'PATCH'

                    : 'POST';

                const result = await api(
                    method,
                    data
                );

                modal.close();

                message(result.message, 'success');

                await load();

            } catch (error) {

                $('formError').textContent =
                    error.message;

                $('formError').hidden = false;

            } finally {

                busy = false;

                $('saveVehicle').disabled = false;

                $('closeVehicle').disabled = false;

                $('saveVehicle').textContent =
                    'Save Vehicle';

            }

        }
    );


    // ==========================================
    // MODAL EVENTS
    // ==========================================

    modal.addEventListener(
        'cancel',
        function (event) {

            if (busy) {

                event.preventDefault();

            }

        }
    );

    $('addVehicle').addEventListener(
        'click',
        function () {

            edit();

        }
    );

    $('closeVehicle').addEventListener(
        'click',
        function () {

            if (!busy) {

                modal.close();

            }

        }
    );

    $('closeDetails').addEventListener(
        'click',
        function () {

            detail.close();

        }
    );


    // ==========================================
    // FILTER EVENTS
    // ==========================================

    $('searchVehicle').addEventListener(
        'input',
        render
    );

    $('filterType').addEventListener(
        'change',
        render
    );

    $('filterStatus').addEventListener(
        'change',
        render
    );


    // ==========================================
    // INITIAL LOAD
    // ==========================================

    load();

});
