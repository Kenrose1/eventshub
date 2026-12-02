<?php

namespace App\Libraries;

use Config\Email;
use Throwable;

class VerificationMailer
{
    public function send(string $recipient, string $code, bool $passwordReset = false): bool
    {
        $config = config(Email::class);
        if ($config->protocol !== 'smtp' || $config->fromEmail === '' || $config->SMTPHost === '') {
            log_message('error', 'EventsHub verification email requires SMTP configuration.');
            return false;
        }

        try {
            $email = service('email', $config, false);
            $email->setFrom($config->fromEmail, $config->fromName ?: 'EventsHub');
            $email->setTo($recipient);
            $purpose = $passwordReset ? 'password reset' : 'verification';
            $email->setSubject("Your EventsHub {$purpose} code");
            $email->setMailType('html');

            // Embed the logo so the email doesn't depend on an externally hosted image.
            $logoPath = FCPATH . 'images/eventshub-mark.png';
            $logoCid = $email->attach($logoPath, 'inline') === false ? false : $email->setAttachmentCID($logoPath);
            $expiry = $passwordReset ? 'This code expires in 10 minutes.' : 'This code expires in 2 minutes.';
            $ignore = 'If you did not request this code, you can ignore this email.';

            $email->setMessage(view('emails/verification', [
                'logoCid' => $logoCid,
                'code'    => $code,
                'expiry'  => $expiry,
                'ignore'  => $ignore,
                'heading' => $passwordReset ? 'Reset your password' : 'Verify your email',
                'instructions' => $passwordReset
                    ? 'Enter this code in EventsHub to reset your password.'
                    : 'Enter this code in EventsHub to verify your email address.',
            ], ['saveData' => false]));
            $email->setAltMessage("Your EventsHub {$purpose} code is {$code}.\n\n{$expiry}\n{$ignore}");
            if ($email->send()) {
                return true;
            }
        } catch (Throwable) {
            // The SMTP debugger can include the message and authentication exchange.
        }

        log_message('error', 'EventsHub verification email could not be sent.');
        return false;
    }
}
