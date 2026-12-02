<?php
declare(strict_types=1);

final class DatabaseSession implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private ?string $lock = null;

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        if ($this->lock !== null) {
            sql('SELECT RELEASE_LOCK(?)', 's', [$this->lock]);
            $this->lock = null;
        }
        return true;
    }

    public function read(string $id): string|false
    {
        $this->close();
        $lock = hash('sha256', 'movieverse-session:' . env_value('DB_NAME') . ':' . $id);
        if ((int) sql('SELECT GET_LOCK(?, 5)', 's', [$lock])->get_result()->fetch_row()[0] !== 1) {
            return false;
        }
        $this->lock = $lock;
        return (string) (sql('SELECT data FROM movieverse_sessions WHERE id = ? AND expires_at > ?', 'si',
            [$id, time()])->get_result()->fetch_row()[0] ?? '');
    }

    public function write(string $id, string $data): bool
    {
        sql('INSERT INTO movieverse_sessions (id, data, expires_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at)',
            'ssi', [$id, $data, $this->expires()]);
        return true;
    }

    public function destroy(string $id): bool
    {
        sql('DELETE FROM movieverse_sessions WHERE id = ?', 's', [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return sql('DELETE FROM movieverse_sessions WHERE expires_at <= ?', 'i', [time()])->affected_rows;
    }

    public function validateId(string $id): bool
    {
        return sql('SELECT 1 FROM movieverse_sessions WHERE id = ? AND expires_at > ?', 'si',
            [$id, time()])->get_result()->num_rows === 1;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    private function expires(): int
    {
        return time() + (int) ini_get('session.gc_maxlifetime');
    }
}
