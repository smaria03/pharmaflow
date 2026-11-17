<?php

declare(strict_types=1);

// Screen 5: Order detail (ward). Minimal read-only view for M1; M5 adds sent/pending, timeline, polling.

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\AccessDeniedException;
use PharmaFlow\Auth;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\OrderService;

$user = Auth::requireRole(Role::Nurse);
$id = parse_id($_GET['id'] ?? null);

try {
    $order = $id === null ? null : (new OrderService())->findForWard($user, $id);
} catch (AccessDeniedException) {
    Auth::forbidden($user);
}

if ($order === null) {
    http_response_code(404);
    render('error', [
        'title'   => 'Order not found',
        'user'    => $user,
        'heading' => $id === null ? 'Order not found' : "Order #$id not found",
        'message' => "Check the number, or go back to your ward's orders.",
    ]);
    exit;
}

render('ward/order', ['title' => 'Order ' . $order->number(), 'user' => $user, 'order' => $order]);
