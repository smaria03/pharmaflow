<?php

declare(strict_types=1);

// Screen 8: Catalog and stock (M7, S3). Out of stock first, then Low, then the rest; a count on top.

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\MedicationService;

$user = Auth::requireRole(Role::Admin);
$service = new MedicationService();

render('admin/medications', [
    'title'        => 'Catalog and stock',
    'user'         => $user,
    'medications'  => $service->catalog($user),
    'warningCount' => $service->warningCount($user),
]);
