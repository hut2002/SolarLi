<?php
declare(strict_types=1);

final class Logger
{
    private \PDO $pdo;

    public function __construct(\PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function info(string $context, string $message, ?array $meta = null, ?int $durationMs = null): void
    {
        $this->write('info', $context, $message, $meta, $durationMs);
    }

    public function warn(string $context, string $message, ?array $meta = null, ?int $durationMs = null): void
    {
        $this->write('warn', $context, $message, $meta, $durationMs);
    }

    public function error(string $context, string $message, ?array $meta = null, ?int $durationMs = null): void
    {
        $this->write('error', $context, $message, $meta, $durationMs);
    }

    private function write(string $level, string $context, string $message, ?array $meta, ?int $durationMs): void
    {
        if ($durationMs !== null) {
            if ($meta === null)
                $meta = [];
            // nie nadpisuj, jeśli ktoś już podał duration_ms
            if (!array_key_exists('duration_ms', $meta)) {
                $meta['duration_ms'] = $durationMs;
            }
        }

        $stmt = $this->pdo->prepare(
            "INSERT INTO sys_logs (level, context, message, meta) VALUES (:level, :context, :message, :meta)"
        );

        $metaJson = $meta === null ? null : json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $stmt->execute([
            ':level' => $level,
            ':context' => $context,
            ':message' => $message,
            ':meta' => $metaJson,
        ]);
    }
}
