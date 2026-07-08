const API = {
    async request(endpoint, method = 'GET', data = null) {
        let url = `./api/${endpoint}.php`;
        const options = {
            method,
            headers: {},
            credentials: 'include'
        };

        if (method !== 'GET') {
            const csrfToken = (typeof App !== 'undefined' && App.csrfToken) || sessionStorage.getItem('ch_csrf_token');
            if (csrfToken) {
                options.headers['X-CSRF-Token'] = csrfToken;
            }
        }

        if (data) {
            if (method === 'GET') {
                const params = new URLSearchParams(data).toString();
                url += `?${params}`;
            } else if (data instanceof FormData) {
                options.body = data;
            } else {
                options.headers['Content-Type'] = 'application/json';
                options.body = JSON.stringify(data);
            }
        }

        try {
            const response = await fetch(url, options);
            const result = await response.json();
            return result;
        } catch (error) {
            console.error('API Network Error:', error);
            // Lanzamos el error para que App.js lo capture en su try/catch offline
            throw error;
        }
    },

    login(username, password, remember = false) {
        return this.request('auth', 'POST', { action: 'login', username, password, remember });
    },

    logout() {
        return this.request('auth', 'POST', { action: 'logout' });
    },

    checkSession(token = null) {
        return this.request('auth', 'POST', { action: 'check', token });
    },

    clockIn(latitude = null, longitude = null) {
        return this.request('clock', 'POST', { action: 'clock_in', latitude, longitude });
    },

    clockOut(reason = '', latitude = null, longitude = null) {
        return this.request('clock', 'POST', { action: 'clock_out', reason, latitude, longitude });
    },

    getHistory(startDate = null, endDate = null) {
        const params = { action: 'history' };
        if (startDate) params.start_date = startDate;
        if (endDate) params.end_date = endDate;
        return this.request('clock', 'GET', params);
    },

    getStatus() {
        return this.request('clock', 'GET', { action: 'status' });
    },

    webauthnRegisterOptions() {
        return this.request('auth', 'POST', { action: 'webauthn_register_options' });
    },

    webauthnRegisterVerify(attestationObject, clientDataJSON) {
        return this.request('auth', 'POST', { action: 'webauthn_register_verify', attestationObject, clientDataJSON });
    },

    webauthnLoginOptions(username) {
        return this.request('auth', 'POST', { action: 'webauthn_login_options', username });
    },

    webauthnLoginVerify(id, clientDataJSON, authenticatorData, signature) {
        return this.request('auth', 'POST', { action: 'webauthn_login_verify', id, clientDataJSON, authenticatorData, signature });
    }
};
