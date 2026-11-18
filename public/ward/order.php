<?php

declare(strict_types=1);

// Screen 5: Order detail (ward), read-only (M5). With ?fragment=1 (poll.js) only the detail
// (status, items, timeline) is returned, with its version in the X-Fragment-Version header.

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

$detailHtml = partial('ward-order-detail', ['order' => $order]);
$version = fragment_version($detailHtml);

if (Auth::isPoll()) {
    header('Content-Type: text/html; charset=utf-8');   // Cache-Control: set by Auth::requireRole
    header('X-Fragment-Version: ' . $version);
    echo $detailHtml;
    exit;
}

render('ward/order', [
    'title'      => 'Order ' . $order->number(),
    'user'       => $user,
    'order'      => $order,
    'detailHtml' => $detailHtml,
    'version'    => $version,
]);
