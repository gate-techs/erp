<?php

namespace Modules\Inventory\Support;

use DomainException;

/**
 * What the stock of one item in one warehouse cost: quantities with their amounts, oldest first.
 *
 * With the average method the layers are merged into one, so every unit costs the same. With
 * first-in-first-out they stay apart, and the oldest leaves first.
 */
class CostLayers
{
    public const AVERAGE = 'average';
    public const FIFO = 'fifo';
    public const METHODS = [self::AVERAGE, self::FIFO];

    private const NOTHING = 0.00005;

    /** @param array<int, array{0: float, 1: float}> $layers */
    public function __construct(
        private array $layers,
        private readonly string $method
    ) {
        $this->merge();
    }

    //------------------------------------------
    public function quantity(): float
    {
        return round(array_sum(array_column($this->layers, 0)), 4);
    }

    //------------------------------------------
    public function amount(): float
    {
        return round(array_sum(array_column($this->layers, 1)), 4);
    }

    //------------------------------------------
    /** Average cost of a unit, or null when there is no stock. */
    public function unitCost(): ?float
    {
        return $this->quantity() > 0 ? round($this->amount() / $this->quantity(), 4) : null;
    }

    //------------------------------------------
    public function receive(float $quantity, float $amount): void
    {
        $this->layers[] = [round($quantity, 4), round($amount, 4)];
        $this->merge();
    }

    //------------------------------------------
    /** Takes a quantity out and returns what it cost. */
    public function issue(float $quantity): float
    {
        if ($quantity > $this->quantity() + self::NOTHING) {
            throw new DomainException('The quantity is more than the stock.');
        }

        $left = $quantity;
        $cost = 0.0;

        while ($left > self::NOTHING && $this->layers) {
            [$layerQuantity, $layerAmount] = $this->layers[0];

            if ($left >= $layerQuantity - self::NOTHING) {
                // The whole layer leaves with all its amount, so no fraction stays behind
                $cost += $layerAmount;
                $left -= $layerQuantity;
                array_shift($this->layers);

                continue;
            }

            $part = round($layerAmount * $left / $layerQuantity, 3);
            $this->layers[0] = [round($layerQuantity - $left, 4), round($layerAmount - $part, 4)];
            $cost += $part;
            $left = 0;
        }

        return round($cost, 4);
    }

    //------------------------------------------
    /** @return array<int, array{0: float, 1: float}> */
    public function toArray(): array
    {
        return $this->layers;
    }

    //------------------------------------------
    private function merge(): void
    {
        if ($this->method === self::AVERAGE && count($this->layers) > 1) {
            $this->layers = [[$this->quantity(), $this->amount()]];
        }
    }
}
