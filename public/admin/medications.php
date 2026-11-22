<?php

declare(strict_types=1);

// Screen 8: Catalog and stock (M7, S3, S4). Out of stock first, then Low, then the rest; a count on top
// for the whole catalog. Search, stock filter and page are GET parameters, so reload, Back and bookmarks work.

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\CatalogFilter;
use PharmaFlow\Model\Page;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\MedicationService;

$user = Auth::requireRole(Role::Admin);
$filter = CatalogFilter::fromQuery($_GET);
$result = (new MedicationService())->catalogPage($user, $filter, Page::parse($_GET['page'] ?? null));

// The URL always says exactly what is shown: an invalid or out-of-range page, "status=all", spaces around the
// search or unknown parameters redirect (303) to the canonical address (S4, approved 22 Nov 2026).
$canonical = $filter->params($result->page->number);
$current = $_GET;
ksort($canonical);
ksort($current);
if ($current !== $canonical) {
    redirect($filter->listPath($result->page->number));
}

render('admin/medications', [
    'title'        => 'Catalog and stock',
    'user'         => $user,
    'filter'       => $filter,
    'page'         => $result->page,
    'warningCount' => $result->warningCount,
]);
