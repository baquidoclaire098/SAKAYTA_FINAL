
(() => {
    'use strict';

    const api = '../api/route-schedules.php';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    const form = document.getElementById('rtForm');
    const rows = document.getElementById('rtRows');
    const routeSelect = document.getElementById('rtRoute');
    const message = document.getElementById('rtMessage');

    const escapeHtml = value =>
        String(value ?? '').replace(/[&<>"']/g, ch => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[ch]));

    const showMessage = (text, ok = true) => {
        message.textContent = text;
        message.className = `rt-msg show ${ok ? 'ok' : 'err'}`;
    };

    // ==========================================
    // EDIT MODAL DESIGN
    // ==========================================

    const modalStyle = document.createElement('style');

    modalStyle.textContent = `
        .rt-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15,23,42,.58);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 18px;
            z-index: 9999;
        }

        .rt-modal-backdrop.open {
            display: flex;
        }

        .rt-modal {
            width: min(100%, 480px);
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 24px 70px rgba(0,0,0,.24);
            overflow: hidden;
        }

        .rt-modal-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 19px 22px;
            border-bottom: 1px solid #edf0f4;
        }

        .rt-modal-head h3 {
            margin: 0;
            color: #173b5e;
            font-size: 19px;
        }

        .rt-modal-close {
            border: 0;
            background: #f1f5f9;
            color: #475569;
            width: 34px;
            height: 34px;
            border-radius: 9px;
            font-size: 20px;
            cursor: pointer;
        }

        .rt-modal-body {
            padding: 22px;
            display: grid;
            gap: 16px;
        }

        .rt-modal-body label {
            display: block;
            color: #34465a;
            font-size: 13px;
            font-weight: 700;
        }

        .rt-modal-body input {
            display: block;
            width: 100%;
            box-sizing: border-box;
            margin-top: 7px;
            padding: 12px;
            border: 1px solid #d6dee8;
            border-radius: 9px;
            font: inherit;
            color: #172b3c;
            background: #fff;
        }

        .rt-modal-foot {
            display: flex;
            justify-content: flex-end;
            gap: 9px;
            padding: 16px 22px;
            background: #f8fafc;
            border-top: 1px solid #edf0f4;
        }

        .rt-modal-error {
            display: none;
            padding: 10px 12px;
            border-radius: 8px;
            background: #fff0f0;
            color: #a32626;
            font-size: 13px;
        }

        .rt-modal-error.show {
            display: block;
        }

        .rt-btn:disabled {
            opacity: .6;
            cursor: not-allowed;
        }
    `;

    document.head.appendChild(modalStyle);

    // ==========================================
    // CREATE EDIT MODAL
    // ==========================================

    const modal = document.createElement('div');

    modal.className = 'rt-modal-backdrop';

    modal.innerHTML = `
        <section class="rt-modal"
                 role="dialog"
                 aria-modal="true"
                 aria-labelledby="rtEditTitle">

            <div class="rt-modal-head">
                <h3 id="rtEditTitle">Edit Departure Schedule</h3>

                <button type="button"
                        class="rt-modal-close"
                        id="rtEditClose">
                    &times;
                </button>
            </div>

            <form id="rtEditForm">

                <div class="rt-modal-body">

                    <div id="rtEditRoute"
                         style="font-weight:700;color:#173b5e">
                    </div>

                    <label>
                        Departure Time

                        <input type="time"
                               id="rtEditTime"
                               required>
                    </label>

                    <label>
                        Travel Duration (minutes)

                        <input type="number"
                               id="rtEditDuration"
                               min="1"
                               max="1440"
                               required>
                    </label>

                    <div class="rt-modal-error"
                         id="rtEditError"
                         role="alert">
                    </div>

                </div>

                <div class="rt-modal-foot">

                    <button type="button"
                            class="rt-btn alt"
                            id="rtEditCancel">
                        Cancel
                    </button>

                    <button type="submit"
                            class="rt-btn"
                            id="rtEditSave">
                        Save Changes
                    </button>

                </div>

            </form>
        </section>
    `;

    document.body.appendChild(modal);

    const editForm = document.getElementById('rtEditForm');
    const editTime = document.getElementById('rtEditTime');
    const editDuration = document.getElementById('rtEditDuration');
    const editError = document.getElementById('rtEditError');
    const editSave = document.getElementById('rtEditSave');

    let editingId = null;

    function closeEdit() {
        modal.classList.remove('open');
        editingId = null;
        editError.classList.remove('show');
    }

    function openEdit(button) {
        editingId = Number(button.dataset.edit);

        document.getElementById('rtEditRoute').textContent =
            button.dataset.route || 'Selected route';

        editTime.value = button.dataset.time || '';
        editDuration.value = button.dataset.duration || '';

        editError.textContent = '';
        editError.classList.remove('show');

        modal.classList.add('open');
        editTime.focus();
    }

    document.getElementById('rtEditClose')
        .addEventListener('click', closeEdit);

    document.getElementById('rtEditCancel')
        .addEventListener('click', closeEdit);

    modal.addEventListener('click', event => {
        if (event.target === modal) {
            closeEdit();
        }
    });

    document.addEventListener('keydown', event => {
        if (
            event.key === 'Escape' &&
            modal.classList.contains('open')
        ) {
            closeEdit();
        }
    });

    // ==========================================
    // API REQUEST
    // ==========================================

    async function request(method = 'GET', data = null) {

        const options = {
            method,
            headers: {
                'Accept': 'application/json'
            }
        };

        if (data) {
            options.headers['Content-Type'] = 'application/json';
            options.headers['X-CSRF-Token'] = csrf;
            options.body = JSON.stringify(data);
        }

        const response = await fetch(api, options);
        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || 'Request failed.');
        }

        return result.data || {};
    }

    // ==========================================
    // FORMAT TIME
    // ==========================================

    function formatTime(value) {

        const [h, m] = String(value)
            .slice(0, 5)
            .split(':')
            .map(Number);

        const date = new Date();

        date.setHours(h, m, 0, 0);

        return date.toLocaleTimeString([], {
            hour: 'numeric',
            minute: '2-digit'
        });
    }

    // ==========================================
    // LOAD TIMETABLE
    // ==========================================

    async function load() {

        rows.innerHTML = `
            <tr>
                <td colspan="6">Loading timetable...</td>
            </tr>
        `;

        try {

            const data = await request();

            const current = routeSelect.value;

            routeSelect.innerHTML =
                '<option value="">Select route</option>' +

                (data.routes || []).map(route => `
                    <option value="${route.route_id}"
                            data-duration="${route.estimated_duration_minutes || 60}">
                        ${escapeHtml(route.route_name)}
                    </option>
                `).join('');

            if (current) {
                routeSelect.value = current;
            }

            const templates = data.templates || [];

            if (!templates.length) {
                rows.innerHTML = `
                    <tr>
                        <td colspan="6">
                            No timetable schedules yet.
                        </td>
                    </tr>
                `;
                return;
            }

            rows.innerHTML = templates.map(t => `
                <tr>

                    <td>
                        <strong>${escapeHtml(t.route_name)}</strong>
                        <br>
                        <small>
                            ${escapeHtml(t.origin_name)}
                            →
                            ${escapeHtml(t.destination_name)}
                        </small>
                    </td>

                    <td>
                        ${String(t.vehicle_category).toUpperCase()}
                    </td>

                    <td>
                        ${formatTime(t.departure_time)}
                    </td>

                    <td>
                        ${Number(t.travel_duration_minutes)} min
                    </td>

                    <td>
                        <span class="rt-status ${
                            Number(t.is_active) === 1
                                ? 'rt-on'
                                : 'rt-off'
                        }">
                            ${
                                Number(t.is_active) === 1
                                    ? 'ACTIVE'
                                    : 'INACTIVE'
                            }
                        </span>
                    </td>

                    <td>
                        <div class="rt-actions">

                            <button type="button"
                                    class="rt-btn alt"
                                    data-edit="${t.template_id}"
                                    data-route="${escapeHtml(t.route_name)} (${String(t.vehicle_category).toUpperCase()})"
                                    data-time="${String(t.departure_time).slice(0,5)}"
                                    data-duration="${t.travel_duration_minutes}">
                                Edit
                            </button>

                            <button type="button"
                                    class="rt-btn ${
                                        Number(t.is_active) === 1 ? 'alt' : ''
                                    }"
                                    data-toggle="${t.template_id}">
                                ${
                                    Number(t.is_active) === 1
                                        ? 'Deactivate'
                                        : 'Activate'
                                }
                            </button>

                        </div>
                    </td>

                </tr>
            `).join('');

        } catch (error) {

            rows.innerHTML = `
                <tr>
                    <td colspan="6">
                        ${escapeHtml(error.message)}
                    </td>
                </tr>
            `;

            showMessage(error.message, false);
        }
    }

    // ==========================================
    // ADD SCHEDULE
    // ==========================================

    form.addEventListener('submit', async event => {

        event.preventDefault();

        const data = Object.fromEntries(
            new FormData(form).entries()
        );

        data.route_id = Number(data.route_id);
        data.travel_duration_minutes =
            Number(data.travel_duration_minutes);

        try {

            await request('POST', data);

            showMessage('Schedule added successfully.');

            form.reset();

            await load();

        } catch (error) {

            showMessage(error.message, false);
        }
    });

    // ==========================================
    // EDIT AND ACTIVATE / DEACTIVATE
    // ==========================================

    rows.addEventListener('click', async event => {

        const toggle = event.target.closest('[data-toggle]');
        const edit = event.target.closest('[data-edit]');

        if (toggle) {

            try {

                await request('PATCH', {
                    action: 'toggle',
                    template_id: Number(toggle.dataset.toggle)
                });

                showMessage('Schedule status updated.');

                await load();

            } catch (error) {

                showMessage(error.message, false);
            }
        }

        if (edit) {
            openEdit(edit);
        }
    });

    // ==========================================
    // SAVE EDITED SCHEDULE
    // ==========================================

    editForm.addEventListener('submit', async event => {

        event.preventDefault();

        if (!editingId) return;

        const time = editTime.value;
        const duration = Number(editDuration.value);

        if (
            !time ||
            !Number.isInteger(duration) ||
            duration < 1 ||
            duration > 1440
        ) {

            editError.textContent =
                'Please enter a valid departure time and travel duration.';

            editError.classList.add('show');

            return;
        }

        editSave.disabled = true;
        editSave.textContent = 'Saving...';

        try {

            await request('PATCH', {
                action: 'update',
                template_id: editingId,
                departure_time: time,
                travel_duration_minutes: duration
            });

            closeEdit();

            showMessage('Schedule updated successfully.');

            await load();

        } catch (error) {

            editError.textContent = error.message;
            editError.classList.add('show');

        } finally {

            editSave.disabled = false;
            editSave.textContent = 'Save Changes';
        }
    });

    // ==========================================
    // REFRESH
    // ==========================================

    document.getElementById('rtRefresh')
        .addEventListener('click', load);

    load();

})();
