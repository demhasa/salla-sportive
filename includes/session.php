<?php
/**
 * PHP sessions stored in MySQL. Serverless functions have no shared disk, so
 * the default file sessions would sign people out at random.
 */
declare(strict_types=1);

const SESSION_IDLE_SECONDS = 2 * 3600;
const SESSION_MAX_SECONDS  = 12 * 3600;

final class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    /** Ids that were loaded from the table in this request. */
    private array $loaded = [];

    /** Only a hash of the id is stored: a leaked table cannot be used to sign in. */
    private function key(string $id): string
    {
        return hash_hmac('sha256', $id, app_key());
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string
    {
        $data = q('SELECT data FROM sessions WHERE id = ? AND last_activity > ?', [$this->key($id), time() - SESSION_IDLE_SECONDS])->fetchColumn();
        if ($data === false) return '';
        $this->loaded[$id] = true;
        return (string)$data;
    }

    public function write(string $id, string $data): bool
    {
        // Update only: if another request signed out meanwhile, the deleted session must not come back.
        if (isset($this->loaded[$id])) {
            q('UPDATE sessions SET data = ?, last_activity = ? WHERE id = ?', [$data, time(), $this->key($id)]);
            return true;
        }
        q('INSERT INTO sessions (id, data, last_activity) VALUES (?, ?, ?)
           ON DUPLICATE KEY UPDATE data = VALUES(data), last_activity = VALUES(last_activity)', [$this->key($id), $data, time()]);
        return true;
    }

    public function destroy(string $id): bool
    {
        q('DELETE FROM sessions WHERE id = ?', [$this->key($id)]);
        return true;
    }

    public function gc(int $max_lifetime): int
    {
        return q('DELETE FROM sessions WHERE last_activity < ?', [time() - SESSION_IDLE_SECONDS])->rowCount();
    }

    public function validateId(string $id): bool
    {
        return (bool)q('SELECT 1 FROM sessions WHERE id = ?', [$this->key($id)])->fetchColumn();
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }
}

function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    session_set_save_handler(new DbSessionHandler(), true);
    session_name('salla_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_cache_limiter('');
    session_start();

    if (isset($_SESSION['uid']) && time() - ($_SESSION['since'] ?? 0) > SESSION_MAX_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
