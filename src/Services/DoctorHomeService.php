<?php

declare(strict_types=1);

namespace Pediacare\Services;

use DateTimeImmutable;
use Pediacare\Domain\Growth\UnderweightAlert;
use Pediacare\Repositories\DoctorHomeRepository;

/** Spec 002 §4.1 / plan §4.4. */
final class DoctorHomeService
{
    public const UNDERWEIGHT_LIMIT = 25;
    public const REFERRAL_LIMIT = 10;

    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly DoctorHomeRepository $home
    ) {
    }

    public function forDoctor(int $doctorId, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        $underweight = [];
        foreach ($this->home->underweightChildren(self::UNDERWEIGHT_LIMIT) as $row) {
            $row['alert'] = UnderweightAlert::fromMeasurement($row);
            $underweight[] = $row;
        }

        return [
            'today' => $today->format('Y-m-d'),
            'appointments' => $this->appointments->scheduledForDoctorOn($doctorId, $today),
            'underweight' => $underweight,
            'referrals' => $this->home->referralsBy($doctorId, self::REFERRAL_LIMIT),
        ];
    }
}
