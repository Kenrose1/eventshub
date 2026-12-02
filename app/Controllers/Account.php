<?php

namespace App\Controllers;

use App\Libraries\EmailVerification;
use App\Libraries\PasswordReset;
use App\Libraries\ProfilePhoto;
use App\Models\LoginLimit;
use App\Models\UserModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;
use RuntimeException;
use Throwable;

class Account extends BaseController
{
    public function signup(): ResponseInterface
    {
        if (session()->get('accountId') !== null) {
            return $this->error('Sign out before creating another account.', 409);
        }
        $password = $this->field('password');
        if (! $this->validPassword($password)) {
            return $this->error('Use a password between 8 and 128 characters.');
        }

        try {
            $details = $this->profileFields();
            $this->assertAvailable($details['email']);
        } catch (DomainException $error) {
            return $this->error($error->getMessage(), $error->getCode());
        }

        $verification = new EmailVerification();
        (new PasswordReset())->clear();
        return $this->verificationResponse($verification, $verification->begin($details + [
            'purpose'      => 'signup',
            'signedInId'   => null,
            'passwordHash' => password_hash($password, PASSWORD_ARGON2ID),
        ]));
    }

    public function login(): ResponseInterface
    {
        if (session()->get('accountId') !== null) {
            return $this->error('You are already signed in.', 409);
        }
        $login = (new LoginLimit())->authenticate(strtolower(trim($this->field('email'))),
            $this->field('password'), $this->request->getIPAddress());
        if ($login['retryAfter'] > 0) {
            return $this->error('Too many sign-in attempts. Please try again in a few minutes.', 429)
                ->setHeader('Retry-After', (string) $login['retryAfter']);
        }
        $user = $login['user'];
        if ($user === null) {
            return $this->error('Email or password is incorrect.', 401);
        }
        if ($user['email_verified_at'] === null) {
            $verification = new EmailVerification();
            (new PasswordReset())->clear();
            return $this->verificationResponse($verification, $verification->begin([
                'purpose'             => 'login',
                'email'               => $user['email'],
                'signedInId'          => null,
                'userId'              => $user['id'],
                'previousEmail'       => $user['email'],
                'passwordFingerprint' => hash('sha256', $user['password_hash']),
            ]));
        }
        $users = new UserModel();
        if (! $users->update($user['id'], ['last_login_at' => gmdate('Y-m-d H:i:s')])) {
            return $this->error('Sign-in could not be completed.', 500);
        }
        $this->startSession($user['id']);
        return $this->success($users);
    }

    public function profile(): ResponseInterface
    {
        $id = session()->get('accountId');
        $users = new UserModel();
        $user = $id === null ? null : $users->find($id);
        if ($user === null) {
            return $this->error('Sign in before updating your profile.', 401);
        }
        try {
            $details = $this->profileFields();
            $gender = $this->request->getPost('gender');
            if ($gender !== null) {
                if (! is_string($gender) || mb_strlen(trim($gender)) > 80) {
                    throw new DomainException('Enter a gender of up to 80 characters or leave it blank.', 422);
                }
                $gender = trim($gender);
                $details['gender'] = $gender === '' ? null : $gender;
            }
            if ($details['email'] !== strtolower($user['email'])) {
                $this->assertAvailable($details['email']);
                $verification = new EmailVerification();
                return $this->verificationResponse($verification, $verification->begin($details + [
                    'purpose'             => 'profile',
                    'signedInId'          => $id,
                    'userId'              => $user['id'],
                    'previousEmail'       => $user['email'],
                    'passwordFingerprint' => hash('sha256', $user['password_hash']),
                ]));
            }
        } catch (DomainException $error) {
            return $this->error($error->getMessage(), $error->getCode());
        }
        unset($details['email']);
        if (! $users->update($id, $details)) {
            return $this->error('The profile could not be saved.', 500);
        }
        (new EmailVerification())->clear();
        return $this->success($users);
    }

    public function photo(): ResponseInterface
    {
        $id = session()->get('accountId');
        $photo = $id === null ? null : db_connect()->table('user_profile_photos')
            ->select('image')->where('user_id', $id)->get()->getRowArray();
        if ($photo === null) {
            return $this->response->noCache()->setStatusCode(404);
        }
        return $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setHeader('X-Content-Type-Options', 'nosniff')->setContentType('image/jpeg', '')
            ->setBody($photo['image']);
    }

