<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/**
 * What an order event records (order_events.kind, ADR-018). Usually a status change; Stop preparing (S2b) also
 * writes the status it returns to, so it needs its own kind to be shown as "Stopped preparing".
 */
enum OrderEventKind: string
{
    case Status = 'status';
    case StopPreparing = 'stop_preparing';
}
