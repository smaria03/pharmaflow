<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/**
 * F1/F3: a ward's infusion pumps as reported by MedAsset (E1) and the message nurses see
 * (INTEGRATION_SPEC section 6). Counts come from the listed pumps.
 */
final class WardPumps
{
    /** @param list<Equipment> $pumps */
    private function __construct(
        public readonly PumpState $state,
        public readonly string $wardName,
        public readonly array $pumps,
    ) {
    }

    /** @param list<Equipment> $pumps the ward's pumps from MedAsset, possibly none */
    public static function fromEquipment(string $wardName, array $pumps): self
    {
        $available = count(array_filter($pumps, static fn (Equipment $e): bool => $e->available));
        $state = match (true) {
            $pumps === []   => PumpState::NotRegistered,
            $available > 0  => PumpState::Available,
            default         => PumpState::NoneAvailable,
        };
        return new self($state, $wardName, $pumps);
    }

    /** MedAsset does not know the ward (404 unknown_department): "no equipment registered", not an error. */
    public static function notRegistered(string $wardName): self
    {
        return new self(PumpState::NotRegistered, $wardName, []);
    }

    /** MedAsset could not answer: the neutral message. */
    public static function unknown(string $wardName): self
    {
        return new self(PumpState::Unknown, $wardName, []);
    }

    public function availableCount(): int
    {
        return count(array_filter($this->pumps, static fn (Equipment $e): bool => $e->available));
    }

    public function unavailableCount(): int
    {
        return count($this->pumps) - $this->availableCount();
    }

    public function message(): string
    {
        $n = $this->availableCount();
        return match ($this->state) {
            PumpState::Available     => '✓ ' . $n . ($n === 1 ? ' infusion pump' : ' infusion pumps') . " available in {$this->wardName}",
            PumpState::NoneAvailable => "⚠ No infusion pump available in {$this->wardName} ({$this->unavailableCount()} unavailable)",
            PumpState::NotRegistered => "No infusion pumps registered in {$this->wardName}",
            PumpState::Unknown       => 'Equipment status unavailable right now',
        };
    }
}
