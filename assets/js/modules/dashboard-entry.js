import { getTodayDateValue } from './date-utils.js';

// Get the travel date input
const travelDateInput = document.getElementById('travel_date');

// Prevent users from selecting a past travel date
if (travelDateInput) {
    travelDateInput.min = getTodayDateValue();
}

