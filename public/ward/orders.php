<?php

declare(strict_types=1);

// Screen 4: My ward's orders (M5). With ?fragment=1 (poll.js) only the list is returned,
// with its version in the X-Fragment-Version header.

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\OrderService;

$user = Auth::requireRole(Role::Nurse);
$orders = (new OrderService())->wardOrders($user);
$listHtml = partial('ward-order-list', ['orders' => $orders]);
$version = fragment_version($listHtml);

if (Auth::isPoll()) {
    header('Content-Type: text/html; charset=utf-8');   // Cache-Control: set by Auth::requireRole
    header('X-Fragment-Version: ' . $version);
    echo $listHtml;
    exit;
}

render('ward/orders', ['title' => "My ward's orders", 'user' => $user, 'listHtml' => $listHtml, 'version' => $version]);
