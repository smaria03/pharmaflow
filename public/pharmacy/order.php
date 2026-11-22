<?php

declare(strict_types=1);

// Screen 7: Order detail (pharmacy). Any order by number (M2); on open orders: Start preparing (S2),
// Confirm shipment (M3, M4) and Close order (M4). Every action carries the order's version (SPEC
// section 6). With ?fragment=1&known=<version> (poll.js) only the status banner is returned (M3).
// Confirm shipment only from In preparation (S2 is a gate); Stop preparing returns an order to the queue (S2b).

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\OrderStatus;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\QueueService;
use PharmaFlow\Service\ShipmentService;
use PharmaFlow\StaleOrderException;
use PharmaFlow\ValidationException;

$user = Auth::requireRole(Role::Pharmacist);
$raw = $_GET['id'] ?? null;
$id = parse_id(is_string($raw) ? trim($raw) : $raw);

$toSend = [];       // order item id => quantity as typed (kept after a validation error)
$reason = '';
$errors = [];
$changedMessage = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id !== null) {
    csrf_check();
    $version = is_string($_POST['version'] ?? null) ? $_POST['version'] : '';
    $action = $_POST['action'] ?? '';
    $service = new ShipmentService();
    try {
        if ($action === 'start_preparing') {
            $service->startPreparing($user, $id, $version);
            flash('success', "Order #$id is in preparation.");
            redirect("/pharmacy/order.php?id=$id");
        }
        if ($action === 'stop_preparing') {   // S2b
            $service->stopPreparing($user, $id, $version);
            flash('success', "Order #$id is no longer in preparation.");
            redirect("/pharmacy/order.php?id=$id");
        }
        if ($action === 'confirm') {
            $posted = $_POST['to_send'] ?? [];
            foreach (is_array($posted) ? $posted : [] as $itemId => $quantity) {
                if (parse_id($itemId) !== null && is_string($quantity)) {
                    $toSend[(int) $itemId] = $quantity;
                }
            }
            $order = $service->confirm($user, $id, $toSend, $version);
            flash('success', $order->status === OrderStatus::Sent
                ? "Order #$id sent."
                : "Order #$id partially sent: {$order->pendingNote()}.");
            redirect('/pharmacy/queue.php');   // done with this order for now (UX review #28)
        }
        if ($action === 'close') {
            $reason = is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '';
            $service->close($user, $id, $reason, $version);
            flash('success', "Order #$id closed.");
            redirect('/pharmacy/queue.php');   // UX review #28
        }
    } catch (ValidationException $e) {
        $errors = $e->errors();
    } catch (StaleOrderException $e) {
        // Fresh values replace what was typed: the pharmacist must check them again.
        $changedMessage = $e->getMessage();
        $toSend = [];
        $reason = '';
    }
}

$order = $id === null ? null : (new QueueService())->findOrder($user, $id);

if ($order === null) {
    http_response_code(404);
    render('pharmacy/not-found', [
        'title'   => 'Order not found',
        'user'    => $user,
        'heading' => $id === null ? 'Order not found' : "Order #$id not found",
        'value'   => $id === null ? '' : (string) $id,
    ]);
    exit;
}

if (Auth::isPoll()) {
    $known = is_string($_GET['known'] ?? null) ? $_GET['known'] : '';
    $banner = partial('order-banner', ['order' => $order, 'changed' => !hash_equals($order->version(), $known)]);
    header('Content-Type: text/html; charset=utf-8');   // Cache-Control: set by Auth::requireRole
    header('X-Fragment-Version: ' . fragment_version($banner));
    echo $banner;
    exit;
}

$banner = partial('order-banner', ['order' => $order, 'changed' => false]);
render('pharmacy/order', [
    'title'          => 'Order ' . $order->number(),
    'user'           => $user,
    'order'          => $order,
    'toSend'         => $toSend,
    'reason'         => $reason,
    'errors'         => $errors,
    'changedMessage' => $changedMessage,
    'bannerHtml'     => $banner,
    'bannerVersion'  => fragment_version($banner),
    'pollUrl'        => url('/pharmacy/order.php?' . http_build_query(['id' => $order->id, 'known' => $order->version()])),
]);
