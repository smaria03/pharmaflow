<?php

declare(strict_types=1);

// Screen 6: Pharmacy queue (M2). With ?fragment=1 (poll.js) only the list is returned,
// with its version in the X-Fragment-Version header.

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\QueueService;

$user = Auth::requireRole(Role::Pharmacist);
$entries = (new QueueService())->queue($user);
$listHtml = partial('queue-list', ['entries' => $entries]);
$version = fragment_version($listHtml);

if (Auth::isPoll()) {
    header('Content-Type: text/html; charset=utf-8');   // Cache-Control: set by Auth::requireRole
    header('X-Fragment-Version: ' . $version);
    echo $listHtml;
    exit;
}

render('pharmacy/queue', ['title' => 'Queue', 'user' => $user, 'listHtml' => $listHtml, 'version' => $version]);
