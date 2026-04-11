<?php
declare(strict_types=1);

final class CronLock
{
    private \PDO $pdo;
    private ?string $lockName = null;
    private bool $locked = false;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // próbuje zdobyć blokadę (0 = nie czeka, od razu mówi czy się udało)
    public function acquire(string $name, int $timeout = 0): bool
    {
        $this->lockName = $name;

        $stmt = $this->pdo->prepare("SELECT GET_LOCK(:name, :timeout) AS result");
        $stmt->execute([
            ':name' => $name,
            ':timeout' => $timeout,
        ]);

        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $this->locked = ((int) ($row['result'] ?? 0)) === 1;

        return $this->locked;
    }

    public function release(): void
    {
        if ($this->locked && $this->lockName !== null) {
            $stmt = $this->pdo->prepare("SELECT RELEASE_LOCK(:name) AS result");
            $stmt->execute([':name' => $this->lockName]);
            $this->locked = false;
        }
    }

    public function __destruct()
    {
        $this->release();
    }

    public function isLocked(): bool
    {
        return $this->locked;
    }
}
