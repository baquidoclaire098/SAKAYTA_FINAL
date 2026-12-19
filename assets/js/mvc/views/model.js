import {
    calculateSegmentFare
} from '../modules/business-rules.js';


// ==========================================
// APPLICATION STATE
// ==========================================

export const state = {

    pickup: {

        boarding: null,
        dropoff: null,
        seats: 1,
        segmentDistance: 0,
        segmentFare: 0,
        estimatedTotal: 0

    }

};


// ==========================================
// UPDATE PICKUP STATE
// ==========================================

export function updatePickupState({

    fullRouteFare,
    totalRouteDistance,
    boarding,
    dropoff,
    seats

}) {

    if (!boarding || !dropoff) {

        throw new Error(
            'Please select your boarding and drop-off stops.'
        );

    }

    const fare = calculateSegmentFare(

        fullRouteFare,
        totalRouteDistance,
        boarding.distance,
        dropoff.distance,
        seats

    );

    state.pickup = {

        boarding,
        dropoff,
        seats,

        segmentDistance: fare.segmentDistance,
        segmentFare: fare.segmentFare,
        estimatedTotal: fare.estimatedTotal

    };

    return state.pickup;

}
