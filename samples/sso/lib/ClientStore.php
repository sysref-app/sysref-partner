<?php

declare(strict_types=1);

/**
 * SQLite-backed list of SSO client registrations (one row per tester).
 *
 * - The DB file and its directory are created on first use (dir 0700, file 0600).
 * - client_secret is stored in plaintext because it must be sent to the token endpoint.
 * - env is staging or production (one row each). start.php selects the row by that word.
 * - api_base_url / portal_sso_url are optional overrides of the .env pair for that env.
 */
final class ClientStore
{
    private \PDO $pdo;

    public function __construct(string $path)
    {
        $dir = dirname($path);
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Cannot create storage dir');
        }

        $isNewFile = ! is_file($path);

        $this->pdo = new \PDO('sqlite:' . $path, null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS sso_clients ('
            . 'id INTEGER PRIMARY KEY AUTOINCREMENT, '
            . 'label TEXT NOT NULL, '
            . 'env TEXT NULL, '
            . 'client_id TEXT NOT NULL UNIQUE, '
            . 'client_secret TEXT NOT NULL, '
            . 'redirect_uri TEXT NOT NULL, '
            . 'api_base_url TEXT NULL, '
            . 'portal_sso_url TEXT NULL, '
            . 'created_at TEXT NOT NULL)'
        );

        $columns = [];
        foreach ($this->pdo->query('PRAGMA table_info(sso_clients)') as $column) {
            $columns[(string) $column['name']] = true;
        }
        if (! isset($columns['env'])) {
            $this->pdo->exec('ALTER TABLE sso_clients ADD COLUMN env TEXT');
        }

        $this->pdo->exec(
            'CREATE UNIQUE INDEX IF NOT EXISTS sso_clients_env_unique '
            . "ON sso_clients(env) WHERE env IS NOT NULL AND env != ''"
        );

        if ($isNewFile) {
            chmod($path, 0600);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return $this->pdo
            ->query('SELECT * FROM sso_clients ORDER BY id DESC')
            ->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEnv(string $env): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sso_clients WHERE env = :env');
        $stmt->execute(['env' => $env]);
        $row = $stmt->fetch();

        return false === $row ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByClientId(string $clientId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sso_clients WHERE client_id = :client_id');
        $stmt->execute(['client_id' => $clientId]);
        $row = $stmt->fetch();

        return false === $row ? null : $row;
    }

    /**
     * @throws \PDOException when client_id already exists (SQLSTATE 23000)
     */
    public function create(
        string $label,
        string $env,
        string $clientId,
        string $clientSecret,
        string $redirectUri,
        ?string $apiBaseUrl,
        ?string $portalSsoUrl,
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO sso_clients '
            . '(label, env, client_id, client_secret, redirect_uri, api_base_url, portal_sso_url, created_at) '
            . 'VALUES (:label, :env, :client_id, :client_secret, :redirect_uri, :api_base_url, :portal_sso_url, :created_at)'
        );
        $stmt->execute([
            'label' => $label,
            'env' => $env,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'api_base_url' => $apiBaseUrl,
            'portal_sso_url' => $portalSsoUrl,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM sso_clients WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }
}
