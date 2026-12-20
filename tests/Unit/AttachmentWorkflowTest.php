<?php

declare(strict_types=1);

use Pediacare\Controllers\AttachmentController;
use Pediacare\Core\Csrf;
use Pediacare\Core\Flash;
use Pediacare\Core\Request;
use Pediacare\Core\Session;
use Pediacare\Core\View;
use Pediacare\Repositories\AttachmentRepository;
use Pediacare\Repositories\AuditRepository;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\LoginAttemptRepository;
use Pediacare\Repositories\PurokRepository;
use Pediacare\Repositories\RecordCounterRepository;
use Pediacare\Repositories\UserRepository;
use Pediacare\Services\AttachmentService;
use Pediacare\Services\AuthService;
use Pediacare\Services\ChildService;
use Pediacare\Support\AttachmentStorage;
use Pediacare\Support\AuditLogger;
use Pediacare\Support\Permissions;
use Pediacare\Support\RecordNumberGenerator;
use Pediacare\Validation\AttachmentValidator;
use Pediacare\Validation\ChildValidator;
use PHPUnit\Framework\TestCase;

final class AttachmentWorkflowTest extends TestCase
{
    private const PNG = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x06\x00\x00\x00\x1f\x15\xc4\x89"
        . "\x00\x00\x00\rIDATx\x9cc\xf8\xff\xff?\x00\x05\xfe\x02\xfe\xa7\x35\x81\x84\x00\x00\x00\x00IEND\xaeB`\x82";
    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    private string $directory;
    private string $storageDirectory;
    private PDO $pdo;
    private ChildRepository $children;
    private AttachmentRepository $attachments;
    private AuditRepository $audit;
    private bool $active = false;
    private array $events = [];
    private array $child = ['id' => 9, 'date_of_birth' => '2025-01-01', 'archived_at' => null];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pediacare-attachment-test-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
        $this->storageDirectory = $this->directory . '/storage';
        $this->pdo = $this->createMock(PDO::class);
        $this->pdo->method('inTransaction')->willReturnCallback(fn (): bool => $this->active);
        $this->pdo->method('beginTransaction')->willReturnCallback(function (): bool {
            $this->events[] = 'begin';
            return $this->active = true;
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
        $this->children->method('lockById')->willReturnCallback(fn (int $id): ?array => $id === 9 ? $this->child : null);
        $this->attachments = $this->createMock(AttachmentRepository::class);
        $this->audit = $this->createMock(AuditRepository::class);
    }

    protected function tearDown(): void
    {
        foreach ([$this->storageDirectory, $this->directory] as $folder) {
            foreach (glob($folder . '/*') ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_dir($folder)) {
                rmdir($folder);
            }
        }
    }

    public function test_AC20_validator_accepts_pdf_jpg_png_by_content_and_keeps_a_safe_name(): void
    {
        $validator = $this->validator();
        $png = $validator->validate(['title' => ' FAKE x-ray '], $this->upload(self::PNG, '../../FAKE"scan.png'));
        self::assertSame(['FAKE x-ray', null, 'image/png', 'FAKEscan.png'],
            [$png['title'], $png['document_date'], $png['mime_type'], $png['original_name']]);
        $pdf = $validator->validate(['title' => 'FAKE lab', 'document_date' => '2025-05-05'], $this->upload(self::PDF, 'renamed.png'),
            new DateTimeImmutable('2026-01-01'));
        self::assertSame('application/pdf', $pdf['mime_type'], 'Type comes from content, not from the file name.');
    }

    public function test_AC20_validator_rejects_other_types_large_empty_missing_and_non_uploaded_files(): void
    {
        $cases = [
            'html disguised as pdf' => [$this->upload('<html><script>alert(1)</script></html>', 'FAKE.pdf'), 'PDF, JPG or PNG'],
            'php file' => [$this->upload("<?php echo 'FAKE';", 'FAKE.png'), 'PDF, JPG or PNG'],
            'too large' => [$this->upload(self::PDF . str_repeat('0', AttachmentValidator::MAX_BYTES), 'big.pdf'), 'larger than 5 MB'],
            'php size limit' => [['name' => 'a.pdf', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_INI_SIZE], 'larger than 5 MB'],
            'empty' => [$this->upload('', 'empty.pdf'), 'empty'],
            'no file' => [['name' => '', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_NO_FILE], 'Choose a file'],
            'multiple files' => [['name' => ['a.pdf'], 'tmp_name' => ['x'], 'size' => [1], 'error' => [0]], 'Choose one file'],
            'missing' => [null, 'Choose one file'],
        ];
        foreach ($cases as $name => [$file, $message]) {
            try {
                $this->validator()->validate(['title' => 'FAKE'], $file);
                self::fail('Expected rejection: ' . $name);
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString($message, $error->getMessage(), $name);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        (new AttachmentValidator(static fn (string $path): bool => false))->validate(['title' => 'FAKE'], $this->upload(self::PDF, 'a.pdf'));
    }

    public function test_AC18_upload_stores_the_file_and_audits_inside_the_transaction(): void
    {
        $this->attachments->expects(self::once())->method('insert')->willReturnCallback(function (array $row): int {
            self::assertTrue($this->active);
            self::assertSame([9, 'FAKE x-ray', 'image/png', 7], [$row['child_id'], $row['title'], $row['mime_type'], $row['uploaded_by']]);
            self::assertFileExists($this->storageDirectory . '/' . $row['stored_name']);
            $this->events[] = 'insert';
            return 12;
        });
        $this->audit->expects(self::once())->method('insert')->willReturnCallback(function (int $user, string $action, string $entity, int $id): void {
            self::assertSame([7, 'CREATE', 'attachments', 12], [$user, $action, $entity, $id]);
            $this->events[] = 'audit';
        });
        self::assertSame(12, $this->service()->upload('9', ['title' => 'FAKE x-ray'], $this->upload(self::PNG, 'scan.png'), 7));
        self::assertSame(['begin', 'insert', 'audit', 'commit'], $this->events);
        $stored = glob($this->storageDirectory . '/*');
        self::assertCount(1, $stored);
        self::assertMatchesRegularExpression('~/[0-9a-f]{64}\z~', $stored[0], 'Stored without the original name or extension.');
        self::assertSame(self::PNG, file_get_contents($stored[0]));
    }

    public function test_AC18_failed_save_rolls_back_and_removes_the_stored_file(): void
    {
        $this->attachments->method('insert')->willReturn(12);
        $this->audit->method('insert')->willThrowException(new RuntimeException('FAKE audit failure'));
        try {
            $this->service()->upload('9', ['title' => 'FAKE'], $this->upload(self::PDF, 'a.pdf'), 7);
            self::fail('Expected failure.');
        } catch (RuntimeException) {
        }
        self::assertSame(['begin', 'rollback'], $this->events);
        self::assertSame([], glob($this->storageDirectory . '/*'));
        $this->child['archived_at'] = '2026-01-01 00:00:00';
        try {
            $this->service()->upload('9', ['title' => 'FAKE'], $this->upload(self::PDF, 'a.pdf'), 7);
            self::fail('Expected archived child rejection.');
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString('Restore this child record', $error->getMessage());
        }
        self::assertSame([], glob($this->storageDirectory . '/*'));
    }

    public function test_AC20_download_requires_matching_child_and_active_attachment(): void
    {
        $storage = new AttachmentStorage($this->storageDirectory, static fn (string $from, string $to): bool => rename($from, $to));
        $name = $storage->store($this->upload(self::PDF, 'a.pdf')['tmp_name']);
        $rows = [3 => ['id' => 3, 'child_id' => 9, 'archived_at' => null, 'stored_name' => $name, 'mime_type' => 'application/pdf',
            'original_name' => 'FAKE résumé.pdf'], 4 => ['id' => 4, 'child_id' => 10, 'archived_at' => null, 'stored_name' => $name],
            5 => ['id' => 5, 'child_id' => 9, 'archived_at' => '2026-01-01 00:00:00', 'stored_name' => $name]];
        $this->attachments->method('find')->willReturnCallback(static fn (int $id): ?array => $rows[$id] ?? null);
        $service = $this->service();
        self::assertSame(self::PDF, $service->download('9', '3')['bytes']);
        foreach ([['9', '4'], ['9', '5'], ['9', '6'], ['9', '../3'], ['0', '3']] as [$child, $attachment]) {
            try {
                $service->download($child, $attachment);
                self::fail('Expected not found for ' . $child . '/' . $attachment);
            } catch (OutOfBoundsException) {
                self::assertTrue(true);
            }
        }

        $controller = $this->controller($service);
        $response = $controller->download(new Request('GET', '/children/9/attachments/3'), '9', '3');
        self::assertSame(200, $response->status);
        self::assertSame(self::PDF, $response->body);
        self::assertSame('application/pdf', $response->headers['Content-Type']);
        self::assertSame('attachment; filename="attachment-3.pdf"; filename*=UTF-8\'\'FAKE%20r%C3%A9sum%C3%A9.pdf',
            $response->headers['Content-Disposition']);
        self::assertSame('no-store', $response->headers['Cache-Control']);
        self::assertSame('nosniff', $response->headers['X-Content-Type-Options']);
        self::assertSame(404, $controller->download(new Request('GET', '/children/9/attachments/4'), '9', '4')->status);
    }

    public function test_AC19_AC20_attachments_are_private_and_not_downloadable_by_viewers(): void
    {
        $routes = require dirname(__DIR__, 2) . '/src/routes.php';
        $download = array_values(array_filter($routes, static fn (array $route): bool
            => $route['path'] === '/children/{id}/attachments/{attachmentId}'))[0];
        self::assertSame(Permissions::roles('medical.read'), $download['roles']);
        self::assertNotContains('VIEWER', $download['roles']);
        self::assertContains(Pediacare\Middleware\AuthMiddleware::class, $download['middleware']);
        self::assertDirectoryDoesNotExist(dirname(__DIR__, 2) . '/public/storage');
        self::assertFalse(str_starts_with(realpath(dirname(__DIR__, 2) . '/storage/attachments') ?: '',
            realpath(dirname(__DIR__, 2) . '/public')), 'Attachment storage must stay outside public/.');
    }

    private function validator(): AttachmentValidator
    {
        return new AttachmentValidator(static fn (string $path): bool => is_file($path));
    }

    private function service(): AttachmentService
    {
        return new AttachmentService($this->pdo, $this->children, $this->attachments,
            new AttachmentStorage($this->storageDirectory, static fn (string $from, string $to): bool => rename($from, $to)),
            $this->validator(), new AuditLogger($this->audit));
    }

    private function upload(string $bytes, string $name): array
    {
        $path = $this->directory . '/upload-' . bin2hex(random_bytes(4));
        file_put_contents($path, $bytes);

        return ['name' => $name, 'tmp_name' => $path, 'size' => strlen($bytes), 'error' => UPLOAD_ERR_OK, 'type' => 'application/octet-stream'];
    }

    private function controller(AttachmentService $service): AttachmentController
    {
        $session = [];
        $auth = new AuthService($this->createMock(UserRepository::class), $this->createMock(LoginAttemptRepository::class), new Session());
        $children = new ChildService($this->pdo, $this->children, $this->createMock(PurokRepository::class), new ChildValidator(),
            new RecordNumberGenerator($this->createMock(RecordCounterRepository::class)), new AuditLogger($this->audit));

        return new AttachmentController($service, $children, $auth, new Csrf($session), new Flash($session),
            new View(dirname(__DIR__, 2) . '/views'));
    }
}
