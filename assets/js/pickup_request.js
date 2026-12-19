document.addEventListener('DOMContentLoaded', function () {

    const search = document.getElementById('pickupSearch');

    const statusFilter = document.getElementById(
        'pickupStatusFilter'
    );

    const dateFilter = document.getElementById(
        'pickupDateFilter'
    );

    const clearFilters = document.getElementById(
        'clearPickupFilters'
    );

    const rows = Array.from(
        document.querySelectorAll('.pickup-row')
    );

    const emptyState = document.getElementById('pickupEmpty');

    const count = document.getElementById('pickupCount');

    const modal = document.getElementById('pickupDetailModal');

    const modalContent = document.getElementById(
        'pickupModalContent'
    );

    const dataElement = document.getElementById(
        'pickupRequestData'
    );

    if (
        !search ||
        !statusFilter ||
        !dateFilter ||
        !modal ||
        !dataElement
    ) {
        return;
    }

    let requests = [];

    try {

        requests = JSON.parse(
            dataElement.textContent || '[]'
        );

    } catch (error) {

        console.error('Unable to read pickup requests.', error);

    }


    // ==========================================
    // STATUS LABELS
    // ==========================================

    const statusLabels = {

        pending: 'Pending',

        confirmed: 'Confirmed',

        picked_up: 'Picked Up',

        completed: 'Completed',

        cancelled: 'Cancelled',

        rejected: 'Rejected'

    };


    // ==========================================
    // FILTER REQUESTS
    // ==========================================

    function filterRequests() {

        const keyword = search.value.trim().toLowerCase();

        const status = statusFilter.value;

        const date = dateFilter.value;

        let visibleCount = 0;

        rows.forEach(function (row) {

            const matchesSearch = row.textContent
                .toLowerCase()
                .includes(keyword);

            const matchesStatus =

                !status ||

                row.dataset.status === status;

            const matchesDate =

                !date ||

                row.dataset.date === date;

            const visible =

                matchesSearch &&

                matchesStatus &&

                matchesDate;

            row.hidden = !visible;

            if (visible) {

                visibleCount++;

            }

        });

        emptyState.hidden = visibleCount !== 0;

        count.textContent =

            'Showing ' +

            visibleCount +

            ' of ' +

            rows.length +

            ' requests';

    }

    search.addEventListener('input', filterRequests);

    statusFilter.addEventListener('change', filterRequests);

    dateFilter.addEventListener('change', filterRequests);


    // ==========================================
    // CLEAR FILTERS
    // ==========================================

    clearFilters.addEventListener('click', function () {

        search.value = '';

        statusFilter.value = '';

        dateFilter.value = '';

        filterRequests();

    });


    // ==========================================
    // FORMAT CURRENCY
    // ==========================================

    function formatMoney(value) {

        return new Intl.NumberFormat('en-PH', {

            style: 'currency',

            currency: 'PHP'

        }).format(Number(value));

    }


    // ==========================================
    // FORMAT DATE AND TIME
    // ==========================================

    function formatDateTime(value) {

        if (!value) {

            return 'Not yet recorded';

        }

        const raw = String(value).replace(' ', 'T');

        const date = new Date(raw + '+08:00');

        if (Number.isNaN(date.getTime())) {

            return value;

        }

        return new Intl.DateTimeFormat('en-PH', {

            timeZone: 'Asia/Manila',

            month: 'short',

            day: 'numeric',

            year: 'numeric',

            hour: 'numeric',

            minute: '2-digit',

            hour12: true

        }).format(date);

    }


    // ==========================================
    // CREATE DETAILS SECTION
    // ==========================================

    function createSection(title, iconName, fields) {

        const section = document.createElement('section');

        section.className = 'pickup-detail-section';

        const heading = document.createElement('h3');

        const icon = document.createElement('i');

        icon.className = 'bi bi-' + iconName;

        heading.append(

            icon,

            document.createTextNode(title)

        );

        const grid = document.createElement('div');

        grid.className = 'pickup-detail-grid';

        fields.forEach(function (field) {

            const item = document.createElement('div');

            item.className = 'pickup-detail-item';

            if (field.fullWidth) {

                item.classList.add('full-width');

            }

            const label = document.createElement('span');

            label.textContent = field.label;

            const value = document.createElement('strong');

            value.textContent =

                field.value === null ||

                field.value === undefined ||

                field.value === ''

                    ? 'N/A'

                    : String(field.value);

            item.append(label, value);

            grid.append(item);

        });

        section.append(heading, grid);

        return section;

    }


    // ==========================================
    // VIEW PICKUP REQUEST
    // ==========================================

    function viewRequest(requestId) {

        const request = requests.find(function (item) {

            return String(item.request_id) === String(requestId);

        });

        if (!request) {

            return;

        }

        document.getElementById('modalRequestId').textContent =

            '#PR-' +

            String(request.request_id).padStart(5, '0');

        modalContent.replaceChildren();


        // PASSENGER INFORMATION

        modalContent.append(

            createSection(

                'Passenger Information',

                'person-circle',

                [

                    {
                        label: 'Passenger Name',
                        value: request.passenger_name
                    },

                    {
                        label: 'Phone Number',
                        value: request.passenger_phone
                    },

                    {
                        label: 'Requested Seats',
                        value: request.number_of_seats
                    },

                    {
                        label: 'Request Status',
                        value: statusLabels[
                            request.request_status
                        ] || request.request_status
                    }

                ]

            )

        );


        // TRIP INFORMATION

        modalContent.append(

            createSection(

                'Trip Information',

                'bus-front',

                [

                    {
                        label: 'Route',
                        value: request.route_name
                    },

                    {
                        label: 'Vehicle',
                        value: request.vehicle_name
                    },

                    {
                        label: 'Vehicle Type',
                        value: request.type_name
                    },

                    {
                        label: 'Plate Number',
                        value: request.plate_number
                    },

                    {
                        label: 'Assigned Driver',
                        value: request.driver_name
                    },

                    {
                        label: 'Driver Contact',
                        value: request.driver_phone
                    },

                    {
                        label: 'Departure Schedule',
                        value: formatDateTime(
                            request.departure_date +
                            ' ' +
                            request.departure_time
                        )
                    },

                    {
                        label: 'Trip Status',
                        value: request.trip_status
                    },

                    {
                        label: 'Fare per Passenger',
                        value: formatMoney(request.fare)
                    },

                    {
                        label: 'Estimated Total Fare',
                        value: formatMoney(request.total_fare)
                    }

                ]

            )

        );


        // PICKUP LOCATION

        const locationSection = createSection(

            'Pickup Location',

            'geo-alt-fill',

            [

                {
                    label: 'Pickup Address',
                    value: request.pickup_address,
                    fullWidth: true
                },

                {
                    label: 'Latitude',
                    value: request.pickup_latitude
                },

                {
                    label: 'Longitude',
                    value: request.pickup_longitude
                }

            ]

        );

        const latitude = Number(request.pickup_latitude);

        const longitude = Number(request.pickup_longitude);

        if (

            request.pickup_latitude !== null &&

            request.pickup_longitude !== null &&

            request.pickup_latitude !== '' &&

            request.pickup_longitude !== '' &&

            Number.isFinite(latitude) &&

            Number.isFinite(longitude) &&

            latitude >= -90 &&

            latitude <= 90 &&

            longitude >= -180 &&

            longitude <= 180

        ) {

            const mapLink = document.createElement('a');

            mapLink.className = 'pickup-map-link';

            mapLink.href =

                'https://www.openstreetmap.org/?mlat=' +

                encodeURIComponent(latitude) +

                '&mlon=' +

                encodeURIComponent(longitude) +

                '#map=17/' +

                latitude +

                '/' +

                longitude;

            mapLink.target = '_blank';

            mapLink.rel = 'noopener noreferrer';

            const icon = document.createElement('i');

            icon.className = 'bi bi-map';

            mapLink.append(

                icon,

                document.createTextNode(
                    'View Pickup Location on Map'
                )

            );

            locationSection.append(mapLink);

        }

        modalContent.append(locationSection);


        // REQUEST NOTES

        modalContent.append(

            createSection(

                'Request Notes',

                'chat-left-text',

                [

                    {
                        label: 'Passenger Notes',
                        value: request.passenger_notes ||
                            'No passenger notes.',
                        fullWidth: true
                    },

                    {
                        label: 'Driver Notes',
                        value: request.driver_notes ||
                            'No driver notes.',
                        fullWidth: true
                    }

                ]

            )

        );


        // REQUEST TIMELINE

        modalContent.append(

            createSection(

                'Request Timeline',

                'clock-history',

                [

                    {
                        label: 'Requested At',
                        value: formatDateTime(
                            request.requested_at
                        )
                    },

                    {
                        label: 'Confirmed At',
                        value: formatDateTime(
                            request.confirmed_at
                        )
                    },

                    {
                        label: 'Picked Up At',
                        value: formatDateTime(
                            request.picked_up_at
                        )
                    },

                    {
                        label: 'Last Updated',
                        value: formatDateTime(
                            request.updated_at
                        )
                    }

                ]

            )

        );

        modal.showModal();

    }


    // ==========================================
    // VIEW BUTTONS
    // ==========================================

    document.querySelectorAll('.pickup-view-btn')
        .forEach(function (button) {

            button.addEventListener('click', function () {

                viewRequest(button.dataset.requestId);

            });

        });


    // ==========================================
    // CLOSE MODAL
    // ==========================================

    document.getElementById('closePickupModal')
        .addEventListener('click', function () {

            modal.close();

        });

    document.getElementById('closePickupDetails')
        .addEventListener('click', function () {

            modal.close();

        });

    modal.addEventListener('click', function (event) {

        if (event.target === modal) {

            modal.close();

        }

    });


    // INITIAL FILTER

    filterRequests();

});
