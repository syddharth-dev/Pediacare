<?php

declare(strict_types=1);

use Pediacare\Repositories\AuditRepository;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\MedicalRecordRepository;
use Pediacare\Services\MedicalRecordService;
use Pediacare\Support\AuditLogger;
use Pediacare\Support\Permissions;
use Pediacare\Validation\MedicalRecordValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MedicalRecordWorkflowTest extends TestCase
{
    private PDO $pdo;
    private ChildRepository $children;
    private MedicalRecordRepository $records;
    private AuditRepository $audit;
    private MedicalRecordService $service;
    private bool $active = false;
    private array $child;
    private array $events = [];

    protected function setUp(): void
    {
        $this->pdo = $this->createMock(PDO::class);
        $this->pdo->method('inTransaction')->willReturnCallback(fn (): bool => $this->active);
        $this->pdo->method('beginTransaction')->willReturnCallback(function (): bool {
            $this->events[] = 'begin';
            $this->active = true;

            return true;
        });
        $this->pdo->method('commit')->willReturnCallback(function (): bool {
            $this->events[] = 'commit';
            $this->active = false;

            return true;
        });
        $this->pdo->method('rollBack')->willReturnCallback(function (): bool {
            $this->events[] = 'rollback';
            $this->active = false;

            return true;
        });
        $this->children = $this->createMock(ChildRepository::class);
        $this->child = ['id' => 9, 'date_of_birth' => '2025-01-01', 'archived_at' => null];
        $this->children->method('lockById')->willReturnCallback(fn (int $id): ?array => $id === 9 ? $this->child : null);
        $this->records = $this->createMock(MedicalRecordRepository::class);
        $this->audit = $this->createMock(AuditRepository::class);
        $this->service = new MedicalRecordService($this->pdo, $this->children, $this->records,
            new MedicalRecordValidator(), new AuditLogger($this->audit));
    }

    public function test_AC18_creating_an_allergy_writes_an_audit_entry_inside_the_transaction(): void
    {
        $this->records->expects(self::once())->method('insert')->willReturnCallback(function (string $type, int $childId, array $data, int $actor): int {
            self::assertTrue($this->active);
            self::assertSame(['allergies', 9, 7], [$type, $childId, $actor]);
            self::assertSame('FAKE peanuts', $data['allergen']);
            $this->events[] = 'insert';

            return 31;
        });
        $this->audit->expects(self::once())->method('insert')->willReturnCallback(
            function (int $user, string $action, string $entity, int $id, string $changes): void {
                self::assertTrue($this->active);
                self::assertSame([7, 'CREATE', 'allergies', 31], [$user, $action, $entity, $id]);
                self::assertStringContainsString('FAKE peanuts', $changes);
                $this->events[] = 'audit';
            }
        );
        $id = $this->service->create('allergies', '9', ['allergen' => ' FAKE peanuts ', 'allergy_type' => 'FOOD',
            'severity' => 'SEVERE', 'reaction' => 'FAKE hives', 'noted_on' => '2025-06-01'], 7, new DateTimeImmutable('2026-01-01'));
        self::assertSame(31, $id);
        self::assertSame(['begin', 'insert', 'audit', 'commit'], $this->events);
    }

    public function test_AC18_update_audits_only_changed_fields(): void
    {
        $this->records->method('lock')->willReturn(['id' => 4, 'child_id' => 9, 'archived_at' => null,
            'name' => 'FAKE asthma', 'diagnosed_on' => null, 'status' => 'ACTIVE', 'notes' => null, 'recorded_by' => 2]);
        $this->records->expects(self::once())->method('update')->with('conditions', 4, self::anything());
        $this->audit->expects(self::once())->method('insert')->willReturnCallback(
            static function (int $user, string $action, string $entity, int $id, string $changes): void {
                self::assertSame([7, 'UPDATE', 'conditions', 4], [$user, $action, $entity, $id]);
                self::assertSame(['before' => ['status' => 'ACTIVE'], 'after' => ['status' => 'RESOLVED']],
                    json_decode($changes, true));
            }
        );
        $this->service->update('conditions', '9', '4', ['name' => 'FAKE asthma', 'status' => 'RESOLVED',
            'diagnosed_on' => '', 'notes' => ''], 7);
        self::assertSame(['begin', 'commit'], $this->events);
    }

    public function test_AC18_archive_sets_archived_at_and_audits_archive(): void
    {
        $this->records->method('lock')->willReturn(['id' => 5, 'child_id' => 9, 'archived_at' => null]);
        $this->records->expects(self::once())->method('archive')->with('medications', 5, '2026-02-03 04:05:06');
        $this->audit->expects(self::once())->method('insert')->with(7, 'ARCHIVE', 'medications', 5,
            '{"before":{"archived_at":null},"after":{"archived_at":"2026-02-03 04:05:06"}}', null);
        $this->service->archive('medications', '9', '5', 7, new DateTimeImmutable('2026-02-03 04:05:06'));
    }

    public function test_AC18_audit_failure_rolls_back_the_change(): void
    {
        $this->records->method('insert')->willReturn(31);
        $this->audit->method('insert')->willThrowException(new RuntimeException('FAKE audit failure'));
        try {
            $this->service->create('conditions', '9', ['name' => 'FAKE cough', 'status' => 'ACTIVE'], 7);
            self::fail('Expected the audit failure.');
        } catch (RuntimeException $error) {
            self::assertSame('FAKE audit failure', $error->getMessage());
        }
        self::assertSame(['begin', 'rollback'], $this->events);
    }

    public function test_AC18_entries_of_another_child_or_archived_entries_are_not_found(): void
    {
        $this->records->method('lock')->willReturnOnConsecutiveCalls(
            ['id' => 5, 'child_id' => 10, 'archived_at' => null],
            ['id' => 5, 'child_id' => 9, 'archived_at' => '2026-01-01 00:00:00']
        );
        $this->records->expects(self::never())->method('archive');
        foreach ([1, 2] as $attempt) {
            try {
                $this->service->archive('medications', '9', '5', 7);
                self::fail('Expected not found.');
            } catch (OutOfBoundsException) {
                self::assertSame('rollback', end($this->events), (string) $attempt);
            }
        }
    }

    public function test_AC18_archived_child_and_dates_before_birth_are_rejected(): void
    {
        $this->records->expects(self::never())->method('insert');
        try {
            $this->service->create('medications', '9', ['medicine' => 'FAKE syrup', 'dose' => '5 mL',
                'frequency' => 'Twice a day', 'start_date' => '2024-12-31'], 7);
            self::fail('Expected a date error.');
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString('date of birth', $error->getMessage());
        }
        $this->child['archived_at'] = '2026-01-01 00:00:00';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Restore this child record');
        $this->service->create('conditions', '9', ['name' => 'FAKE cough', 'status' => 'ACTIVE'], 7);
    }

    public function test_AC18_unknown_type_is_not_found_and_never_reaches_sql(): void
    {
        $this->records->expects(self::never())->method(self::anything());
        $this->expectException(OutOfBoundsException::class);
        $this->service->create('users; DROP TABLE children', '9', [], 7);
    }

    #[DataProvider('invalidInputs')]
    public function test_AC18_invalid_input_is_rejected_before_saving(string $type, array $input, string $message): void
    {
        $this->records->expects(self::never())->method('insert');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $this->service->create($type, '9', $input, 7, new DateTimeImmutable('2026-01-01'));
    }

    public static function invalidInputs(): array
    {
        return [
            'missing allergen' => ['allergies', ['allergen' => ' ', 'allergy_type' => 'FOOD', 'severity' => 'MILD'], 'Enter Allergen'],
            'bad severity' => ['allergies', ['allergen' => 'FAKE', 'allergy_type' => 'FOOD', 'severity' => 'DEADLY'], 'severity'],
            'future noted date' => ['allergies', ['allergen' => 'FAKE', 'allergy_type' => 'FOOD', 'severity' => 'MILD',
                'noted_on' => '2026-01-02'], 'on or before today'],
            'bad status' => ['conditions', ['name' => 'FAKE', 'status' => 'MAYBE'], 'status'],
            'end before start' => ['medications', ['medicine' => 'FAKE', 'dose' => '1', 'frequency' => 'Daily',
                'start_date' => '2025-05-02', 'end_date' => '2025-05-01'], 'End date'],
            'array text' => ['conditions', ['name' => ['FAKE'], 'status' => 'ACTIVE'], 'valid text'],
        ];
    }

    public function test_AC19_viewer_cannot_read_or_manage_medical_records_and_bhw_can_only_read(): void
    {
        self::assertFalse(Permissions::allows('VIEWER', 'medical.read'));
        self::assertFalse(Permissions::allows('VIEWER', 'medical.manage'));
        self::assertTrue(Permissions::allows('BHW', 'medical.read'));
        self::assertFalse(Permissions::allows('BHW', 'medical.manage'));
    }
}
