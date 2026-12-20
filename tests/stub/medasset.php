<?php

declare(strict_types=1);

// Stub of MedAsset's E1 GET /api/v1/equipment (docs/INTEGRATION_SPEC.md section 5) for tests T1–T4.
// E2 POST /api/v1/fault-reports (F4) is in medasset-faults.php.
// Run: PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8090 tests/stub/medasset.php   (Playwright starts it itself)
// The answer depends only on the department, so every scenario is reachable with a seeded nurse:
//   ICU   200, 2 pumps available (the documented example)      ONC   200, 2 pumps, both unavailable
//   CARD  200 but not JSON                                      IM    404 unknown_department
//   PED   200, no equipment                                     SURG  500
//   SLOW  answers after 5 s (no PharmaFlow ward has this code, so e2e pages are never slowed down; only the
//         client test asks for it)                                other 404 unknown_department
// Never deployed: tests/ is not uploaded to FEUP and is denied by its .htaccess.

const STUB_KEY = 'stub-key-for-tests-0123456789abcdef';

function stub_json(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function stub_error(int $status, string $code): void
{
    stub_json($status, ['error' => ['code' => $code, 'message' => "Stub: $code"]]);
}

function stub_pump(string $code, string $department, string $location, bool $available): array
{
    return ['code' => $code, 'name' => 'Infusion Pump', 'type' => 'infusion_pump',
            'department' => $department, 'location' => $location, 'available' => $available];
}

function stub_list(string $code, string $name, array $equipment): void
{
    $available = count(array_filter($equipment, static fn (array $e): bool => $e['available']));
    stub_json(200, [
        'department' => ['code' => $code, 'name' => $name],
        'type'       => 'infusion_pump',
        'counts'     => ['total' => count($equipment), 'available' => $available, 'unavailable' => count($equipment) - $available],
        'equipment'  => $equipment,
    ]);
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/api/v1/fault-reports') {
    require __DIR__ . '/medasset-faults.php';
    stub_fault_report();
    return;
}
if ($path !== '/api/v1/equipment') {
    stub_error(404, 'not_found');
    return;
}
if (($_SERVER['HTTP_X_API_KEY'] ?? '') !== STUB_KEY) {
    stub_error(401, 'unauthorized');
    return;
}
$department = $_GET['department'] ?? '';
if (!is_string($department) || $department === '') {
    stub_error(400, 'invalid_parameter');
    return;
}

switch ($department) {
    case 'ICU':
        stub_list('ICU', 'Intensive Care Unit', [
            stub_pump('EQ-0001', 'ICU', 'ICU Room 3', true),
            stub_pump('EQ-0007', 'ICU', 'ICU Room 2', true),
        ]);
        break;
    case 'ONC':
        stub_list('ONC', 'Oncology', [
            stub_pump('EQ-0002', 'ONC', 'Oncology Room 1', false),
            stub_pump('EQ-0005', 'ONC', 'Oncology Room 4', false),
        ]);
        break;
    case 'PED':
        stub_list('PED', 'Pediatrics', []);
        break;
    case 'CARD':
        header('Content-Type: application/json');
        echo '{"department": ';
        break;
    case 'SURG':
        stub_error(500, 'internal_error');
        break;
    case 'SLOW':
        sleep(5);
        stub_list('SLOW', 'Slow department', []);
        break;
    default:
        stub_error(404, 'unknown_department');
}
