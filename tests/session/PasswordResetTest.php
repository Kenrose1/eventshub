<?php

use App\Libraries\PasswordReset;
use CodeIgniter\Test\CIUnitTestCase;

final class PasswordResetTest extends CIUnitTestCase
{
    private const KEY = 'pendingPasswordReset';

    private function seed(array $overrides = []): PasswordReset
    {
        session()->set(self::KEY, $overrides + [
            'id' => 'reset-challenge',
            'email' => 'student@example.test',
            'codeHash' => password_hash('0123', PASSWORD_ARGON2ID),
            'expiresAt' => time() + 600,
            'draftUntil' => time() + 3600,
            'resendAt' => time() + 60,
            'attempts' => 5,
            'userId' => 1,
        ]);
        return new PasswordReset();
    }

    public function testVerificationConsumesCodeAndKeepsItOutOfTheResponse(): void
    {
        $reset = $this->seed();
        $reset->verify('reset-challenge', '0123');
        $this->assertTrue($reset->status()['verified']);
        $this->assertArrayNotHasKey('codeHash', $reset->status());
        $this->assertArrayNotHasKey('codeHash', session()->get(self::KEY));
        $this->expectExceptionMessage('This code has already been used.');
        $reset->verify('reset-challenge', '0123');
    }

    public function testFiveIncorrectGuessesLockTheCode(): void
    {
        $reset = $this->seed();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                $reset->verify('reset-challenge', '9999');
                $this->fail('An incorrect code was accepted.');
            } catch (DomainException $error) {
                $this->assertSame(422, $error->getCode());
            }
        }

        $this->assertSame(0, $reset->status()['expiresIn']);
        $this->expectExceptionMessage('Request a new code to continue.');
        $reset->verify('reset-challenge', '0123');
    }

    public function testExpiredCodeCannotBeUsed(): void
    {
        $reset = $this->seed(['expiresAt' => time() - 1]);
        $this->expectExceptionMessage('Request a new code to continue.');
        $reset->verify('reset-challenge', '0123');
    }

    public function testMatchingPlaceholderCodeCannotVerifyAnUnknownAddress(): void
    {
        $reset = $this->seed(['userId' => null]);
        $this->expectExceptionMessage('That code is incorrect.');
        $reset->verify('reset-challenge', '0123');
    }

    public function testPasswordCannotBeChangedBeforeVerification(): void
    {
        $reset = $this->seed();
        $this->expectExceptionMessage('Verify the code before changing your password.');
        $reset->complete('reset-challenge', 'new-password');
    }

    public function testVerifiedResetChangesThePasswordOnce(): void
    {
        $db = db_connect();
        if ($db->DBDriver !== 'SQLite3') {
            $this->markTestSkipped('This test uses an isolated SQLite connection.');
        }
        $table = $db->protectIdentifiers('users', true);
        $db->query("CREATE TEMPORARY TABLE {$table} (
            id INTEGER PRIMARY KEY, email TEXT, email_verified_at TEXT, password_hash TEXT
        )");
        try {
            $oldHash = password_hash('old-password', PASSWORD_ARGON2ID);
            $db->table('users')->insert([
                'id' => 1, 'email' => 'student@example.test', 'email_verified_at' => '2026-12-01 00:00:00',
                'password_hash' => $oldHash,
            ]);
            $reset = $this->seed(['accountEmail' => 'student@example.test', 'passwordHash' => $oldHash]);
            $reset->verify('reset-challenge', '0123');
            $reset->complete('reset-challenge', 'new-password');

            $user = $db->table('users')->where('id', 1)->get()->getRowArray();
            $this->assertTrue(password_verify('new-password', $user['password_hash']));
            $this->assertNull($reset->status());
            $this->assertNull(session()->get('accountId'));
            $this->expectExceptionMessage('This reset session has ended.');
            $reset->complete('reset-challenge', 'another-password');
        } finally {
            $db->query("DROP TABLE temp.{$table}");
        }
    }
}
