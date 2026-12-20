<?php

declare(strict_types=1);

// F4: Report a fault on an available pump of the nurse's ward to MedAsset (INTEGRATION_SPEC E2 v1.1, ADR-020).
// GET shows the device and the form; POST sends the report. After it is sent: back to Ward equipment with
// "Fault reported to MedAsset (work order #N)". On any error the form comes back with the description as typed.

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\FaultReportRules;
use PharmaFlow\Service\FaultReportService;
use PharmaFlow\ValidationException;

$user = Auth::requireRole(Role::Nurse);
$code = is_string($_GET['equipment'] ?? null) ? $_GET['equipment'] : '';

if (!FaultReportRules::isEquipmentCode($code)) {
    http_response_code(404);
    render('error', [
        'title'   => 'Device not found',
        'user'    => $user,
        'heading' => 'Device not found',
        'message' => "Go back to My ward's orders and choose a device under Ward equipment.",
    ]);
    exit;
}

$service = new FaultReportService();
$device = null;
$description = '';   // as typed, kept after every error
$errors = [];
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($isPost) {
    csrf_check();
    $description = is_string($_POST['description'] ?? null) ? $_POST['description'] : '';
    try {
        flash('success', $service->report($user, $code, $description)->confirmation());
        redirect('/ward/orders.php#ward-equipment');
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }
} else {
    try {
        $device = $service->device($user, $code);
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }
}

render('ward/report-fault', [
    'title'       => 'Report a fault',
    'user'        => $user,
    'code'        => $code,
    'device'      => $device,
    'description' => $description,
    'errors'      => $errors,
    // after a POST the nurse always gets her text back; on GET only for a device she may report
    'showForm'    => $isPost || $device !== null,
]);
