<?php
/**
 * Shared helpers for every JSON endpoint in api/.
 *
 * An endpoint never prints HTML or redirects. It answers with JSON and an
 * HTTP status code:
 *   200 OK, 201 Created, 401 not signed in, 403 wrong role or not yours,
 *   404 not found, 405 wrong method, 409 conflict (room clash, duplicate),
 *   419 bad CSRF token, 422 validation failed (with an errors object),
 *   429 too many attempts.
 */

function api_json($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function api_error(string $message, int $status, array $errors = []): void
{
    api_json($errors ? ['message' => $message, 'errors' => $errors] : ['message' => $message], $status);
}

function api_method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function api_allow(string ...$methods): void
{
    if (!in_array(api_method(), $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        api_error('Method not allowed.', 405);
    }
}

function api_require_role(string ...$roles): void
{
    if (!current_user()) {
        api_error('Sign in first.', 401);
    }
    if ($roles && !has_role(...$roles)) {
        api_error('Your role cannot do this.', 403);
    }
}

/** POST, PUT and DELETE must send the session's CSRF token in X-CSRF-Token. */
function api_verify_csrf(): void
{
    if (api_method() === 'GET') {
        return;
    }
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        api_error('Session expired. Reload the page and try again.', 419);
    }
}

/** The JSON request body as an array (PHP only fills $_POST for forms). */
function api_body(): array
{
    static $body = null;
    if ($body === null) {
        $body = json_decode(file_get_contents('php://input'), true);
        $body = is_array($body) ? $body : [];
    }
    return $body;
}

/** Shortcut for an endpoint: method check, role check, CSRF check. */
function api_start(array $methods, array $roles = []): void
{
    api_allow(...$methods);
    api_require_role(...$roles);
    api_verify_csrf();
}
