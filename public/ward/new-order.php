<?php

declare(strict_types=1);

// Screen 3: New order (M1, S1). F1: pump-dependent lines show the ward's infusion pumps from MedAsset (ADR-019).

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\EquipmentService;
use PharmaFlow\Service\OrderService;
use PharmaFlow\ValidationException;

$user = Auth::requireRole(Role::Nurse);
$orders = new OrderService();

$quantities = [];   // medication id => quantity as typed
$isUrgent = false;
$urgentReason = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // Same id check as OrderService::submit, so a tampered key is never redrawn as a real line.
    $items = $_POST['items'] ?? [];
    foreach (is_array($items) ? $items : [] as $key => $quantity) {
        $id = parse_id($key);
        if ($id !== null && is_string($quantity)) {
            $quantities[$id] = $quantity;
        }
    }
    $isUrgent = ($_POST['is_urgent'] ?? '') === '1';
    $urgentReason = is_string($_POST['urgent_reason'] ?? null) ? $_POST['urgent_reason'] : '';
    try {
        $orderId = $orders->submit($user, $quantities, $isUrgent, $urgentReason);
        flash('success', "Order #$orderId submitted.");
        redirect("/ward/order.php?id=$orderId");
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }
}

render('ward/new-order', [
    'title'        => 'New order',
    'user'         => $user,
    'pumps'        => (new EquipmentService())->wardPumps($user),   // at most 3 s; never blocks the order
    'catalog'      => $orders->catalog(array_keys($quantities)),
    'quantities'   => $quantities,
    'isUrgent'     => $isUrgent,
    'urgentReason' => $urgentReason,
    'errors'       => $errors,
]);
