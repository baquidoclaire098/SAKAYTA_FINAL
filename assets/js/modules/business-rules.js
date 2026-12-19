export function validatePositiveInteger(value, fieldName = 'Value') {

    const number = Number(value);

    if (!Number.isSafeInteger(number) || number <= 0) {
        throw new Error(`${fieldName} must be a positive whole number.`);
    }

    return number;
}

export function validateTextLength(
    value,
    maxBytes,
    fieldName = 'Text'
) {

    const text = String(value ?? '').trim();

    if (!text) {
        throw new Error(`${fieldName} is required.`);
    }

    const byteLength = new TextEncoder().encode(text).length;

    if (byteLength > maxBytes) {
        throw new Error(
            `${fieldName} must not exceed ${maxBytes} bytes.`
        );
    }

    return text;
}


export function validateCoordinates(latitude, longitude) {

    if (
        !Number.isFinite(latitude) ||
        !Number.isFinite(longitude) ||
        latitude < -90 ||
        latitude > 90 ||
        longitude < -180 ||
        longitude > 180
    ) {
        throw new Error('Invalid latitude or longitude.');
    }

    return { latitude, longitude };
}

export function readCoordinate(value) {

    if (
        typeof value !== 'string' ||
        value.trim() === ''
    ) {
        return NaN;
    }

    return Number(value);
}

export function calculatePercentage(value, total) {

    const amount = Number(value);
    const maximum = Number(total);

    if (
        !Number.isFinite(amount) ||
        !Number.isFinite(maximum) ||
        amount < 0 ||
        maximum < 0
    ) {
        throw new Error('Invalid values for percentage calculation.');
    }

    if (maximum === 0) {
        return 0;
    }

    return (amount / maximum) * 100;
}


export function formatCurrency(value) {

    const amount = Number(value);

    if (!Number.isFinite(amount)) {
        throw new Error('Invalid currency amount.');
    }

    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP'
    }).format(amount);
}


export function formatDate(value) {

    const date = new Date(
        String(value ?? '').replace(' ', 'T')
    );

    if (Number.isNaN(date.getTime())) {
        throw new Error('Invalid date value.');
    }

    return new Intl.DateTimeFormat('en-PH', {
        timeZone: 'Asia/Manila',
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    }).format(date);
}

export function calculateSegmentFare(
    fullRouteFare,
    totalRouteDistance,
    boardingDistance,
    dropoffDistance,
    seats
) {

    const segmentDistance =
        dropoffDistance - boardingDistance;

    if (
        !Number.isFinite(fullRouteFare) ||
        fullRouteFare <= 0 ||
        !Number.isFinite(totalRouteDistance) ||
        totalRouteDistance <= 0 ||
        !Number.isFinite(boardingDistance) ||
        !Number.isFinite(dropoffDistance) ||
        boardingDistance < 0 ||
        segmentDistance <= 0 ||
        !Number.isSafeInteger(seats) ||
        seats < 1
    ) {
        throw new Error(
            'Unable to calculate the selected route segment.'
        );
    }

    const segmentFare = Number(
        (
            fullRouteFare *
            (segmentDistance / totalRouteDistance)
        ).toFixed(2)
    );

    const estimatedTotal = Number(
        (segmentFare * seats).toFixed(2)
    );

    return {
        segmentDistance,
        segmentFare,
        estimatedTotal
    };
}
