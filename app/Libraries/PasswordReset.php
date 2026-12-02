<?php

namespace App\Libraries;

use App\Models\UserModel;
use App\Models\VerificationEmailLimit;
use DomainException;
use RuntimeException;

class PasswordReset
{
    private const SESSION_KEY = 'pendingPasswordReset';
    private const LIFETIME = 600;
    private const ATTEMPTS = 5;

    public function status(): ?array
    {
        $draft = $this->pending();
        if ($draft === null) {
            return null;
        }

        return [
            'id' => $draft['id'],
            'purpose' => 'reset',
            'email' => $draft['email'],
            'verified' => isset($draft['verifiedUntil']),
            'expiresIn' => $draft['attempts'] > 0 ? max(0, $draft['expiresAt'] - time()) : 0,
            'retryAfter' => max(0, $draft['resendAt'] - time()),
        ];
    }

    public function request(string $email): void
    {
        $draft = $this->pending();
        $previous = $draft !== null && $draft['email'] === $email ? $draft : null;
        $retry = max(0, ($previous['resendAt'] ?? 0) - time());
        if ($retry === 0) {
            $retry = (new VerificationEmailLimit())->reserve($email, 'password-reset:');
        }
        if ($retry > 0) {
            if ($previous === null) {
                $this->save([
                    'id' => bin2hex(random_bytes(16)), 'email' => $email,
                    'expiresAt' => 0, 'attempts' => 0, 'resendAt' => time() + $retry,
                ]);
            }
            throw new DomainException('Please wait before requesting another code.', 429);
        }

        $user = (new UserModel())->select('id, email, email_verified_at, password_hash')->where('email', $email)->first();
        do {
            $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while (isset($previous['codeHash']) && password_verify($code, $previous['codeHash']));

        $draft = [
            'id' => bin2hex(random_bytes(16)),
            'email' => $email,
            'codeHash' => password_hash($code, PASSWORD_ARGON2ID),
            'expiresAt' => time() + self::LIFETIME,
            'attempts' => self::ATTEMPTS,
            'resendAt' => time() + VerificationEmailLimit::COOLDOWN,
        ];
        if ($user !== null && strtolower($user['email']) === $email && $user['email_verified_at'] !== null
            && (new VerificationMailer())->send($user['email'], $code, true)) {
            $draft['userId'] = $user['id'];
            $draft['accountEmail'] = $user['email'];
            $draft['passwordHash'] = $user['password_hash'];
        }
        $this->save($draft);
    }

    public function resend(string $id): void
    {
        $draft = $this->forId($id);
        $this->request($draft['email']);
    }

    public function verify(string $id, string $code): void
    {
        $draft = $this->forId($id);
        if (isset($draft['verifiedUntil'])) {
            throw new DomainException('This code has already been used.', 409);
        }
        if ($draft['expiresAt'] <= time() || $draft['attempts'] < 1) {
            throw new DomainException('Request a new code to continue.', 422);
        }
        if (! preg_match('/^[0-9]{4}$/D', $code)) {
            throw new DomainException('Enter the four-digit code.', 422);
        }
        if (! password_verify($code, $draft['codeHash']) || ! isset($draft['userId'])) {
            $draft['attempts']--;
            session()->set(self::SESSION_KEY, $draft);
            throw new DomainException($draft['attempts'] > 0
                ? 'That code is incorrect.'
                : 'Too many incorrect codes. Request a new code.', 422);
        }

        unset($draft['codeHash']);
        $draft['attempts'] = 0;
        $draft['verifiedUntil'] = time() + self::LIFETIME;
        $this->save($draft);
    }

    public function complete(string $id, string $password): void
    {
        $draft = $this->forId($id);
        if (! isset($draft['verifiedUntil'])) {
            throw new DomainException('Verify the code before changing your password.', 409);
        }

        $db = db_connect();
        $saved = $db->table('users')->where('id', $draft['userId'])
            ->where('email', $draft['accountEmail'])->where('password_hash', $draft['passwordHash'])
            ->where('email_verified_at IS NOT NULL', null, false)
            ->update(['password_hash' => password_hash($password, PASSWORD_ARGON2ID)]);
        if (! $saved) {
            throw new RuntimeException('Password reset could not save the new password.');
        }
        $this->clear();
        if ($db->affectedRows() !== 1) {
            throw new DomainException('Your account details changed. Start again.', 409);
        }
    }

    public function clear(): void
    {
        session()->remove(self::SESSION_KEY);
    }

    public function cancel(string $id): void
    {
        $this->forId($id);
        $this->clear();
    }

    private function pending(): ?array
    {
        $draft = session()->get(self::SESSION_KEY);
        if ($draft !== null && (session()->get('accountId') !== null
            || ($draft['verifiedUntil'] ?? $draft['draftUntil']) <= time())) {
            $this->clear();
            return null;
        }
        return $draft;
    }

    private function forId(string $id): array
    {
        $draft = $this->pending();
        if ($draft === null || ! hash_equals($draft['id'], $id)) {
            throw new DomainException('This reset session has ended. Start again.', 409);
        }
        return $draft;
    }

    private function save(array $draft): void
    {
        $draft['draftUntil'] = max(time() + 3600, $draft['resendAt']);
        session()->set(self::SESSION_KEY, $draft);
    }
}