    public function uploadPhoto(): ResponseInterface
    {
        $id = session()->get('accountId');
        if ($id === null) {
            return $this->error('Sign in before adding a profile photo.', 401);
        }
        try {
            $image = (new ProfilePhoto())->encode($this->request->getFile('photo'));
            if (! db_connect()->table('user_profile_photos')->upsert([
                'user_id' => $id, 'version' => hash('sha256', $image), 'image' => $image,
            ])) {
                throw new RuntimeException('Profile photo could not be saved.');
            }
        } catch (DomainException $error) {
            return $this->error($error->getMessage());
        } catch (Throwable) {
            log_message('error', 'EventsHub could not save a profile photo.');
            return $this->error('The photo could not be saved. Please try again.', 500);
        }
        return $this->success(new UserModel());
    }

    public function removePhoto(): ResponseInterface
    {
        $id = session()->get('accountId');
        if ($id === null) {
            return $this->error('Sign in before removing a profile photo.', 401);
        }
        if (! db_connect()->table('user_profile_photos')->where('user_id', $id)->delete()) {
            return $this->error('The photo could not be removed. Please try again.', 500);
        }
        return $this->success(new UserModel());
    }

    public function verifyEmail(): ResponseInterface
    {
        $verification = new EmailVerification();
        $users = new UserModel();
        try {
            $draft = $verification->confirm($this->field('id'), trim($this->field('code')));
            $now = gmdate('Y-m-d H:i:s');
            if ($draft['purpose'] === 'signup') {
                $id = $users->insert([
                    'name' => $draft['name'],
                    'email' => $draft['email'],
                    'password_hash' => $draft['passwordHash'],
                    'created_at' => $now,
                    'last_login_at' => $now,
                    'email_verified_at' => $now,
                ]);
                if ($id === false) {
                    throw new RuntimeException('Account creation failed.');
                }
            } else {
                $id = $this->verifyExistingUser($draft, $now);
            }
            if ($draft['purpose'] !== 'profile') {
                $this->startSession($id);
            }
        } catch (DomainException $error) {
            return $this->verificationResponse($verification, ['status' => $error->getCode(), 'error' => $error->getMessage()]);
        } catch (DatabaseException $error) {
            if ((int) $error->getCode() === 1062) {
                return $this->verificationResponse($verification, ['status' => 409, 'error' => 'An account with this email already exists.']);
            }
            log_message('error', 'EventsHub email verification could not update the account.');
            return $this->verificationResponse($verification, ['status' => 503, 'error' => 'Could not verify your email. Please start again.']);
        } catch (Throwable) {
            log_message('error', 'EventsHub email verification could not complete.');
            return $this->verificationResponse($verification, ['status' => 503, 'error' => 'Could not verify your email. Please start again.']);
        }

        return $this->success($users);
    }

    public function resendCode(): ResponseInterface
    {
        $verification = new EmailVerification();
        try {
            return $this->verificationResponse($verification, $verification->resend($this->field('id')));
        } catch (DomainException $error) {
            return $this->verificationResponse($verification, ['status' => $error->getCode(), 'error' => $error->getMessage()]);
        }
    }

    public function cancelVerification(): ResponseInterface
    {
        $verification = new EmailVerification();
        try {
            $verification->cancel($this->field('id'));
        } catch (DomainException $error) {
            return $this->verificationResponse($verification, ['status' => $error->getCode(), 'error' => $error->getMessage()]);
        }
        return $this->success(new UserModel());
    }

    private function verifyExistingUser(array $draft, string $now): int|string
    {
        $db = db_connect();
        $db->transException(true)->transBegin();
        try {
            $user = $db->query('SELECT email, password_hash, email_verified_at FROM users WHERE id = ? FOR UPDATE', [$draft['userId']])->getRowArray();
            if ($user === null || $user['email'] !== $draft['previousEmail']
                || ! hash_equals($draft['passwordFingerprint'], hash('sha256', $user['password_hash']))) {
                throw new DomainException('Your account details changed. Please start again.', 409);
            }

            $fields = $draft['purpose'] === 'profile'
                ? ['email' => $draft['email'], 'name' => $draft['name'], 'email_verified_at' => $now]
                : ['last_login_at' => $now, 'email_verified_at' => $user['email_verified_at'] ?? $now];
            if ($draft['purpose'] === 'profile' && array_key_exists('gender', $draft)) {
                $fields['gender'] = $draft['gender'];
            }
            $db->table('users')->where('id', $draft['userId'])->update($fields);
            if (! $db->transStatus() || ! $db->transCommit()) {
                throw new RuntimeException('Account verification transaction failed.');
            }
        } catch (Throwable $error) {
            $db->transRollback();
            throw $error;
        }
        return $draft['userId'];
    }

