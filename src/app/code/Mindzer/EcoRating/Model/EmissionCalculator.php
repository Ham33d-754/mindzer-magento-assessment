<?php
declare(strict_types=1);

namespace Mindzer\EcoRating\Model;

/**
 * Confidence score (0..1) for a CO2 estimate.
 *
 * The previous implementation ran a 250,000-sample Monte Carlo simulation (500,000 log/sqrt/cos calls
 * plus sorting a 250,000-element array) for every product AND every variant on every category page view.
 *
 * Its result does not depend on the inputs: the spread (p95 - p5) / co2 of co2 * N(1, 0.18) * N(1, 0.07)
 * is scale-free, so $co2 cancels out, and the seed only changes sampling noise. It always returned
 * about 0.93 (measured 0.931..0.933 across seeds), which equals the closed-form value below.
 * The same value is now computed once, in constant time, with identical eco ratings.
 */
class EmissionCalculator
{
    public const MATERIAL_UNCERTAINTY = 0.18;
    public const WEIGHT_UNCERTAINTY = 0.07;
    public const CONFIDENCE_BAND = 0.25;

    /** z-score of the 95th percentile of a standard normal distribution. */
    private const Z_95 = 1.6448536269514722;

    private ?float $confidence = null;

    public function calculate(float $co2): float
    {
        if ($co2 <= 0.0) {
            // The old code returned 1.0 here (spread defined as 0).
            return 1.0;
        }

        return $this->confidence ??= $this->computeConfidence();
    }

    private function computeConfidence(): float
    {
        // Standard deviation of the product of two independent normals with mean 1:
        // Var(XY) = sx^2 + sy^2 + sx^2 * sy^2
        $sx = self::MATERIAL_UNCERTAINTY;
        $sy = self::WEIGHT_UNCERTAINTY;
        $stdDev = sqrt($sx ** 2 + $sy ** 2 + ($sx * $sy) ** 2);

        // Relative 5th-95th percentile spread.
        $spread = 2 * self::Z_95 * $stdDev;

        return max(0.0, min(1.0, 1.0 - ($spread - 2 * self::CONFIDENCE_BAND) / 2));
    }
}
