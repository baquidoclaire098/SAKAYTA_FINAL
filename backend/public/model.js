// ==========================================
// API CONFIGURATION
// ==========================================

const API_URL = '/api/pickup-requests';

const AUTH_URL = '/api/auth';


// ==========================================
// APPLICATION STATE
// ==========================================

export const state = {

    user: null,

    token: null,

    pickupRequests: []

};


// ==========================================
// API REQUEST HANDLER
// ==========================================

async function apiRequest(url, options = {}) {

    const response = await fetch(url, {

        ...options,

        headers: {

            Accept: 'application/json',

            ...(options.body
                ? {
                    'Content-Type': 'application/json'
                }
                : {}),

            ...(state.token
                ? {
                    Authorization: `Bearer ${state.token}`
                }
                : {}),

            ...options.headers

        }

    });

    if (response.status === 204) {
        return null;
    }

    const result = await response.json();

    if (!response.ok || result.success === false) {

        const error = new Error(
            result.message || 'API request failed.'
        );

        error.status = response.status;

        throw error;

    }

    return result;

}


// ==========================================
// LOGIN
// ==========================================

export async function login(email, password) {

    const result = await apiRequest(
        `${AUTH_URL}/login`,
        {
            method: 'POST',

            body: JSON.stringify({
                email,
                password
            })
        }
    );

    if (result.user.role !== 'passenger') {

        throw new Error(
            'This portal is for passenger accounts only.'
        );

    }

    state.user = result.user;

    state.token = result.token;

    return state.user;

}


// ==========================================
// LOGOUT
// ==========================================

export function logout() {

    state.user = null;

    state.token = null;

    state.pickupRequests = [];

}


// ==========================================
// GET ALL OWN PICKUP REQUESTS
// ==========================================

export async function loadPickupRequests() {

    const result = await apiRequest(API_URL);

    state.pickupRequests = result.data;

    return state.pickupRequests;

}


// ==========================================
// GET SINGLE PICKUP REQUEST
// ==========================================

export async function getPickupRequest(id) {

    return apiRequest(`${API_URL}/${id}`);

}


// ==========================================
// CREATE PICKUP REQUEST
// ==========================================

export async function createPickupRequest(data) {

    return apiRequest(API_URL, {

        method: 'POST',

        body: JSON.stringify(data)

    });

}


// ==========================================
// UPDATE PICKUP REQUEST
// ==========================================

export async function updatePickupRequest(id, data) {

    return apiRequest(`${API_URL}/${id}`, {

        method: 'PUT',

        body: JSON.stringify(data)

    });

}


// ==========================================
// DELETE PICKUP REQUEST
// ==========================================

export async function deletePickupRequest(id) {

    return apiRequest(`${API_URL}/${id}`, {

        method: 'DELETE'

    });

}