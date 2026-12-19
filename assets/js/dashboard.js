
// RESET SCROLL POSITION ON PAGE REFRESH

if ('scrollRestoration' in history) {
    history.scrollRestoration = 'manual';
}

window.addEventListener('load', function () {
    window.scrollTo({
        top: 0,
        left: 0,
        behavior: 'instant'
    });
});


document.addEventListener('DOMContentLoaded', function () {

    // SIDEBAR TOGGLE

    const dashboardLayout =
        document.getElementById('dashboardLayout');

    const sidebarToggle =
        document.getElementById('sidebarToggle');

    if (dashboardLayout && sidebarToggle) {

        sidebarToggle.addEventListener('click', function () {

            dashboardLayout.classList.toggle(
                'sidebar-collapsed'
            );

        });

    }


    // PROFILE DROPDOWN

    const profileToggle =
        document.getElementById('profileToggle');

    const profileDropdown =
        document.getElementById('profileDropdown');

    if (profileToggle && profileDropdown) {

        profileToggle.addEventListener('click', function (event) {

            event.stopPropagation();

            const isOpen =
                profileDropdown.classList.toggle('show');

            profileToggle.setAttribute(
                'aria-expanded',
                String(isOpen)
            );

        });


        document.addEventListener('click', function (event) {

            if (
                !profileToggle.contains(event.target) &&
                !profileDropdown.contains(event.target)
            ) {

                profileDropdown.classList.remove('show');

                profileToggle.setAttribute(
                    'aria-expanded',
                    'false'
                );

            }

        });


        document.addEventListener('keydown', function (event) {

            if (event.key === 'Escape') {

                profileDropdown.classList.remove('show');

                profileToggle.setAttribute(
                    'aria-expanded',
                    'false'
                );

            }

        });

    }


    // TRIP SEARCH VALIDATION

    const tripSearchForm =
        document.getElementById('tripSearchForm');

    const origin =
        document.getElementById('origin');

    const destination =
        document.getElementById('destination');

    if (tripSearchForm && origin && destination) {

        function validateDestination() {

            if (
                origin.value !== '' &&
                origin.value === destination.value
            ) {

                destination.setCustomValidity(
                    'Origin and destination must be different.'
                );

            } else {

                destination.setCustomValidity('');

            }

        }

        origin.addEventListener(
            'change',
            validateDestination
        );

        destination.addEventListener(
            'change',
            validateDestination
        );

        tripSearchForm.addEventListener('submit', function (event) {

            validateDestination();

            if (!tripSearchForm.checkValidity()) {

                event.preventDefault();

                tripSearchForm.reportValidity();

            }

        });

    }


    // ==========================================
    // LIVE SIDEBAR NOTIFICATION COUNTS
    // ==========================================

    const notificationRefreshInterval = 30000;

    let notificationRequestRunning = false;

    let notificationTimer = null;

    let notificationPollingStopped = false;


    // ==========================================
    // UPDATE BADGE DISPLAY
    // ==========================================

  function updateBadge(selector, count) {
    document.querySelectorAll(selector).forEach(badge => {
        const value = Number(count) || 0;

        if (value <= 0) {
            badge.hidden = true;
            badge.textContent = '';
            return;
        }

        badge.hidden = false;
        badge.textContent = value > 99 ? '99+' : String(value);
    });
}


    // ==========================================
    // UPDATE ALL SIDEBAR COUNTS
    // ==========================================

    function updateSidebarCounts(counts) {

        if (!counts || typeof counts !== 'object') {
            return;
        }

        // UNREAD NOTIFICATIONS

        updateBadge(
            '[data-notification-count]',
            counts.unread
        );


        // DRIVER VERIFICATION

        updateBadge(
            '[data-menu-count="driver-verification"]',
            counts.driver_verification
        );


        // PICKUP REQUESTS

        updateBadge(
            '[data-menu-count="pickup-requests"]',
            counts.pickup_requests
        );

    }


    // ==========================================
    // STOP POLLING
    // ==========================================

    function stopNotificationPolling() {

        notificationPollingStopped = true;

        if (notificationTimer !== null) {

            clearInterval(notificationTimer);

            notificationTimer = null;

        }

    }


    // ==========================================
    // FETCH SIDEBAR COUNTS
    // ==========================================

    async function refreshSidebarCounts() {

        const hasNotificationBadges =
            document.querySelector(
                '[data-notification-count]'
            );

        const hasMenuBadges =
            document.querySelector(
                '[data-menu-count]'
            );

        if (
            (!hasNotificationBadges && !hasMenuBadges) ||
            notificationRequestRunning ||
            notificationPollingStopped ||
            document.hidden
        ) {
            return;
        }


        notificationRequestRunning = true;

        const controller = new AbortController();

        const timeout = setTimeout(function () {

            controller.abort();

        }, 10000);


        try {

            const response = await fetch(
                '/sakayta/api/notifications.php?counts_only=1',
                {
                    method: 'GET',

                    credentials: 'same-origin',

                    cache: 'no-store',

                    signal: controller.signal,

                    headers: {
                        'Accept': 'application/json'
                    }
                }
            );


            // STOP IF SESSION IS INVALID

            if (
                response.status === 401 ||
                response.status === 403
            ) {

                stopNotificationPolling();

                return;

            }


            if (!response.ok) {

                throw new Error(
                    'Unable to retrieve sidebar counts.'
                );

            }


            const result = await response.json();


            if (
                result.success === true &&
                result.data &&
                result.data.counts
            ) {

                updateSidebarCounts(
                    result.data.counts
                );

            }

        } catch (error) {

            console.warn(
                'Sidebar count refresh failed:',
                error.message
            );

        } finally {

            clearTimeout(timeout);

            notificationRequestRunning = false;

        }

    }


    // ==========================================
    // START AUTOMATIC SIDEBAR COUNT REFRESH
    // ==========================================

    if (
        document.querySelector(
            '[data-notification-count], [data-menu-count]'
        )
    ) {

        // INITIAL REFRESH

        refreshSidebarCounts();


        // REFRESH EVERY 30 SECONDS

        notificationTimer = setInterval(
            refreshSidebarCounts,
            notificationRefreshInterval
        );


        // REFRESH WHEN RETURNING TO TAB

        document.addEventListener(
            'visibilitychange',
            function () {

                if (!document.hidden) {

                    refreshSidebarCounts();

                }

            }
        );

    }

});
