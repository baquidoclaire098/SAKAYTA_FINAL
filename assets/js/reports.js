document.addEventListener('DOMContentLoaded', function () {

    const $ = id => document.getElementById(id);

    const form = $('reportFilterForm');

    if (!form) {
        return;
    }

    let currentReport = null;

    let loading = false;


    // ==========================================
    // FORMAT NUMBERS
    // ==========================================

    function number(value) {

        return new Intl.NumberFormat('en-PH')
            .format(Number(value || 0));

    }

    function money(value) {

        return new Intl.NumberFormat('en-PH', {

            style: 'currency',

            currency: 'PHP'

        }).format(Number(value || 0));

    }


    // ==========================================
    // FORMAT DATE AND TIME
    // ==========================================

    function formatDateTime(value) {

        if (!value) {
            return 'N/A';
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
    // RESPONSE MESSAGE
    // ==========================================

    function showMessage(message, type = 'error') {

        const element = $('reportMessage');

        element.textContent = message;

        element.className = type;

        element.hidden = false;

    }


    // ==========================================
    // TABLE HELPERS
    // ==========================================

    function cell(value) {

        const td = document.createElement('td');

        td.textContent = value ?? 'N/A';

        return td;

    }

    function stackedCell(main, sub) {

        const td = document.createElement('td');

        const title = document.createElement('span');

        title.className = 'report-cell-main';

        title.textContent = main;

        const subtitle = document.createElement('span');

        subtitle.className = 'report-cell-sub';

        subtitle.textContent = sub;

        td.append(title, subtitle);

        return td;

    }


    // ==========================================
    // UPDATE REPORT STATISTICS
    // ==========================================

    function updateSummary(summary) {

        $('totalTrips').textContent =
            number(summary.total_trips);

        $('completedTrips').textContent =
            number(summary.completed_trips);

        $('cancelledTrips').textContent =
            number(summary.cancelled_trips);

        $('totalRequests').textContent =
            number(summary.total_requests);

        $('completedSeats').textContent =
            number(summary.completed_seats);

        $('estimatedFare').textContent =
            money(summary.estimated_fare);

    }


    // ==========================================
    // TRIP STATUS CHART
    // ==========================================

    function renderStatusChart(statuses, total) {

        const chart = $('tripStatusChart');

        chart.replaceChildren();

        const labels = {

            scheduled: 'Scheduled',

            boarding: 'Boarding',

            departed: 'Departed',

            completed: 'Completed',

            cancelled: 'Cancelled'

        };

        Object.entries(labels).forEach(
            function ([status, label]) {

                const count = Number(
                    statuses[status] || 0
                );

                const percentage = total > 0

                    ? Math.min(
                        100,
                        (count / total) * 100
                    )

                    : 0;

                const item = document.createElement('div');

                const heading = document.createElement('div');

                heading.className = 'report-bar-heading';

                const title = document.createElement('span');

                title.textContent = label;

                const value = document.createElement('strong');

                value.textContent =

                    number(count) +

                    ' (' +

                    percentage.toFixed(1) +

                    '%)';

                heading.append(title, value);

                const track = document.createElement('div');

                track.className = 'report-bar-track';

                const fill = document.createElement('div');

                fill.className =
                    'report-bar-fill ' + status;

                fill.style.width = percentage + '%';

                track.append(fill);

                item.append(heading, track);

                chart.append(item);

            }
        );

    }


    // ==========================================
    // VEHICLE PERFORMANCE
    // ==========================================

    function renderVehicles(vehicles) {

        const container = $('vehiclePerformance');

        container.replaceChildren();

        if (!vehicles.length) {

            const empty = document.createElement('p');

            empty.className = 'report-empty';

            empty.textContent =
                'No vehicle records available.';

            container.append(empty);

            return;

        }

        vehicles.forEach(function (vehicle) {

            const item = document.createElement('div');

            item.className = 'vehicle-report-item';

            const heading = document.createElement('div');

            heading.className = 'vehicle-report-heading';

            const icon = document.createElement('i');

            icon.className = 'bi bi-bus-front-fill';

            const title = document.createElement('strong');

            title.textContent = vehicle.type_name;

            heading.append(icon, title);

            const grid = document.createElement('div');

            grid.className = 'vehicle-report-grid';

            const metrics = [

                [
                    'Total Trips',
                    number(vehicle.total_trips)
                ],

                [
                    'Completed Trips',
                    number(vehicle.completed_trips)
                ],

                [
                    'Completed Passenger Seats',
                    number(vehicle.completed_seats)
                ],

                [
                    'Estimated Fare',
                    money(vehicle.estimated_fare)
                ]

            ];

            metrics.forEach(function ([label, value]) {

                const metric = document.createElement('div');

                metric.className =
                    'vehicle-report-metric';

                const name = document.createElement('span');

                name.textContent = label;

                const amount = document.createElement('strong');

                amount.textContent = value;

                metric.append(name, amount);

                grid.append(metric);

            });

            item.append(heading, grid);

            container.append(item);

        });

    }


    // ==========================================
    // DESTINATION REPORT
    // ==========================================

    function renderDestinations(destinations) {

        const rows = $('destinationRows');

        rows.replaceChildren();

        $('destinationEmpty').hidden =
            destinations.length > 0;

        destinations.forEach(function (destination) {

            const tr = document.createElement('tr');

            tr.append(

                cell(destination.destination_name),

                cell(number(destination.total_trips)),

                cell(number(destination.completed_trips)),

                cell(number(destination.completed_seats))

            );

            rows.append(tr);

        });

    }


    // ==========================================
    // TRIP REPORT TABLE
    // ==========================================

    function renderTrips(trips) {

        const rows = $('reportRows');

        rows.replaceChildren();

        $('reportEmpty').hidden = trips.length > 0;

        $('reportCount').textContent =

            'Showing ' +

            number(trips.length) +

            ' records';

        trips.forEach(function (trip) {

            const tr = document.createElement('tr');

            tr.append(

                cell(

                    '#TRP-' +

                    String(trip.trip_id).padStart(5, '0')

                ),

                cell(trip.route_name),

                stackedCell(

                    trip.vehicle_name,

                    trip.type_name +

                    ' | ' +

                    trip.plate_number

                ),

                cell(trip.driver_name),

                cell(

                    formatDateTime(

                        trip.departure_date +

                        ' ' +

                        trip.departure_time

                    )

                ),

                cell(number(trip.total_requests)),

                cell(number(trip.completed_seats)),

                cell(money(trip.estimated_fare))

            );

            const statusCell = document.createElement('td');

            const status = document.createElement('span');

            status.className =
                'report-status ' + trip.trip_status;

            status.textContent = trip.trip_status;

            statusCell.append(status);

            tr.append(statusCell);

            rows.append(tr);

        });

    }


    // ==========================================
    // RENDER REPORT
    // ==========================================

    function renderReport(report) {

        updateSummary(report.summary);

        renderStatusChart(

            report.trip_statuses,

            Number(report.summary.total_trips)

        );

        renderVehicles(
            report.vehicle_performance
        );

        renderDestinations(
            report.destination_performance
        );

        renderTrips(report.trips);

        const filters = report.filters;

        let period = 'All travel dates';

        if (filters.start_date || filters.end_date) {

            period =

                (filters.start_date || 'Beginning') +

                ' to ' +

                (filters.end_date || 'All future dates');

        }

        $('reportPeriod').textContent =

            'Travel Period: ' +

            period +

            ' | Vehicle Type: ' +

            filters.type_name;

        $('generatedAt').textContent =

            'Generated: ' +

            formatDateTime(report.generated_at);

    }


    // ==========================================
    // LOAD REPORT FROM REST API
    // ==========================================

    async function loadReport(showSuccess = false) {

        if (loading) {
            return;
        }

        const start = $('startDate').value;

        const end = $('endDate').value;

        if (start && end && start > end) {

            showMessage(
                'Start date must not be after end date.'
            );

            return;

        }

        loading = true;

        currentReport = null;

        $('reportContent').hidden = true;

        $('generateReport').disabled = true;

        $('resetReport').disabled = true;

        $('exportReport').disabled = true;

        $('printReport').disabled = true;

        $('generateReport').textContent =
            'Generating...';

        $('reportMessage').hidden = true;

        const params = new URLSearchParams();

        if (start) {

            params.set('start_date', start);

        }

        if (end) {

            params.set('end_date', end);

        }

        if ($('vehicleType').value) {

            params.set(
                'type_id',
                $('vehicleType').value
            );

        }

        const controller = new AbortController();

        const timeout = setTimeout(

            () => controller.abort(),

            15000

        );

        try {

            const response = await fetch(

                '../api/reports.php?' +

                params.toString(),

                {

                    method: 'GET',

                    credentials: 'same-origin',

                    headers: {

                        Accept: 'application/json'

                    },

                    signal: controller.signal

                }

            );

            let result;

            try {

                result = await response.json();

            } catch {

                throw new Error(
                    'Invalid server response.'
                );

            }

            if (
                !response.ok ||
                result.success !== true
            ) {

                throw new Error(

                    result.message ||

                    'Unable to generate report.'

                );

            }

            renderReport(result.data);

            currentReport = result.data;

            $('reportContent').hidden = false;

            $('exportReport').disabled = false;

            $('printReport').disabled = false;

            if (showSuccess) {

                showMessage(

                    result.message,

                    'success'

                );

            }

        } catch (error) {

            currentReport = null;

            showMessage(

                error.name === 'AbortError'

                    ? 'Report request timed out. Try again.'

                    : error.message

            );

        } finally {

            clearTimeout(timeout);

            loading = false;

            $('generateReport').disabled = false;

            $('resetReport').disabled = false;

            $('generateReport').textContent =
                'Generate Report';

        }

    }


    // ==========================================
    // CSV CELL PROTECTION
    // ==========================================

    function csvCell(value) {

        let text = String(value ?? '');

        // Prevent spreadsheet formula injection.

        if (/^\s*[=+\-@]/.test(text) ||
            /^[\t\r\n]/.test(text)) {

            text = "'" + text;

        }

        return '"' +

            text.replace(/"/g, '""') +

            '"';

    }


    // ==========================================
    // EXPORT CSV
    // ==========================================

    function exportCSV() {

        if (!currentReport || loading) {
            return;
        }

        const report = currentReport;

        const summary = report.summary;

        const rows = [

            ['SAKAYTA - Transportation Performance Report'],

            ['Generated At', report.generated_at],

            ['Start Date', report.filters.start_date || 'All'],

            ['End Date', report.filters.end_date || 'All'],

            ['Vehicle Type', report.filters.type_name],

            [],

            ['REPORT SUMMARY'],

            ['Total Trips', summary.total_trips],

            ['Completed Trips', summary.completed_trips],

            ['Cancelled Trips', summary.cancelled_trips],

            ['Total Pickup Requests', summary.total_requests],

            ['Completed Requests', summary.completed_requests],

            ['Completed Passenger Seats', summary.completed_seats],

            [
                'Estimated Fare (PHP)',
                Number(summary.estimated_fare).toFixed(2)
            ],

            [],

            ['TRIP STATUS SUMMARY'],

            ['Status', 'Count']

        ];

        Object.entries(report.trip_statuses)
            .forEach(function ([status, count]) {

                rows.push([status, count]);

            });

        rows.push(

            [],

            ['VEHICLE PERFORMANCE'],

            [

                'Vehicle Type',

                'Total Trips',

                'Completed Trips',

                'Completed Passenger Seats',

                'Estimated Fare (PHP)'

            ]

        );

        report.vehicle_performance
            .forEach(function (vehicle) {

                rows.push([

                    vehicle.type_name,

                    vehicle.total_trips,

                    vehicle.completed_trips,

                    vehicle.completed_seats,

                    Number(vehicle.estimated_fare)
                        .toFixed(2)

                ]);

            });

        rows.push(

            [],

            ['DESTINATION PERFORMANCE'],

            [

                'Destination',

                'Total Trips',

                'Completed Trips',

                'Completed Passenger Seats'

            ]

        );

        report.destination_performance
            .forEach(function (destination) {

                rows.push([

                    destination.destination_name,

                    destination.total_trips,

                    destination.completed_trips,

                    destination.completed_seats

                ]);

            });

        rows.push(

            [],

            ['TRIP PERFORMANCE REPORT'],

            [

                'Trip ID',

                'Route',

                'Vehicle',

                'Vehicle Type',

                'Plate Number',

                'Driver',

                'Departure Date',

                'Departure Time',

                'Total Requests',

                'Completed Passenger Seats',

                'Estimated Fare (PHP)',

                'Status'

            ]

        );

        report.trips.forEach(function (trip) {

            rows.push([

                trip.trip_id,

                trip.route_name,

                trip.vehicle_name,

                trip.type_name,

                trip.plate_number,

                trip.driver_name,

                trip.departure_date,

                trip.departure_time,

                trip.total_requests,

                trip.completed_seats,

                Number(trip.estimated_fare)
                    .toFixed(2),

                trip.trip_status

            ]);

        });

        rows.push(

            [],

            [

                'Note',

                'Estimated fare is not verified payment or actual collected revenue.'

            ]

        );

        const csv = rows

            .map(row => row.map(csvCell).join(','))

            .join('\r\n');

        const blob = new Blob(

            ['\uFEFF' + csv],

            {

                type: 'text/csv;charset=utf-8;'

            }

        );

        const url = URL.createObjectURL(blob);

        const link = document.createElement('a');

        link.href = url;

        link.download =

            'SAKAYTA_Report_' +

            report.generated_at.slice(0, 10) +

            '.csv';

        document.body.appendChild(link);

        link.click();

        link.remove();

        setTimeout(function () {

            URL.revokeObjectURL(url);

        }, 1000);

    }


    // ==========================================
    // FORM EVENTS
    // ==========================================

    form.addEventListener('submit', function (event) {

        event.preventDefault();

        loadReport(true);

    });

    $('resetReport').addEventListener(

        'click',

        function () {

            if (loading) {
                return;
            }

            form.reset();

            loadReport();

        }

    );


    // DISABLE EXPORT WHEN FILTERS CHANGE

    form.addEventListener('change', function () {

        $('exportReport').disabled = true;

        $('printReport').disabled = true;

    });


    // ==========================================
    // EXPORT AND PRINT
    // ==========================================

    $('exportReport').addEventListener(

        'click',

        exportCSV

    );

    $('printReport').addEventListener(

        'click',

        function () {

            if (currentReport && !loading) {

                window.print();

            }

        }

    );


    // ==========================================
    // INITIAL REPORT
    // ==========================================

    loadReport();

});
