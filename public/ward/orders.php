<?php

declare(strict_types=1);

// Screen 4: My ward's orders (M5, S6). With ?fragment=1 (poll.js) only the list is returned, with its version
// in the X-Fragment-Version header. The status group and "Urgent only" are GET parameters; poll.js polls the
// page's own URL, so every refresh keeps them.

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\WardOrderFilter;
use PharmaFlow\Service\EquipmentService;
use PharmaFlow\Service\OrderService;

$user = Auth::requireRole(Role::Nurse);
$filter = WardOrderFilter::fromQuery($_GET);

// The URL always says exactly what is shown (as S4/S5): invalid values redirect (303) to the canonical address.
// "fragment" is poll.js's own parameter: redirecting a poll would silently stop the refresh, so it is ignored.
$current = $_GET;
unset($current['fragment']);
$canonical = $filter->params();
ksort($current);
ksort($canonical);
if ($current !== $canonical && !Auth::isPoll()) {
    redirect($filter->listPath());
}

$orders = (new OrderService())->wardOrders($user, $filter);
$listHtml = partial('ward-order-list', ['orders' => $orders, 'filtered' => $filter->isFiltered()]);
$version = fragment_version($listHtml);

if (Auth::isPoll()) {
    header('Content-Type: text/html; charset=utf-8');   // Cache-Control: set by Auth::requireRole
    header('X-Fragment-Version: ' . $version);
    echo $listHtml;
    exit;
}

render('ward/orders', [
    'title'    => "My ward's orders",
    'user'     => $user,
    'listHtml' => $listHtml,
    'version'  => $version,
    'filter'   => $filter,
    // F3 (ADR-019): only on a full page load, never in the 4-second poll above
    'pumps'    => (new EquipmentService())->wardPumps($user),
]);
