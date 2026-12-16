<?php

declare(strict_types=1);

// REST API v1 entry point (A3, docs/INTEGRATION_SPEC.md section 4–5, ADR-019). Every /api/v1/... request comes
// here (public/api/v1/.htaccess on Apache; the PHP dev server falls back to this file). Same role as a page:
// authenticate, read input, call ONE service method, send JSON. No session, no HTML.

const PHARMAFLOW_API = true;
require __DIR__ . '/../../../src/bootstrap.php';

use PharmaFlow\Api\ApiKey;
use PharmaFlow\Api\JsonResponse;
use PharmaFlow\Service\EquipmentDemandService;
use PharmaFlow\UnknownDepartmentException;
use PharmaFlow\ValidationException;

/** Resource name => the one method it allows. */
const API_ROUTES = ['equipment-demand' => 'GET'];

// 1. Authentication first: nothing about the API is revealed without a valid key.
$givenKey = $_SERVER['HTTP_X_API_KEY'] ?? null;
$client = ApiKey::client(is_string($givenKey) ? $givenKey : null, config('api.inbound_keys'));
if ($client === null) {
    JsonResponse::error(401, 'unauthorized', 'Missing or invalid X-API-Key header.');
    exit;
}

// 2. Route: the last path segment after /api/v1/.
$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$resource = is_string($path) && preg_match('#/api/v1/(?:index\.php/)?([a-z0-9-]+)/?$#', $path, $m) === 1 ? $m[1] : '';
if (!isset(API_ROUTES[$resource])) {
    JsonResponse::error(404, 'not_found', 'Unknown API resource.');
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== API_ROUTES[$resource]) {
    JsonResponse::error(405, 'method_not_allowed', 'Use ' . API_ROUTES[$resource] . '.', ['Allow' => API_ROUTES[$resource]]);
    exit;
}

// 3. E3 GET /equipment-demand?type=...&department=...
try {
    $demand = (new EquipmentDemandService())->demand($_GET['type'] ?? null, $_GET['department'] ?? null);
    JsonResponse::send(200, $demand->toArray());
} catch (ValidationException $e) {
    JsonResponse::error(400, 'invalid_parameter', implode(' ', $e->errors()));
} catch (UnknownDepartmentException) {
    JsonResponse::error(404, 'unknown_department', 'No PharmaFlow ward has this department code.');
}
