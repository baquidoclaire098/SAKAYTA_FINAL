import View from './View.js';

import {
    formatCurrency
} from '../../modules/business-rules.js';


class PickupView extends View {

    _parentElement = document.getElementById('stopSelectionMessage');


    // ==========================================
    // PUBLISH USER EVENTS
    // ==========================================

    addHandlerUpdate(handler) {

        const boardingStop =
            document.getElementById('boardingStop');

        const dropoffStop =
            document.getElementById('dropoffStop');

        const seatsInput =
            document.getElementById('numberOfSeats');

        boardingStop.addEventListener('change', () => {
            handler('boarding');
        });

        dropoffStop.addEventListener('change', () => {
            handler('dropoff');
        });

        seatsInput.addEventListener('input', () => {
            handler('seats');
        });

        seatsInput.addEventListener('change', () => {
            handler('seats');
        });

    }


    // ==========================================
    // TARGETED DOM UPDATE
    // ==========================================

    update(data) {

        const values = {

            summaryBoarding: data.boarding.name,

            summaryDropoff: data.dropoff.name,

            summaryDistance:
                data.segmentDistance.toFixed(2) + ' km',

            summarySeats: data.seats,

            segmentFare:
                formatCurrency(data.segmentFare),

            tripFareDisplay:
                formatCurrency(data.segmentFare),

            totalFare:
                formatCurrency(data.estimatedTotal)

        };

        Object.entries(values).forEach(([id, value]) => {

            const element = document.getElementById(id);

            if (element) {

                element.textContent = value;

            }

        });

    }

}


export default new PickupView();
