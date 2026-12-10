/* ==========================================================================
   EventHub · fetch() wrapper for the REST API          owner: Irtesham Hossain

   Every page calls the API through Api.get/post/put/del. For each request it:
     1. turns the body object into JSON (a FormData upload is sent as it is)
     2. adds the CSRF token header to POST, PUT and DELETE
     3. reads the JSON answer and throws an Error when the status is not 2xx
        (error.status = HTTP code, error.errors = messages per field)
   The base URL and token come from <body data-base-url data-csrf>.
   ========================================================================== */
const Api = (function () {
    async function request(method, path, body) {
        const options = { method: method, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' };
        if (body instanceof FormData) {
            options.body = body;            // file upload: the browser sets the multipart header itself
        } else if (body !== undefined) {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        }
        if (method !== 'GET') {
            options.headers['X-CSRF-Token'] = document.body.dataset.csrf;
        }
        const response = await fetch(document.body.dataset.baseUrl + '/' + path, options);
        let data = null;
        try { data = await response.json(); } catch (e) { data = null; }
        if (!response.ok) {
            const error = new Error((data && data.message) || 'Request failed (' + response.status + ').');
            error.status = response.status;
            error.errors = (data && data.errors) || {};
            error.data = data;
            throw error;
        }
        return data;
    }
    return {
        get: (path) => request('GET', path),
        post: (path, body) => request('POST', path, body || {}),
        put: (path, body) => request('PUT', path, body || {}),
        del: (path) => request('DELETE', path),
        upload: (path, formData) => request('POST', path, formData)
    };
})();
