<?php

declare(strict_types=1);

namespace Pediacare\Domain\Growth;

use Pediacare\Domain\Enums\NutritionStatus;

/**
 * Spec 002 §4.4: flags a child whose latest measurement is classified underweight.
 * Uses the saved WHO weight-for-age classification only (plan 001 §6.3: Underweight is
 * z < −2, Severely underweight z < −3, WHO Child Growth Standards). No new cut-offs are defined here.
 */
final class UnderweightAlert
{
    private function __construct(
        public readonly string $status,
        public readonly ?string $zScore,
        public readonly string $measuredAt,
        public readonly bool $severe
    ) {
    }

    /** @param array<string, mixed>|null $measurement a saved measurement row (wfa_status, wfa_z, measured_at) */
    public static function fromMeasurement(?array $measurement): ?self
    {
        $status = $measurement['wfa_status'] ?? null;
        if (!in_array($status, [NutritionStatus::UNDERWEIGHT->value, NutritionStatus::SEVERELY_UNDERWEIGHT->value], true)) {
            return null;
        }
        $z = $measurement['wfa_z'] ?? null;

        return new self($status, $z === null ? null : number_format((float) $z, 2, '.', ''),
            (string) $measurement['measured_at'], $status === NutritionStatus::SEVERELY_UNDERWEIGHT->value);
    }

    public function message(): string
    {
        return $this->status . ' — weight-for-age z-score ' . ($this->zScore ?? 'not available')
            . ', measured ' . $this->measuredAt . '.';
    }
}
