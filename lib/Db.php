<?php
declare(strict_types=1);

final class Db
{
    private \PDO $pdo;

    public function __construct(array $cfg)
    {
        $host = (string)($cfg['host'] ?? '');
        $name = (string)($cfg['name'] ?? '');
        $user = (string)($cfg['user'] ?? '');
        $pass = (string)($cfg['pass'] ?? '');
        $charset = (string)($cfg['charset'] ?? 'utf8mb4');

        if ($host === '' || $name === '' || $user === '') {
            throw new RuntimeException('DB config missing (host/name/user).');
        }

        $dsn = "mysql:host={$host};dbname={$name};charset={$charset}";
        $this->pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }

    public function pdo(): \PDO
    {
        return $this->pdo;
    }
}
