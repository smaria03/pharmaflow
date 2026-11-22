<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/**
 * Order status and its allowed transitions (SPEC section 6).
 * Values are the strings stored in orders.status and order_events.status.
 */
enum OrderStatus: string
{
    case Submitted = 'submitted';
    case InPreparation = 'in_preparation';
    case PartiallySent = 'partially_sent';
    case Sent = 'sent';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Submitted     => 'Submitted',
            self::InPreparation => 'In preparation',
            self::PartiallySent => 'Partially sent',
            self::Sent          => 'Sent',
            self::Closed        => 'Closed – not fully supplied',
            self::Cancelled     => 'Cancelled',
        };
    }

    /** Statuses shown in the pharmacy queue. */
    public static function open(): array
    {
        return [self::Submitted, self::InPreparation, self::PartiallySent];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    public function isFinal(): bool
    {
        return !$this->isOpen();
    }

    /** S2: from submitted, or from partially_sent to prepare the rest. */
    public function canStartPreparing(): bool
    {
        return $this === self::Submitted || $this === self::PartiallySent;
    }

    /** M3, S2: a shipment is confirmed only from In preparation: Start preparing first (a gate, ADR-018). */
    public function canShip(): bool
    {
        return $this === self::InPreparation;
    }

    /** S2b: any pharmacist can stop preparing an order that is In preparation. */
    public function canStopPreparing(): bool
    {
        return $this === self::InPreparation;
    }

    /** S2b: back to where the order was before Start preparing. */
    public static function afterStopPreparing(bool $hasShipments): self
    {
        return $hasShipments ? self::PartiallySent : self::Submitted;
    }

    /** M4: the pharmacist can close any open order, with a reason. */
    public function canClose(): bool
    {
        return $this->isOpen();
    }

    /** C1: the nurse can cancel only before the pharmacy started. */
    public function canCancel(): bool
    {
        return $this === self::Submitted;
    }

    /** Status after a confirmed shipment: everything sent, or something still pending. */
    public static function afterShipment(bool $allSent): self
    {
        return $allSent ? self::Sent : self::PartiallySent;
    }

    /**
     * Whether an action may move an order from this status to $next.
     * A further shipment of a partially sent order goes through In preparation again (S2 is a gate).
     */
    public function canTransitionTo(self $next): bool
    {
        return match ($next) {
            self::InPreparation => $this->canStartPreparing(),
            self::Sent          => $this->canShip(),
            self::PartiallySent => $this->canShip() || $this->canStopPreparing(),
            self::Closed        => $this->canClose(),
            self::Cancelled     => $this->canCancel(),
            self::Submitted     => $this->canStopPreparing(),
        };
    }
}
