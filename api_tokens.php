<?php

declare(strict_types=1);

const PHOTO_API_SCOPES = ['portfolio', 'private', 'both'];

function photo_api_install_tokens(PDO $database): void
{
    $database->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS photo_api_tokens (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(160) NOT NULL,
            token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
            scope ENUM('portfolio', 'private', 'both') NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            revoked_at TIMESTAMP NULL DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL);
}

/** @return array{id: int, scope: string}|null */
function photo_api_token(PDO $database, string $bearer): ?array
{
    if (strlen($bearer) !== 68 || preg_match('/\Amlp_[a-f0-9]{64}\z/', $bearer) !== 1) {
        return null;
    }

    $query = $database->prepare(
        'SELECT id, scope FROM photo_api_tokens WHERE token_hash = ? AND revoked_at IS NULL'
    );
    $query->execute([hash('sha256', $bearer)]);
    $token = $query->fetch(PDO::FETCH_ASSOC);
    if ($token === false || !in_array($token['scope'], PHOTO_API_SCOPES, true)) {
        return null;
    }

    return ['id' => (int) $token['id'], 'scope' => $token['scope']];
}

/** Resolve the internal identity after the caller verifies the configured key. */
function photo_api_key_identity(PDO $database, string $key): ?array
{
    if ($key === '') {
        return null;
    }

    $digest = hash('sha256', "maison-env-api-key\0" . $key);
    $query = $database->prepare('SELECT id, revoked_at FROM photo_api_tokens WHERE token_hash = ?');
    $query->execute([$digest]);
    $identity = $query->fetch(PDO::FETCH_ASSOC);

    if ($identity === false) {
        $create = $database->prepare(
            "INSERT INTO photo_api_tokens (name, token_hash, scope) VALUES ('Clave de API de .env', ?, 'both')"
        );
        try {
            $create->execute([$digest]);
        } catch (PDOException $error) {
            // Another request can insert the same identity before this insert.
            if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                throw $error;
            }
        }
        $query->execute([$digest]);
        $identity = $query->fetch(PDO::FETCH_ASSOC);
    }

    if ($identity === false || $identity['revoked_at'] !== null) {
        return null;
    }
    return ['id' => (int) $identity['id'], 'scope' => 'both'];
}

/** The secret is returned only to the CLI issuing it. The database receives its digest. */
function photo_api_create_token(PDO $database, string $name, string $scope): array
{
    $name = trim($name);
    if ($name === '' || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name, 'UTF-8') > 160
        || preg_match('/[\p{Cc}\p{Cf}]/u', $name)) {
        throw new InvalidArgumentException('Escribe un nombre de 1 a 160 caracteres sin caracteres de control.');
    }
    if (!in_array($scope, PHOTO_API_SCOPES, true)) {
        throw new InvalidArgumentException('El alcance debe ser portfolio, private o both.');
    }

    $bearer = 'mlp_' . bin2hex(random_bytes(32));
    $statement = $database->prepare('INSERT INTO photo_api_tokens (name, token_hash, scope) VALUES (?, ?, ?)');
    $statement->execute([$name, hash('sha256', $bearer), $scope]);

    return ['id' => (int) $database->lastInsertId(), 'token' => $bearer];
}

function photo_api_list_tokens(PDO $database): array
{
    return $database->query(
        'SELECT id, name, scope, created_at, revoked_at FROM photo_api_tokens ORDER BY id'
    )->fetchAll(PDO::FETCH_ASSOC);
}

function photo_api_revoke_token(PDO $database, int $id): bool
{
    $statement = $database->prepare(
        'UPDATE photo_api_tokens SET revoked_at = CURRENT_TIMESTAMP WHERE id = ? AND revoked_at IS NULL'
    );
    $statement->execute([$id]);
    return $statement->rowCount() === 1;
}
