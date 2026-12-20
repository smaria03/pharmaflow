<?php

declare(strict_types=1);

// Stub of MedAsset's E2 POST /api/v1/fault-reports (INTEGRATION_SPEC section 5, v1.1) for F4. Loaded by medasset.php.
// Real checks, in MedAsset's order: key (401), Content-Type (415), size (413), Idempotency-Key and JSON (400),
// fields (422 with a list of field names), replay (same key + same body → 200 Idempotent-Replayed; other body → 409).
// Then by equipment code: EQ-0001, EQ-0002, EQ-0005 → 201; EQ-0007 → 409 equipment_unavailable; others → 404.
// Markers in the description, only for tests (a nurse never types them):
//   [stub:503] always 503 · [stub:flaky] 503 on a key's first attempt, then normal · [stub:slow] 5 s, then normal
//   [stub:202] 202 without a body (not in the contract: "unconfirmed") · [stub:403] 403 forbidden · [stub:404] 404 unknown_equipment · [stub:415] 415
//   [stub:422-department] / [stub:422-description] 422 with that field (as if MedAsset counted differently)
// State (reports by key, every attempt) is a JSON file per port, shared by the PHP_CLI_SERVER_WORKERS (flock).

const STUB_MAX_BODY = 16384;
const STUB_DEVICES = ['EQ-0001' => 'ICU', 'EQ-0002' => 'ONC', 'EQ-0005' => 'ONC', 'EQ-0007' => 'ICU'];

function stub_state_file(): string
{
    return sys_get_temp_dir() . '/pharmaflow-medasset-stub-' . (int) $_SERVER['SERVER_PORT'] . '.json';
}

/** Runs $change on the state under an exclusive lock and returns what it returns. */
function stub_with_state(callable $change): mixed
{
    $handle = fopen(stub_state_file(), 'c+');
    flock($handle, LOCK_EX);
    $state = json_decode((string) stream_get_contents($handle), true) ?: ['next_id' => 10, 'reports' => [], 'attempts' => []];
    $result = $change($state);
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    flock($handle, LOCK_UN);
    fclose($handle);
    return $result;
}

function stub_fault_error(int $status, string $code, array $fields = []): void
{
    $error = ['code' => $code, 'message' => "Stub: $code"] + ($fields === [] ? [] : ['fields' => $fields]);
    stub_json($status, ['error' => $error]);
}

function stub_fault_report(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        stub_fault_error(405, 'method_not_allowed');
        return;
    }
    $raw = (string) file_get_contents('php://input');
    $key = (string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '');
    $json = json_decode($raw, true);
    $description = is_array($json) && is_string($json['description'] ?? null) ? $json['description'] : '';
    $code = is_array($json) && is_string($json['equipment_code'] ?? null) ? $json['equipment_code'] : '';
    $by = is_array($json) ? ($json['reported_by'] ?? null) : null;
    $attempt = stub_with_state(static function (array &$state) use ($key, $code, $by): int {
        $state['attempts'][] = ['key' => $key, 'equipment_code' => $code, 'reported_by' => $by,
                                'content_type' => $_SERVER['CONTENT_TYPE'] ?? '', 'at' => microtime(true)];
        return count(array_filter($state['attempts'], static fn (array $a): bool => $a['key'] === $key));
    });

    // every request is recorded (tests count retries), then answered in MedAsset's order
    if (($_SERVER['HTTP_X_API_KEY'] ?? '') !== STUB_KEY) {
        stub_fault_error(401, 'unauthorized');
        return;
    }
    $type = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($type !== 'application/json' || str_contains($description, '[stub:415]')) {
        stub_fault_error(415, 'unsupported_media_type');
        return;
    }
    if (strlen($raw) > STUB_MAX_BODY) {
        stub_fault_error(413, 'payload_too_large');
        return;
    }
    $uuid = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';
    if (!preg_match($uuid, $key) || !is_array($json) || !is_string($json['equipment_code'] ?? null)
        || !is_string($json['description'] ?? null) || !is_array($by)) {
        stub_fault_error(400, 'invalid_parameter');
        return;
    }

    $fields = [];
    $length = mb_strlen(trim($description));
    if ($length < 10 || $length > 1000) {
        $fields[] = 'description';
    }
    foreach (['username', 'role', 'department'] as $name) {
        if (!is_string($by[$name] ?? null) || $by[$name] === '') {
            $fields[] = "reported_by.$name";
        }
    }
    if (str_contains($description, '[stub:422-department]')) {
        $fields[] = 'reported_by.department';
    }
    if (str_contains($description, '[stub:422-description]')) {
        $fields[] = 'description';
    }
    if (($json['source'] ?? null) !== 'pharmaflow') {
        $fields[] = 'source';
    }
    if ($fields !== []) {
        stub_fault_error(422, 'validation_failed', array_values(array_unique($fields)));
        return;
    }

    $hash = hash('sha256', $raw);
    $earlier = stub_with_state(static fn (array &$state): ?array => $state['reports'][$key] ?? null);
    if ($earlier !== null) {
        if ($earlier['hash'] !== $hash) {
            stub_fault_error(409, 'idempotency_key_reused');
            return;
        }
        header('Idempotent-Replayed: true');
        stub_json(200, $earlier['body']);
        return;
    }

    if (str_contains($description, '[stub:503]') || (str_contains($description, '[stub:flaky]') && $attempt === 1)) {
        stub_fault_error(503, 'internal_error');
        return;
    }
    if (str_contains($description, '[stub:202]')) {
        http_response_code(202);
        return;
    }
    if (str_contains($description, '[stub:slow]')) {
        sleep(5);
    }
    if (str_contains($description, '[stub:403]')) {
        stub_fault_error(403, 'forbidden');
        return;
    }
    if (!isset(STUB_DEVICES[$code]) || str_contains($description, '[stub:404]')) {
        stub_fault_error(404, 'unknown_equipment');
        return;
    }
    if ($code === 'EQ-0007') {
        stub_fault_error(409, 'equipment_unavailable');
        return;
    }

    $body = stub_with_state(static function (array &$state) use ($key, $hash, $code): array {
        $id = ++$state['next_id'];
        $body = ['fault_report_id' => $id, 'work_order_id' => $id, 'work_order_state' => 'open',
                 'created_at' => date(DATE_ATOM),
                 'equipment' => ['code' => $code, 'name' => 'Infusion Pump', 'department' => STUB_DEVICES[$code]]];
        $state['reports'][$key] = ['hash' => $hash, 'body' => $body];
        return $body;
    });
    stub_json(201, $body);
}
