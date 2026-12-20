<?php

declare(strict_types=1);

namespace Pediacare\Services;

use DateTimeImmutable;
use Pediacare\Domain\Growth\UnderweightAlert;
use Pediacare\Repositories\AppointmentRepository;
use Pediacare\Repositories\DoctorHomeRepository;
use Pediacare\Repositories\WorkspaceRepository;
use Pediacare\Support\Permissions;

/** Spec 003 §3.1: live analytics and attention lists for the workspace page, filtered by role. */
final class WorkspaceService
{
    public const ATTENTION_LIMIT = 3;
    public const APPOINTMENT_LIMIT = 4;

    /**
     * Weight-for-age statuses already saved by Classifier::weightForAge (WHO bands, plan.md §6.3), in the
     * order they are drawn. '' means the child has no measurement yet. No new thresholds are defined here.
     */
    public const GROWTH_SEGMENTS = [
        'Normal' => 'Normal weight',
        'High weight-for-age' => 'High weight-for-age',
        'Underweight' => 'Underweight',
        'Severely underweight' => 'Severely underweight',
        '' => 'Not yet measured',
    ];

    public const APPOINTMENT_STATUSES = [
        'SCHEDULED' => 'Waiting', 'COMPLETED' => 'Seen', 'NO_SHOW' => 'No-show', 'CANCELLED' => 'Cancelled',
    ];

    public function __construct(
        private readonly WorkspaceRepository $workspace,
        private readonly DoctorHomeRepository $home,
        private readonly AppointmentRepository $appointments,
        private readonly ImmunizationService $immunizations
    ) {
    }

    /** @return array<string, mixed> */
    public function summary(string $role, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $today = $now->format('Y-m-d');
        $monthStart = $now->format('Y-m-01');
        $canReadChildren = Permissions::allows($role, 'children.read');
        $canSeeTotals = $canReadChildren || Permissions::allows($role, 'reports.aggregate');
        $summary = [
            'greeting' => $this->greeting((int) $now->format('G')),
            'date' => $now->format('l, j F Y'),
            'canOpenRecords' => $canReadChildren,
            'children' => null, 'growth' => null, 'measuredThisMonth' => null, 'vaccines' => null,
            'appointmentsToday' => null, 'underweight' => [], 'appointments' => [], 'appointmentsTotal' => 0,
        ];

        if ($canSeeTotals) {
            $total = $this->workspace->activeChildren();
            $summary['children'] = ['total' => $total, 'newThisMonth' => $this->workspace->registeredSince($monthStart)];
            $counts = $this->workspace->latestWeightForAge();
            $segments = [];
            foreach (self::GROWTH_SEGMENTS as $status => $label) {
                $segments[] = ['key' => $status === '' ? 'none' : strtolower(str_replace(' ', '-', $status)),
                    'label' => $label, 'count' => $counts[$status] ?? 0];
            }
            $summary['growth'] = ['total' => array_sum($counts), 'segments' => $segments];
            $summary['measuredThisMonth'] = $this->workspace->measurementsSince($monthStart);
        }
        if ($canReadChildren) {
            $summary['vaccines'] = ['overdue' => (int) $this->immunizations->defaulters([], $now)['total'],
                'total' => $summary['children']['total']];
            foreach ($this->home->underweightChildren(self::ATTENTION_LIMIT) as $row) {
                $row['alert'] = UnderweightAlert::fromMeasurement($row);
                $summary['underweight'][] = $row;
            }
        }
        if (Permissions::allows($role, 'appointments.read')) {
            $byStatus = $this->workspace->appointmentsByStatusOn($today);
            $statuses = [];
            foreach (self::APPOINTMENT_STATUSES as $status => $label) {
                $statuses[] = ['key' => strtolower($status), 'label' => $label, 'count' => $byStatus[$status] ?? 0];
            }
            $summary['appointmentsToday'] = ['total' => array_sum($byStatus), 'statuses' => $statuses];
            $filters = ['date' => $today, 'doctor_id' => '', 'status' => 'SCHEDULED'];
            $summary['appointmentsTotal'] = $byStatus['SCHEDULED'] ?? 0;
            $summary['appointments'] = $this->appointments->page($filters, self::APPOINTMENT_LIMIT, 0);
        }

        return $summary;
    }

    private function greeting(int $hour): string
    {
        return $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    }
}
