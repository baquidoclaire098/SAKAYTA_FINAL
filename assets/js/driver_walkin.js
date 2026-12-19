
document.addEventListener('DOMContentLoaded', function () {

    'use strict';

    const forms = document.querySelectorAll('.dt-walkin-form');

    forms.forEach(function (form) {

        const groupsContainer = form.querySelector('.dt-walkin-groups');
        const addButton = form.querySelector('.dt-walkin-add');
        const saveButton = form.querySelector('.dt-walkin-save');
        const message = form.querySelector('.dt-walkin-message');

        if (!groupsContainer || !saveButton || !message) {
            return;
        }

        const tripIdInput = form.querySelector('[name="trip_id"]');
        const csrfInput = form.querySelector('[name="csrf_token"]');

        const API_URL = '../api/driver_walkin.php';

        let isSaving = false;

        function showMessage(text, type) {
            message.textContent = text;
            message.hidden = false;
            message.className = 'dt-walkin-message ' + type;
        }

        function getGroups() {

            const rows = groupsContainer.querySelectorAll('.dt-walkin-group');
            const groups = [];

            rows.forEach(function (row) {

                const count = row.querySelector('[name="number_of_seats"]');
                const boarding = row.querySelector('[name="boarding_stop_id"]');
                const dropoff = row.querySelector('[name="dropoff_stop_id"]');
                const details = row.querySelector('[name="passenger_details"]');
                const notes = row.querySelector('[name="notes"]');

                groups.push({
                    number_of_seats: Number(count?.value || 0),
                    boarding_stop_id: Number(boarding?.value || 0),
                    dropoff_stop_id: Number(dropoff?.value || 0),
                    passenger_details: details?.value.trim() || '',
                    notes: notes?.value.trim() || ''
                });
            });

            return groups;
        }

        function validateGroups(groups) {

            for (let i = 0; i < groups.length; i++) {

                const group = groups[i];

                if (
                    !Number.isInteger(group.number_of_seats) ||
                    group.number_of_seats < 1
                ) {
                    return 'Enter a valid passenger count for Group ' + (i + 1) + '.';
                }

                if (
                    !Number.isInteger(group.boarding_stop_id) ||
                    !Number.isInteger(group.dropoff_stop_id) ||
                    group.boarding_stop_id < 1 ||
                    group.dropoff_stop_id < 1
                ) {
                    return 'Select boarding and drop-off stops for Group ' + (i + 1) + '.';
                }

                if (group.boarding_stop_id === group.dropoff_stop_id) {
                    return 'Boarding and drop-off stops must be different for Group ' + (i + 1) + '.';
                }

                if (group.passenger_details.length > 255) {
                    return 'Passenger details are too long in Group ' + (i + 1) + '.';
                }

                if (group.notes.length > 5000) {
                    return 'Notes are too long in Group ' + (i + 1) + '.';
                }
            }

            return null;
        }

        function updateSaveButton() {

            if (isSaving) return;

            const rows = groupsContainer.querySelectorAll('.dt-walkin-group');
            const countElement = form.querySelector('.dt-walkin-group-count');

            if (countElement) {
                countElement.textContent = rows.length;
            }

            saveButton.disabled = false;
        }

        function createGroup() {

            const firstRow = groupsContainer.querySelector('.dt-walkin-group');

            if (!firstRow) {
                showMessage('The walk-in group template is missing.', 'error');
                return;
            }

            const newRow = firstRow.cloneNode(true);

            newRow.querySelectorAll('input, textarea').forEach(function (input) {
                input.value = '';
            });

            newRow.querySelectorAll('select').forEach(function (select) {
                select.selectedIndex = 0;
            });

            groupsContainer.appendChild(newRow);

            updateSaveButton();
        }

        if (addButton) {
            addButton.addEventListener('click', function (event) {

                event.preventDefault();

                if (isSaving) return;

                createGroup();
            });
        }

        groupsContainer.addEventListener('click', function (event) {

            const removeButton = event.target.closest('.dt-walkin-remove');

            if (!removeButton || isSaving) return;

            event.preventDefault();

            const rows = groupsContainer.querySelectorAll('.dt-walkin-group');

            if (rows.length <= 1) {
                showMessage(
                    'At least one group row must remain. Leave it empty if there are no walk-in passengers.',
                    'error'
                );
                return;
            }

            removeButton.closest('.dt-walkin-group').remove();

            updateSaveButton();
        });

        groupsContainer.addEventListener('input', updateSaveButton);
        groupsContainer.addEventListener('change', updateSaveButton);

        form.addEventListener('submit', async function (event) {

            event.preventDefault();

            if (isSaving) return;

            const groups = getGroups();

            const emptyGroups = groups.every(function (group) {
                return (
                    group.number_of_seats === 0 &&
                    group.boarding_stop_id === 0 &&
                    group.dropoff_stop_id === 0 &&
                    group.passenger_details === '' &&
                    group.notes === ''
                );
            });

            const submittedGroups = emptyGroups ? [] : groups;

            const validationError = validateGroups(submittedGroups);

            if (validationError) {
                showMessage(validationError, 'error');
                return;
            }

            const totalPassengers = submittedGroups.reduce(
                function (total, group) {
                    return total + group.number_of_seats;
                },
                0
            );

            const csrfToken = csrfInput?.value || '';
            const tripId = Number(tripIdInput?.value || 0);

            if (!csrfToken || !tripId) {
                showMessage(
                    'Missing security token or trip information.',
                    'error'
                );
                return;
            }

            isSaving = true;
            saveButton.disabled = true;

            if (addButton) {
                addButton.disabled = true;
            }

            showMessage(
                'Saving ' + submittedGroups.length +
                ' group(s), ' + totalPassengers +
                ' passenger(s)...',
                'loading'
            );

            try {

                const response = await fetch(API_URL, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        csrf_token: csrfToken,
                        trip_id: tripId,
                        groups: submittedGroups
                    })
                });

                const result = await response.json();

                if (!response.ok || !result.success) {
                    throw new Error(
                        result.message || 'Unable to save walk-in groups.'
                    );
                }

                showMessage(
                    result.message +
                    ' Total passengers: ' +
                    (result.data?.total_walk_in_passengers ?? totalPassengers),
                    'success'
                );

                setTimeout(function () {
                    window.location.reload();
                }, 1000);

            } catch (error) {

                showMessage(
                    error.message || 'An unexpected error occurred.',
                    'error'
                );

                isSaving = false;
                saveButton.disabled = false;

                if (addButton) {
                    addButton.disabled = false;
                }
            }
        });

        updateSaveButton();

    });

});
