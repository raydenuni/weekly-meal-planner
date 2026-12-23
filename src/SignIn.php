<?php

declare(strict_types=1);

namespace MealPlanner;

use PDO;

/** The household's shared password and the devices signed in with it. */
final readonly class SignIn
{
    /** A device stays signed in this long after it was last used. */
    public const SESSION_DAYS = 180;

    public const LIMIT_MINUTES = 15;
    private const LIMIT_PER_ADDRESS = 5;
    /** Slows down guessing spread over many addresses. */
    private const LIMIT_OVERALL = 100;

    private const DATE = 'Y-m-d H:i:s';

    public function __construct(private PDO $database, private \DateTimeImmutable $now)
    {
    }

    /** Signs every device out, because the old password may have been shared too widely. */
    public function setPassword(#[\SensitiveParameter] string $password): void
    {
        if (mb_strlen($password) < 10) {
            throw new \InvalidArgumentException('Use at least 10 characters. Nothing was saved.');
        }
        if (strlen($password) > 72) {
            // PHP's password hashing ignores anything after this.
            throw new \InvalidArgumentException('Use at most 72 characters. Nothing was saved.');
        }
        $this->database->beginTransaction();
        $this->run('REPLACE INTO household_password (id, hash) VALUES (1, ?)', password_hash($password, PASSWORD_DEFAULT));
        $this->run('DELETE FROM sessions');
        $this->run('DELETE FROM sign_in_attempts');
        $this->database->commit();
    }

    /** Throws if no password has been chosen yet. */
    public function requirePassword(): string
    {
        return $this->run('SELECT hash FROM household_password')->fetchColumn()
            ?: throw new NotConfigured('No household password. Run bin/set-password.');
    }

    /** @return ?string a token for the new session, or null if the password is wrong */
    public function signIn(#[\SensitiveParameter] string $password, string $ip): ?string
    {
        $hash = $this->requirePassword();
        $this->countAttempt($ip);
        if (!password_verify($password, $hash)) {
            return null;
        }
        $this->run('DELETE FROM sign_in_attempts WHERE ip = ?', $ip);
        $this->run('DELETE FROM sessions WHERE renewed_at < ?', $this->ago(self::SESSION_DAYS . ' days'));

        $token = bin2hex(random_bytes(32));
        $this->run(
            'INSERT INTO sessions (token_hash, renewed_at) VALUES (?, ?)',
            self::hash($token),
            $this->now->format(self::DATE),
        );
        return $token;
    }

    public function isSignedIn(string $token): bool
    {
        return (bool) $this->run(
            'SELECT 1 FROM sessions WHERE token_hash = ? AND renewed_at >= ?',
            self::hash($token),
            $this->ago(self::SESSION_DAYS . ' days'),
        )->fetchColumn();
    }

    /** Extends a session at most once a day. Returns whether it did. */
    public function renew(string $token): bool
    {
        return $this->run(
            'UPDATE sessions SET renewed_at = ? WHERE token_hash = ? AND renewed_at < ?',
            $this->now->format(self::DATE),
            self::hash($token),
            $this->ago('1 day'),
        )->rowCount() > 0;
    }

    public function signOut(string $token): void
    {
        $this->run('DELETE FROM sessions WHERE token_hash = ?', self::hash($token));
    }

    /** Recorded before the password is checked, so simultaneous guesses are all counted. */
    private function countAttempt(string $ip): void
    {
        $this->run('DELETE FROM sign_in_attempts WHERE attempted_at < ?', $this->ago(self::LIMIT_MINUTES . ' minutes'));
        $this->run(
            'INSERT INTO sign_in_attempts (ip, attempted_at) VALUES (?, ?)',
            $ip,
            $this->now->format(self::DATE),
        );
        $id = $this->database->lastInsertId();

        $counts = $this->run('SELECT COUNT(*) AS overall, SUM(ip = ?) AS address FROM sign_in_attempts', $ip)->fetch();
        if ($counts['address'] > self::LIMIT_PER_ADDRESS || $counts['overall'] > self::LIMIT_OVERALL) {
            // Refused attempts don't count, so trying again doesn't make the wait longer.
            $this->run('DELETE FROM sign_in_attempts WHERE id = ?', $id);
            throw new TooManyAttempts('Too many wrong passwords.');
        }
    }

    private function ago(string $interval): string
    {
        return $this->now->modify("-$interval")->format(self::DATE);
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function run(string $sql, #[\SensitiveParameter] string ...$values): \PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($values);
        return $statement;
    }
}
