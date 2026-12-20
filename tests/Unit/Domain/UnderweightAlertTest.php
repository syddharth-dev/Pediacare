<?php

declare(strict_types=1);

use Pediacare\Domain\Growth\UnderweightAlert;
use PHPUnit\Framework\TestCase;

final class UnderweightAlertTest extends TestCase
{
    public function test_AC21_underweight_and_severely_underweight_latest_measurements_raise_an_alert(): void
    {
        $alert = UnderweightAlert::fromMeasurement(['wfa_status' => 'Underweight', 'wfa_z' => '-2.40', 'measured_at' => '2026-12-01']);
        self::assertNotNull($alert);
        self::assertSame(['Underweight', '-2.40', '2026-12-01', false], [$alert->status, $alert->zScore, $alert->measuredAt, $alert->severe]);
        self::assertSame('Underweight — weight-for-age z-score -2.40, measured 2026-12-01.', $alert->message());
        $severe = UnderweightAlert::fromMeasurement(['wfa_status' => 'Severely underweight', 'wfa_z' => '-3.5', 'measured_at' => '2026-12-02']);
        self::assertTrue($severe?->severe);
        self::assertSame('-3.50', $severe?->zScore);
    }

    public function test_AC21_no_alert_without_an_underweight_weight_for_age_status(): void
    {
        self::assertNull(UnderweightAlert::fromMeasurement(null));
        foreach (['Normal', 'High weight-for-age', null] as $status) {
            self::assertNull(UnderweightAlert::fromMeasurement(['wfa_status' => $status, 'wfa_z' => '-1.0', 'measured_at' => '2026-12-01']));
        }
        // Stunting or wasting alone is not underweight; those stay on the malnutrition list.
        self::assertNull(UnderweightAlert::fromMeasurement(['wfa_status' => 'Normal', 'hfa_status' => 'Stunted', 'wfh_status' => 'Wasted',
            'wfa_z' => '-1.9', 'measured_at' => '2026-12-01']));
    }
}
