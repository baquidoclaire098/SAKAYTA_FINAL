document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    // ==========================================
    // MAP ELEMENTS
    // ==========================================

    const mapContainer = document.getElementById(
        'terminalLocationMap'
    );

    const mapDataElement = document.getElementById(
        'terminalMapData'
    );

    const mapError = document.getElementById(
        'terminalMapError'
    );

    if (!mapContainer || !mapDataElement) {
        return;
    }


    // ==========================================
    // MAP ERROR HANDLER
    // ==========================================

    function showMapError(message) {

        if (mapError) {

            mapError.textContent = message;

            mapError.hidden = false;

        }

    }


    // ==========================================
    // CHECK LEAFLET
    // ==========================================

    if (typeof L === 'undefined') {

        showMapError(
            'Unable to load the interactive map. ' +
            'Please check your internet connection ' +
            'or use Get Directions instead.'
        );

        return;

    }


    // ==========================================
    // READ TERMINAL DATA
    // ==========================================

    let terminalData;

    try {

        terminalData = JSON.parse(
            mapDataElement.textContent
        );

    } catch (error) {

        showMapError(
            'Unable to retrieve terminal location.'
        );

        console.error(
            'Terminal map data error:',
            error
        );

        return;

    }


    // ==========================================
    // VALIDATE COORDINATES
    // ==========================================

    const latitude = Number(
        terminalData.latitude
    );

    const longitude = Number(
        terminalData.longitude
    );

    if (

        terminalData.latitude === null ||

        terminalData.longitude === null ||

        !Number.isFinite(latitude) ||

        !Number.isFinite(longitude) ||

        latitude < -90 ||

        latitude > 90 ||

        longitude < -180 ||

        longitude > 180

    ) {

        showMapError(
            'The registered terminal location is invalid.'
        );

        return;

    }


    // ==========================================
    // INITIALIZE MAP
    // ==========================================

    let map;

    try {

        map = L.map(
            'terminalLocationMap',
            {
                zoomControl: true,
                scrollWheelZoom: false
            }
        ).setView(
            [latitude, longitude],
            16
        );


        // ======================================
        // OPENSTREETMAP TILE LAYER
        // ======================================

        const tileLayer = L.tileLayer(

            'https://tile.openstreetmap.org/{z}/{x}/{y}.png',

            {

                maxZoom: 19,

                attribution:
                    '&copy; <a href="https://www.openstreetmap.org/copyright">' +
                    'OpenStreetMap</a> contributors'

            }

        );


        // ======================================
        // MAP TILE ERROR
        // ======================================

        tileLayer.on('tileerror', function () {

            showMapError(
                'Some map tiles could not be loaded. ' +
                'You may use Get Directions instead.'
            );

        });

        tileLayer.addTo(map);


        // ======================================
        // CREATE TERMINAL MARKER
        // ======================================

        const marker = L.marker(

            [latitude, longitude],

            {

                title:
                    terminalData.name ||
                    'Departure Terminal',

                alt:
                    'Departure terminal location',

                draggable: false

            }

        ).addTo(map);


        // ======================================
        // SAFE POPUP CONTENT
        // ======================================

        const popupContent =
            document.createElement('div');

        const terminalName =
            document.createElement('strong');

        terminalName.textContent =
            terminalData.name ||
            'Departure Terminal';

        const terminalAddress =
            document.createElement('p');

        terminalAddress.textContent =
            terminalData.address ||
            'Address unavailable';

        terminalAddress.style.margin =
            '6px 0';

        const boardingLabel =
            document.createElement('small');

        boardingLabel.textContent =
            'Designated departure terminal';

        popupContent.appendChild(
            terminalName
        );

        popupContent.appendChild(
            terminalAddress
        );

        popupContent.appendChild(
            boardingLabel
        );

        marker.bindPopup(
            popupContent
        ).openPopup();


        // ======================================
        // ENABLE SCROLL ZOOM ON MAP CLICK
        // ======================================

        map.on('click', function () {

            map.scrollWheelZoom.enable();

        });

        map.on('mouseout', function () {

            map.scrollWheelZoom.disable();

        });


        // ======================================
        // MAP RESIZE HANDLER
        // ======================================

        function resizeMap() {

            if (map) {

                map.invalidateSize();

            }

        }

        window.addEventListener(
            'resize',
            resizeMap
        );

        window.addEventListener(
            'load',
            resizeMap
        );


        // ======================================
        // SIDEBAR COLLAPSE SUPPORT
        // ======================================

        const sidebarToggle =
            document.getElementById(
                'sidebarToggle'
            );

        if (sidebarToggle) {

            sidebarToggle.addEventListener(
                'click',
                function () {

                    setTimeout(
                        resizeMap,
                        350
                    );

                }
            );

        }


        // ======================================
        // OBSERVE MAP CONTAINER SIZE
        // ======================================

        if (
            typeof ResizeObserver !== 'undefined'
        ) {

            const observer =
                new ResizeObserver(
                    function () {

                        resizeMap();

                    }
                );

            observer.observe(
                mapContainer
            );

        }


        // ======================================
        // INITIAL MAP RESIZE
        // ======================================

        setTimeout(
            resizeMap,
            200
        );


    } catch (error) {

        showMapError(
            'Unable to initialize the terminal map. ' +
            'Please use Get Directions instead.'
        );

        console.error(
            'Terminal map initialization error:',
            error
        );

    }

});
