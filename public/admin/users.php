<?php

declare(strict_types=1);

// Screen 11: User accounts (M6, S5). Active accounts first, then by username; inactive ones last, labelled.
// Search, role, ward, status and page are GET parameters, so reload, Back and bookmarks work.

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Page;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\UserFilter;
use PharmaFlow\Service\UserService;

$user = Auth::requireRole(Role::Admin);
$result = (new UserService())->accountsPage($user, UserFilter::fromQuery($_GET), Page::parse($_GET['page'] ?? null));
$filter = $result->filter;   // an unknown ward already counts as All

// The URL always says exactly what is shown; anything else redirects (303) to the canonical address (S5).
$canonical = $filter->params($result->page->number);
$current = $_GET;
ksort($canonical);
ksort($current);
if ($current !== $canonical) {
    redirect($filter->listPath($result->page->number));
}

render('admin/users', [
    'title'  => 'User accounts',
    'user'   => $user,
    'filter' => $filter,
    'page'   => $result->page,
    'wards'  => $result->wards,
]);
