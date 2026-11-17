<?php

declare(strict_types=1);

// Screen 7: Order detail (pharmacy). Minimal read-only view for M2's "Go to order #";
// M3 adds the shipment form, S2 "Start preparing", M4 "Close order".

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\QueueService;

$user = Auth::requireRole(Role::Pharmacist);
$raw = $_GET['id'] ?? null;
$id = parse_id(is_string($raw) ? trim($raw) : $raw);
$order = $id === null ? null : (new QueueService())->findOrder($user, $id);

if ($order === null) {
    http_response_code(404);
    render('error', [
        'title'   => 'Order not found',
        'user'    => $user,
        'heading' => $id === null ? 'Order not found' : "Order #$id not found",
        'message' => 'Check the number, or go back to the queue.',
    ]);
    exit;
}

render('pharmacy/order', ['title' => 'Order ' . $order->number(), 'user' => $user, 'order' => $order]);
