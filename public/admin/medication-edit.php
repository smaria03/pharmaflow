<?php

declare(strict_types=1);

// Screen 9: Add medication (no id) or edit one (?id=) (M7). Once a medication is used, name, strength
// and form are shown disabled; disabled fields are not posted, and the service keeps the stored values.
// The edit form carries the version of the values it showed; if another admin saved meanwhile, nothing is
// saved and the form shows the fresh values (ADR-014).

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\CatalogFilter;
use PharmaFlow\Model\Medication;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\MedicationService;
use PharmaFlow\StaleMedicationException;
use PharmaFlow\ValidationException;

$user = Auth::requireRole(Role::Admin);
$service = new MedicationService();
// The catalog as the admin left it (S4): rebuilt from the untrusted ?list=, so it is always the catalog page
$back = CatalogFilter::listPathFrom($_GET['list'] ?? '');
$list = (string) parse_url($back, PHP_URL_QUERY);

$isEdit = array_key_exists('id', $_GET);
$id = $isEdit ? parse_id($_GET['id']) : null;
$medication = $id === null ? null : $service->find($user, $id);

if ($isEdit && $medication === null) {
    http_response_code(404);
    render('error', [
        'title'   => 'Medication not found',
        'user'    => $user,
        'heading' => 'Medication not found',
        'message' => 'Check the link, or go back to the catalog.',
    ]);
    exit;
}

/** A posted text field: null when it was not posted (a disabled field), '' when it is not a string. */
$posted = static fn (string $field): ?string => array_key_exists($field, $_POST)
    ? (is_string($_POST[$field]) ? $_POST[$field] : '')
    : null;

/** The form's values as stored (or empty for a new medication). */
$stored = static fn (?Medication $m): array => [
    'name'      => $m?->name ?? '',
    'strength'  => $m?->strength ?? '',
    'form'      => $m?->form ?? '',
    'min_stock' => $m !== null ? (string) $m->minStock : '',
    'is_active' => $m?->isActive ?? true,
];
$values = $stored($medication);
$errors = [];
$changedMessage = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = $posted('name');
    $strength = $posted('strength');
    $form = $posted('form');
    $minStock = $posted('min_stock') ?? '';
    $isActive = ($_POST['is_active'] ?? '') === '1';
    try {
        if ($medication === null) {
            $service->create($user, $name ?? '', $strength ?? '', $form ?? '', $minStock);
            flash('success', 'Medication added.');
        } else {
            $service->update($user, $medication->id, $name, $strength, $form, $minStock, $isActive, $posted('version') ?? '');
            flash('success', 'Medication saved.');
        }
        redirect($back);
    } catch (ValidationException $e) {
        $errors = $e->errors();
        $values = [
            'name'      => $name ?? $values['name'],
            'strength'  => $strength ?? $values['strength'],
            'form'      => $form ?? $values['form'],
            'min_stock' => $minStock,
            'is_active' => $isActive,
        ];
    } catch (StaleMedicationException $e) {
        // Fresh values replace what was typed: the administrator must check them again.
        $changedMessage = $e->getMessage();
        $medication = $service->find($user, $medication->id) ?? throw new LogicException('Medication disappeared.');
        $values = $stored($medication);
    }
}

render('admin/medication-edit', [
    'title'      => $medication === null ? 'Add medication' : 'Edit medication',
    'user'       => $user,
    'medication' => $medication,
    'isUsed'     => $medication !== null && $service->isUsed($user, $medication->id),
    'values'     => $values,
    'errors'     => $errors,
    'changedMessage' => $changedMessage,
    'back'       => $back,
    'list'       => $list,
]);
