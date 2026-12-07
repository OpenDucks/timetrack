<?php

namespace Arbeitszeit;

final class PasswordResetService
{
    public const TOKEN_TTL = 1800;

    private \PDO $connection;

    public function __construct(\PDO $connection)
    {
        $this->connection = $connection;
        $this->connection->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    }

    public function issue(string $username): ?string
    {
        $query = $this->connection->prepare('SELECT id FROM users WHERE username = ? AND active = 1');
        $query->execute([$username]);
        $user = $query->fetch(\PDO::FETCH_ASSOC);
        if (!$user || $query->fetch(\PDO::FETCH_ASSOC)) {
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $query = $this->connection->prepare(
            'UPDATE users SET password_reset_token_hash = ?, password_reset_expires_at = ? WHERE id = ? AND active = 1'
        );
        $query->execute([hash('sha256', $token), time() + self::TOKEN_TTL, $user['id']]);
        return $query->rowCount() === 1 ? $token : null;
    }

    public function findUser(string $token): ?array
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            return null;
        }

        $query = $this->connection->prepare(
            'SELECT id, username, email FROM users WHERE password_reset_token_hash = ? AND password_reset_expires_at > ? AND active = 1'
        );
        $query->execute([hash('sha256', $token), time()]);
        $user = $query->fetch(\PDO::FETCH_ASSOC);
        return $user && !$query->fetch(\PDO::FETCH_ASSOC) ? $user : null;
    }

    public function reset(string $token, string $password): ?array
    {
        if ($password === '' || strlen($password) > 72 || strpos($password, "\0") !== false) {
            return null;
        }
        $user = $this->findUser($token);
        if (!$user) {
            return null;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $state = bin2hex(random_bytes(32));
        $this->connection->beginTransaction();
        try {
            // Recheck expiry and consume in the UPDATE, including concurrent submissions.
            $query = $this->connection->prepare(
                'UPDATE users SET password = ?, state = ?, password_reset_token_hash = NULL, password_reset_expires_at = NULL
                 WHERE id = ? AND password_reset_token_hash = ? AND password_reset_expires_at > ? AND active = 1'
            );
            if (!$query->execute([$passwordHash, $state, $user['id'], hash('sha256', $token), time()])) {
                throw new \RuntimeException('Password reset update failed.');
            }
            if ($query->rowCount() !== 1) {
                $this->connection->rollBack();
                return null;
            }

            $query = $this->connection->prepare('DELETE FROM tokens WHERE user_id = ?');
            if (!$query->execute([$user['id']])) {
                throw new \RuntimeException('Password reset session revocation failed.');
            }
            $this->connection->commit();
            return $user;
        } catch (\Throwable $error) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }
            throw $error;
        }
    }
}
