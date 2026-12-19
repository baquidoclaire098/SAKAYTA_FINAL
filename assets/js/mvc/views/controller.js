import * as model from './model.js';

import pickupView from './views/PickupView.js';


// ==========================================
// CONTROL PICKUP UPDATE
// ==========================================

export function controlPickupUpdate(input) {

    try {

        const data = model.updatePickupState(input);

        pickupView.update(data);

        return data;

    } catch (error) {

        pickupView.renderError(error.message);

        return null;

    }

}


// ==========================================
// INITIALIZE EVENT HANDLERS
// ==========================================

export function initPickupController(handler) {

    pickupView.addHandlerUpdate(handler);

}
