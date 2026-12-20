<?php

declare(strict_types=1);

use Pediacare\Repositories\ReferralRepository;
use Pediacare\Services\ReferralReportService;
use Pediacare\Support\ReportOutput;
use Pediacare\Validation\ReferralFilterValidator;
use PHPUnit\Framework\TestCase;

final class ReferralReportTest extends TestCase
{
    private const ROW = ['id' => 1, 'child_id' => 9, 'visit_date' => '2026-12-01', 'reason' => '=FAKE cough', 'referred_to' => 'FAKE Hospital',
        'referred_by' => 'FAKE Doctor', 'record_no' => 'PC-2026-00009', 'archived_at' => null, 'purok_name' => 'FAKE Purok',
        'child_name' => 'FAKE Child'];

    public function test_AC22_only_admin_staff_and_doctor_can_open_the_referral_list(): void
    {
        $repository = $this->createMock(ReferralRepository::class);
        $repository->method('count')->willReturn(0);
        $repository->method('page')->willReturn([]);
        $service = new ReferralReportService($repository, new ReferralFilterValidator());
        foreach (['ADMIN', 'STAFF', 'DOCTOR'] as $role) {
            self::assertSame(0, $service->list([], $role)['total'], $role);
        }
        foreach (['BHW', 'VIEWER', ''] as $role) {
            try {
                $service->list([], $role);
                self::fail('Expected denial for ' . $role);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_AC22_filters_are_validated_and_passed_to_the_query(): void
    {
        $validator = new ReferralFilterValidator();
        self::assertSame(['from' => '2026-01-01', 'to' => '2026-01-31', 'include_archived' => '1', 'purok_id' => '3',
            'referred_to' => '50% off_', 'page' => '1'], $validator->validate(['from' => '2026-01-01', 'to' => '2026-01-31',
            'include_archived' => '1', 'purok_id' => '3', 'referred_to' => ' 50% off_ ']));
        foreach ([['from' => '2026-02-01', 'to' => '2026-01-01'], ['purok_id' => 'x'], ['referred_to' => str_repeat('a', 101)],
            ['referred_to' => ['FAKE']], ['page' => '0'], ['include_archived' => '2']] as $input) {
            try {
                $validator->validate($input);
                self::fail('Expected rejection: ' . json_encode($input));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_AC22_AC13_csv_has_the_same_rows_as_the_screen_and_neutralises_formulas(): void
    {
        $repository = $this->createMock(ReferralRepository::class);
        $repository->method('count')->willReturn(30);
        $repository->expects(self::once())->method('page')->with(self::anything(), 30, 0)->willReturn(array_fill(0, 30, self::ROW));
        $results = (new ReferralReportService($repository, new ReferralFilterValidator()))->list([], 'STAFF', true);
        $response = ReportOutput::csv('referrals', $results);
        $lines = array_values(array_filter(explode("\r\n", $response->body)));
        self::assertCount(31, $lines);
        self::assertSame(['Visit date', 'Record number', 'Child', 'Purok or sitio', 'Referred to', 'Reason', 'Referred by', 'Archived'],
            str_getcsv($lines[0], ',', '"', ''));
        self::assertSame(['2026-12-01', 'PC-2026-00009', 'FAKE Child', 'FAKE Purok', 'FAKE Hospital', "'=FAKE cough", 'FAKE Doctor', 'No'],
            str_getcsv($lines[1], ',', '"', ''));
        self::assertSame('attachment; filename="pediacare-referrals.csv"', $response->headers['Content-Disposition']);
    }
}
