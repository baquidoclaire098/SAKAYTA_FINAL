
(function () {

    'use strict';

    // ==========================================
    // INITIALIZATION
    // ==========================================

    function initializeNotifications() {

        if (window.sakaytaNotificationsInitialized) {
            return;
        }

        window.sakaytaNotificationsInitialized = true;

        console.log('SAKAYTA Notifications initialized.');

        const $ = id => document.getElementById(id);

        const csrfToken = document.querySelector(
            'meta[name="csrf-token"]'
        )?.content || '';

        const messageBox = $('notificationMessage');

        const emptyState = $('noNotificationResults');
        const emptyTitle = $('noNotificationTitle');
        const emptyText = $('noNotificationText');

        const totalCount = $('totalNotificationCount');
        const unreadCount = $('unreadNotificationCount');
        const readCount = $('readNotificationCount');
        const unreadFilterCount = $('unreadFilterCount');

        const markAllButton = $('markAllReadBtn');

        let currentFilter = 'all';
        let processing = false;
        let messageTimer = null;


        // ======================================
        // GET CURRENT NOTIFICATION ITEMS
        // ======================================

        function getItems() {

            return [
                ...document.querySelectorAll('.notification-item')
            ];

        }


        // ======================================
        // DISPLAY MESSAGE
        // ======================================

        function showMessage(message, type = 'success') {

            if (!messageBox) {
                console.log(message);
                return;
            }

            clearTimeout(messageTimer);

            messageBox.hidden = false;

            messageBox.className =
                'notification-message ' + type;

            messageBox.textContent = message;

            if (type === 'success') {

                messageTimer = setTimeout(function () {

                    messageBox.hidden = true;

                }, 4000);

            }

        }


        function hideMessage() {

            if (!messageBox) return;

            clearTimeout(messageTimer);

            messageBox.hidden = true;

        }


        // ======================================
        // UPDATE COUNTS
        // ======================================

        function updateCounts(counts) {

            if (!counts) return;

            const total = Number(counts.total);
            const unread = Number(counts.unread);
            const read = Number(counts.read);

            if (
                !Number.isInteger(total) ||
                !Number.isInteger(unread) ||
                !Number.isInteger(read)
            ) {
                console.error('Invalid notification counts:', counts);
                return;
            }

            if (totalCount) {
                totalCount.textContent = total;
            }

            if (unreadCount) {
                unreadCount.textContent = unread;
            }

            if (readCount) {
                readCount.textContent = read;
            }

            if (unreadFilterCount) {
                unreadFilterCount.textContent = unread;
            }

            document.querySelectorAll('[data-notification-count]')
                .forEach(function (badge) {

                    badge.textContent =
                        unread > 99 ? '99+' : unread;

                    badge.hidden = unread === 0;

                });

            if (markAllButton) {

                markAllButton.disabled =
                    processing || unread === 0;

            }

        }


        // ======================================
        // GET COUNTS FROM CURRENT HTML
        // ======================================

        function calculateCounts() {

            const items = getItems();

            const total = items.length;

            const unread = items.filter(function (item) {

                return item.dataset.status === 'unread';

            }).length;

            return {
                total: total,
                unread: unread,
                read: total - unread
            };

        }


        // ======================================
        // FILTER NOTIFICATIONS
        // ======================================

        function filterNotifications() {

            const items = getItems();

            let visibleCount = 0;

            items.forEach(function (item) {

                const status = item.dataset.status;

                const shouldShow =
                    currentFilter === 'all' ||
                    currentFilter === status;

                item.hidden = !shouldShow;

                if (shouldShow) {
                    visibleCount++;
                }

            });


            document.querySelectorAll(
                '.notification-filter-btn'
            ).forEach(function (button) {

                const active =
                    button.dataset.filter === currentFilter;

                button.classList.toggle('active', active);

                button.setAttribute(
                    'aria-pressed',
                    active ? 'true' : 'false'
                );

            });


            if (emptyState) {

                emptyState.hidden = visibleCount !== 0;

                if (visibleCount === 0) {

                    if (items.length === 0) {

                        if (emptyTitle) {
                            emptyTitle.textContent =
                                'No Notifications Yet';
                        }

                        if (emptyText) {
                            emptyText.textContent =
                                'Your notifications will appear here.';
                        }

                    } else if (currentFilter === 'unread') {

                        if (emptyTitle) {
                            emptyTitle.textContent =
                                'No Unread Notifications';
                        }

                        if (emptyText) {
                            emptyText.textContent =
                                'You are all caught up!';
                        }

                    } else if (currentFilter === 'read') {

                        if (emptyTitle) {
                            emptyTitle.textContent =
                                'No Read Notifications';
                        }

                        if (emptyText) {
                            emptyText.textContent =
                                'Your read notifications will appear here.';
                        }

                    }

                }

            }

        }


        // ======================================
        // UPDATE ONE NOTIFICATION IN HTML
        // ======================================

        function markItemAsRead(item) {

            if (!item) return;

            item.dataset.status = 'read';

            item.classList.remove('unread');
            item.classList.add('read');

            const dot = item.querySelector(
                '.notification-unread-dot'
            );

            if (dot) {
                dot.hidden = true;
            }

            const button = item.querySelector(
                '.mark-read-btn'
            );

            if (button) {
                button.hidden = true;
                button.disabled = false;
            }

        }


        // ======================================
        // PROCESSING STATE
        // ======================================

        function setProcessing(value) {

            processing = value;

            document.querySelectorAll('.mark-read-btn')
                .forEach(function (button) {

                    button.disabled = value;

                });

            if (markAllButton) {

                const unread = Number(
                    unreadCount?.textContent || 0
                );

                markAllButton.disabled =
                    value || unread === 0;

            }

        }


        // ======================================
        // API REQUEST
        // ======================================

        async function sendRequest(action, notificationId = null) {

            if (!csrfToken) {

                throw new Error(
                    'Security token missing. Please refresh the page.'
                );

            }

            const payload = {
                action: action,
                csrf_token: csrfToken
            };

            if (notificationId !== null) {

                payload.notification_id = notificationId;

            }

            const response = await fetch(
                '../api/notifications.php',
                {
                    method: 'PATCH',

                    credentials: 'same-origin',

                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },

                    body: JSON.stringify(payload)
                }
            );

            const raw = await response.text();

            let result;

            try {

                result = JSON.parse(raw);

            } catch (error) {

                console.error('API returned invalid JSON:', raw);

                throw new Error(
                    'Invalid API response. Check the PHP error log.'
                );

            }

            console.log('Notification API response:', result);

            if (!response.ok || result.success !== true) {

                throw new Error(
                    result.message ||
                    'Unable to update notification.'
                );

            }

            return result;

        }


        // ======================================
        // MARK ONE NOTIFICATION AS READ
        // ======================================

        async function markAsRead(button) {

            if (processing || button.disabled) return;

            const notificationId = Number(
                button.dataset.notificationId
            );

            if (
                !Number.isInteger(notificationId) ||
                notificationId <= 0
            ) {

                showMessage(
                    'Invalid notification ID.',
                    'error'
                );

                return;

            }

            const item = button.closest('.notification-item');

            if (!item) return;

            if (item.dataset.status === 'read') return;

            setProcessing(true);

            showMessage(
                'Updating notification...',
                'info'
            );

            try {

                const result = await sendRequest(
                    'mark_read',
                    notificationId
                );

                markItemAsRead(item);

                updateCounts(
                    result.data?.counts || calculateCounts()
                );

                filterNotifications();

                showMessage(
                    result.message ||
                    'Notification marked as read.',
                    'success'
                );

            } catch (error) {

                console.error('Mark as read failed:', error);

                showMessage(error.message, 'error');

            } finally {

                setProcessing(false);

            }

        }


        // ======================================
        // MARK ALL NOTIFICATIONS AS READ
        // ======================================

        async function markAllAsRead() {

            if (processing) return;

            if (!markAllButton || markAllButton.disabled) {
                return;
            }

            setProcessing(true);

            showMessage(
                'Updating all notifications...',
                'info'
            );

            try {

                const result = await sendRequest(
                    'mark_all_read'
                );

                getItems().forEach(function (item) {

                    markItemAsRead(item);

                });

                updateCounts(
                    result.data?.counts || calculateCounts()
                );

                filterNotifications();

                showMessage(
                    result.message ||
                    'All notifications marked as read.',
                    'success'
                );

            } catch (error) {

                console.error('Mark all as read failed:', error);

                showMessage(error.message, 'error');

            } finally {

                setProcessing(false);

            }

        }


        // ======================================
        // DELEGATED CLICK EVENTS
        // ======================================

        document.addEventListener('click', function (event) {

            const filterButton = event.target.closest(
                '.notification-filter-btn'
            );

            if (filterButton) {

                event.preventDefault();

                if (processing) return;

                const selectedFilter =
                    filterButton.dataset.filter;

                if (
                    !['all', 'unread', 'read'].includes(
                        selectedFilter
                    )
                ) {
                    return;
                }

                currentFilter = selectedFilter;

                hideMessage();

                filterNotifications();

                return;

            }


            const markReadButton = event.target.closest(
                '.mark-read-btn'
            );

            if (markReadButton) {

                event.preventDefault();

                markAsRead(markReadButton);

                return;

            }


            const markAll = event.target.closest(
                '#markAllReadBtn'
            );

            if (markAll) {

                event.preventDefault();

                markAllAsRead();

            }

        });


        // ======================================
        // INITIALIZE COUNTS AND FILTER
        // ======================================

        updateCounts(calculateCounts());

        currentFilter = 'all';

        filterNotifications();

    }


    // ==========================================
    // START WITHOUT DEPENDING ON DOMContentLoaded
    // ==========================================

    initializeNotifications();

})();