    private function profileFields(): array
    {
        $name = trim($this->field('name'));
        $email = strtolower(trim($this->field('email')));
        if ($name === '' || mb_strlen($name) > 80) {
            throw new DomainException('Enter a name of up to 80 characters.', 422);
        }
        if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Enter a valid email address.', 422);
        }
        return compact('name', 'email');
    }

    private function assertAvailable(string $email): void
    {
        if ((new UserModel())->where('email', $email)->first() !== null) {
            throw new DomainException('An account with this email already exists.', 409);
        }
    }

    public function password(): ResponseInterface
    {
        $id = session()->get('accountId');
        $users = new UserModel();
        $user = $id === null ? null : $users->find($id);
        if ($user === null) {
            return $this->error('Sign in before changing your password.', 401);
        }
        if (! password_verify($this->field('currentPassword'), $user['password_hash'])) {
            return $this->error('Your current password is incorrect.');
        }
        $newPassword = $this->field('newPassword');
        if (! $this->validPassword($newPassword)) {
            return $this->error('Use a new password between 8 and 128 characters.');
        }
        $db = db_connect();
        $saved = $db->table('users')->where('id', $id)->where('password_hash', $user['password_hash'])
            ->update(['password_hash' => password_hash($newPassword, PASSWORD_ARGON2ID)]);
        if (! $saved || $db->affectedRows() !== 1) {
            return $this->error('The password changed. Please sign in again.', 409);
        }
        (new EmailVerification())->clear();
        session()->regenerate(true);
        return $this->success($users);
    }

    public function passwordReset(string $action): ResponseInterface
    {
        if (session()->get('accountId') !== null) {
            return $this->error('Sign out before resetting a password.', 409);
        }

        $reset = new PasswordReset();
        $id = $this->field('id');
        $status = 200;
        $message = null;
        try {
            switch ($action) {
                case 'request':
                    $email = strtolower(trim($this->field('email')));
                    if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        throw new DomainException('Enter a valid email address.', 422);
                    }
                    (new EmailVerification())->clear();
                    $reset->request($email);
                    break;
                case 'resend':
                    $reset->resend($id);
                    break;
                case 'verify':
                    $reset->verify($id, trim($this->field('code')));
                    break;
                case 'complete':
                    $password = $this->field('newPassword');
                    if (! $this->validPassword($password)) {
                        throw new DomainException('Use a new password between 8 and 128 characters.', 422);
                    }
                    if ($password !== $this->field('confirmPassword')) {
                        throw new DomainException('The passwords do not match.', 422);
                    }
                    $reset->complete($id, $password);
                    (new EmailVerification())->clear();
                    session()->regenerate(true);
                    break;
                case 'cancel':
                    $reset->cancel($id);
                    break;
                default:
                    return $this->error('Page not found.', 404);
            }
        } catch (DomainException $error) {
            $status = $error->getCode();
            $message = $error->getMessage();
        } catch (Throwable) {
            log_message('error', 'EventsHub password reset could not complete the request.');
            $status = 503;
            $message = 'Password reset is temporarily unavailable. Please try again.';
        }

        $pending = $reset->status();
        $response = $this->response->noCache()->setStatusCode($status);
        if ($status === 429 && $pending !== null) {
            $response->setHeader('Retry-After', (string) $pending['retryAfter']);
        }
        return $response->setJSON([
            'ok' => $status === 200, 'error' => $message, 'reset' => $pending, 'csrf' => csrf_hash(),
        ]);
    }

    public function logout(): ResponseInterface
    {
        session()->destroy();
        return $this->response->noCache()->setJSON(['ok' => true, 'user' => null]);
    }

    private function field(string $name): string
    {
        $value = $this->request->getPost($name);
        return is_string($value) ? $value : '';
    }

    private function validPassword(string $password): bool
    {
        $length = mb_strlen($password);
        return $length >= 8 && $length <= 128;
    }

    private function startSession(int|string $id): void
    {
        (new EmailVerification())->clear();
        (new PasswordReset())->clear();
        session()->regenerate(true);
        session()->set('accountId', $id);
    }

    private function success(UserModel $users): ResponseInterface
    {
        return $this->response->noCache()->setJSON(['ok' => true, 'user' => $users->sessionProfile(), 'csrf' => csrf_hash()]);
    }

    private function verificationResponse(EmailVerification $verification, array $result): ResponseInterface
    {
        $pending = $verification->status();
        $response = $this->response->noCache()->setStatusCode($result['status']);
        if ($result['status'] === 429 && $pending !== null) {
            $response->setHeader('Retry-After', (string) $pending['retryAfter']);
        }
        return $response->setJSON([
            'ok'           => $result['status'] === 200,
            'error'        => $result['error'] ?? null,
            'verification' => $pending,
            'csrf'         => csrf_hash(),
        ]);
    }

    private function error(string $message, int $status = 422): ResponseInterface
    {
        return $this->response->noCache()->setStatusCode($status)->setJSON(['ok' => false, 'error' => $message, 'csrf' => csrf_hash()]);
    }
}
