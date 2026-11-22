<?php

declare(strict_types=1);

// Screen 10: Record stock change + history (M8). A delivery adds the quantity received; a correction
// stores the difference between the counted quantity and the stock. The correction form carries the
// stock it displayed: if the stock changed meanwhile, nothing is saved and the admin recounts (ADR-010).

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\CatalogFilter;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\StockService;
use PharmaFlow\ValidationException;

$user = Auth::requireRole(Role::Admin);
$service = new StockService();
$id = parse_id($_GET['medication_id'] ?? null);
$medication = $id === null ? null : $service->find($user, $id);

if ($medication === null) {
    http_response_code(404);
    render('error', [
        'title'   => 'Medication not found',
        'user'    => $user,
        'heading' => 'Medication not found',
        'message' => 'Check the link, or go back to the catalog.',
    ]);
    exit;
}

// The catalog as the admin left it (S4), kept across the stock page's own redirects
$back = CatalogFilter::listPathFrom($_GET['list'] ?? '');
$list = (string) parse_url($back, PHP_URL_QUERY);

$field = static fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
$quantity = '';     // as typed, kept after an error
$counted = '';
$reason = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $self = path_with_query('/admin/stock.php', ['medication_id' => $medication->id, 'list' => $list]);
    try {
        if ($action === 'delivery') {
            $quantity = $field('quantity');
            $stock = $service->recordDelivery($user, $medication->id, $quantity);
            flash('success', 'Delivery of ' . (int) $quantity . " recorded. Stock is now $stock.");
            redirect($self);
        }
        if ($action === 'correction') {
            [$counted, $reason, $shownStock] = [$field('counted'), $field('reason'), $field('shown_stock')];
            $difference = $service->recordCorrection($user, $medication->id, $counted, $reason, $shownStock);
            $signed = ($difference > 0 ? '+' : '') . $difference;
            flash('success', "Correction of $signed recorded. Stock is now " . (int) $counted . '.');
            redirect($self);
        }
    } catch (ValidationException $e) {
        $errors = $e->errors();
        $medication = $service->find($user, $medication->id) ?? $medication;   // fresh stock level
        if ($action === 'correction' && (string) $medication->currentStock !== $shownStock) {
            $counted = '';   // counted against an old level: the admin must recount (ADR-010)
        }
    }
}

render('admin/stock', [
    'title'      => 'Stock: ' . $medication->displayName(),
    'user'       => $user,
    'medication' => $medication,
    'history'    => $service->history($user, $medication->id),
    'quantity'   => $quantity,
    'counted'    => $counted,
    'reason'     => $reason,
    'errors'     => $errors,
    'back'       => $back,
    'list'       => $list,
]);
