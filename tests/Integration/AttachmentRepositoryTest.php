<?php

declare(strict_types=1);

use Pediacare\Core\Database;
use Pediacare\Repositories\AttachmentRepository;
use Pediacare\Repositories\AuditRepository;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\MigrationRepository;
use Pediacare\Repositories\PurokRepository;
use Pediacare\Repositories\UserRepository;
use Pediacare\Services\AttachmentService;
use Pediacare\Services\MigrationService;
use Pediacare\Support\AttachmentStorage;
use Pediacare\Support\AuditLogger;
use Pediacare\Validation\AttachmentValidator;
use Pediacare\Validation\ChildValidator;
use PHPUnit\Framework\TestCase;

final class AttachmentRepositoryTest extends TestCase
{
    private PDO $pdo;
    private int $actor;
    private int $child;
    private string $directory;
    private AttachmentService $service;

    protected function setUp(): void
    {
        $path = getenv('PEDIACARE_TEST_CONFIG') ?: dirname(__DIR__, 2) . '/config/config.local.php';
        if (!is_file($path)) {
            self::markTestSkipped('Configure pediacare_test to run MySQL integration tests.');
        }
        $config = (require $path)['database'];
        self::assertSame('pediacare_test', $config['test_name']);
        self::assertNotSame($config['name'], $config['test_name']);
        $config['name'] = $config['test_name'];
        $this->pdo = Database::connect($config);
        (new MigrationService(new MigrationRepository($this->pdo)))->run(dirname(__DIR__, 2) . '/database/migrations');
        $prefix = 'FAKE' . strtoupper(bin2hex(random_bytes(4)));
        $this->pdo->beginTransaction();
        $users = new UserRepository($this->pdo);
        $users->insert('FAKE Attachment Staff', $prefix . '@example.invalid', 'FAKE_UNUSED_HASH', 'STAFF');
        $this->actor = (int) $users->findByEmail($prefix . '@example.invalid')['id'];
        (new PurokRepository($this->pdo))->insert($prefix . ' Purok');
        $input = require dirname(__DIR__) . '/Fixtures/child.php';
        $input['purok_id'] = (string) $this->pdo->lastInsertId();
        $input['date_of_birth'] = '2025-01-01';
        $data = (new ChildValidator())->validate($input, new DateTimeImmutable('2026-10-11'), false);
        $this->child = (new ChildRepository($this->pdo))->insert($data + [
            'record_no' => 'PC-2095-' . str_pad((string) $this->actor, 5, '0', STR_PAD_LEFT), 'created_by' => $this->actor]);
        $this->pdo->commit();
        $this->directory = sys_get_temp_dir() . '/pediacare-attachment-it-' . bin2hex(random_bytes(6));
        $this->service = new AttachmentService($this->pdo, new ChildRepository($this->pdo), new AttachmentRepository($this->pdo),
            new AttachmentStorage($this->directory . '/store', static fn (string $from, string $to): bool => rename($from, $to)),
            new AttachmentValidator(static fn (string $file): bool => is_file($file)), new AuditLogger(new AuditRepository($this->pdo)));
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            foreach ([...(glob($this->directory . '/store/*') ?: []), ...(glob($this->directory . '/*') ?: [])] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            foreach ([$this->directory . '/store', $this->directory] as $folder) {
                if (is_dir($folder)) {
                    rmdir($folder);
                }
            }
        }
        if (!isset($this->pdo) || !isset($this->actor)) {
            return;
        }
        foreach (['DELETE FROM attachments WHERE uploaded_by = :id', 'DELETE FROM audit_logs WHERE user_id = :id',
            'DELETE FROM children WHERE created_by = :id', 'DELETE FROM users WHERE id = :id'] as $sql) {
            $this->pdo->prepare($sql)->execute(['id' => $this->actor]);
        }
    }

    public function test_AC18_AC20_upload_download_and_archive_with_audit(): void
    {
        mkdir($this->directory, 0700);
        $bytes = "%PDF-1.4\nFAKE lab result\n%%EOF\n";
        file_put_contents($this->directory . '/upload', $bytes);
        $id = $this->service->upload((string) $this->child, ['title' => 'FAKE lab result', 'document_date' => '2025-02-01'],
            ['name' => 'lab.pdf', 'tmp_name' => $this->directory . '/upload', 'size' => strlen($bytes), 'error' => UPLOAD_ERR_OK],
            $this->actor);

        self::assertSame(['FAKE lab result'], array_column($this->service->forChild($this->child), 'title'));
        self::assertSame($bytes, $this->service->download((string) $this->child, (string) $id)['bytes']);
        $this->service->archive((string) $this->child, (string) $id, $this->actor);
        self::assertSame([], $this->service->forChild($this->child));
        try {
            $this->service->download((string) $this->child, (string) $id);
            self::fail('Archived attachments are not downloadable.');
        } catch (OutOfBoundsException) {
        }
        self::assertCount(1, glob($this->directory . '/store/*'), 'Archiving keeps the stored file.');

        $statement = $this->pdo->prepare('SELECT action FROM audit_logs WHERE user_id = :id AND entity = \'attachments\' ORDER BY id');
        $statement->execute(['id' => $this->actor]);
        self::assertSame(['CREATE', 'ARCHIVE'], $statement->fetchAll(PDO::FETCH_COLUMN));
    }
}
