<?php

namespace App\Models;

use RuntimeException;
use Throwable;

class VerificationEmailLimit
{
    public const COOLDOWN = 60;
    private const WINDOW = 3600;
    private const MAX_SENDS = 5;

    /** Reserve a send before contacting SMTP. Returns the number of seconds to wait, or zero. */
    public function reserve(string $email, string $scope = ''): int
    {
        $key = hash('sha256', $scope . strtolower($email));
        $db = db_connect();
        $db->transException(true)->transBegin();
        try {
            // The upsert locks this recipient even on their first request.
            $db->query(
                "INSERT INTO verification_email_limits (recipient_key, send_times) VALUES (?, '[]')
                 ON DUPLICATE KEY UPDATE recipient_key = recipient_key",
                [$key]
            );
            $row = $db->table('verification_email_limits')->where('recipient_key', $key)->get()->getRowArray();
            $now = time();
            $times = array_values(array_filter(
                json_decode($row['send_times'], true, flags: JSON_THROW_ON_ERROR),
                static fn (int $sent): bool => $sent > $now - self::WINDOW
            ));
            $retry = max(0, (end($times) ?: 0) + self::COOLDOWN - $now);
            if (count($times) >= self::MAX_SENDS) {
                $retry = max($retry, $times[0] + self::WINDOW - $now);
            }
            if (! $retry) {
                $times[] = $now;
                $db->table('verification_email_limits')->where('recipient_key', $key)
                    ->update(['send_times' => json_encode($times, JSON_THROW_ON_ERROR)]);
            }
            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new RuntimeException('Could not reserve the verification email.');
            }
        } catch (Throwable $error) {
            $db->transRollback();
            throw $error;
        }

        return $retry;
    }
}
