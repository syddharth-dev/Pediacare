<?php

declare(strict_types=1);

use Pediacare\Core\Database;
use Pediacare\Repositories\MigrationRepository;
use Pediacare\Repositories\UserRepository;
use Pediacare\Services\MigrationService;
use PHPUnit\Framework\TestCase;

final class DoctorRoleRepositoryTest extends TestCase
{
    private PDO $pdo;
    private string $email;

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
        $this->email = 'fake-doctor-' . bin2hex(random_bytes(4)) . '@example.invalid';
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            $this->pdo->prepare('DELETE FROM users WHERE email = :email')->execute(['email' => $this->email]);
        }
    }

    public function test_AC15_database_stores_the_doctor_role(): void
    {
        $users = new UserRepository($this->pdo);
        $users->insert('FAKE Doctor', $this->email, 'FAKE_UNUSED_HASH', 'DOCTOR');
        $row = $users->findByEmail($this->email);
        self::assertSame('DOCTOR', $row['role']);
    }
}
