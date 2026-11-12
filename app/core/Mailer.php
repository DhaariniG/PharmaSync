<?php

// Sends the reset-password email through PHPMailer (approved library). If
// the library or mail settings are missing, sending just returns false.
class Mailer
{
    public static function available(): bool
    {
        // MAIL_ENABLED is false during development, so no page ever hangs
        // waiting for SMTP. Turn it on in config/config.php when real
        // credentials are in place.
        if (!MAIL_ENABLED) {
            return false;
        }

        return file_exists(__DIR__ . '/../../lib/PHPMailer/src/PHPMailer.php')
            && file_exists(__DIR__ . '/../../lib/PHPMailer/src/SMTP.php')
            && file_exists(__DIR__ . '/../../lib/PHPMailer/src/Exception.php');
    }

    public static function sendPasswordReset(string $email, string $name, string $resetUrl): bool
    {
        // Email is optional since the NIC change (Stage 5C): with no address
        // there is nothing to send, so skip quietly instead of failing in SMTP.
        // (Nothing calls this since Stage 5B; kept on purpose, decision C2.)
        if (trim($email) === '') {
            return false;
        }

        if (!self::available()) {
            error_log('Mailer error: sendPasswordReset skipped - MAIL_ENABLED is false or PHPMailer files are missing in lib/PHPMailer/src/');
            return false;
        }

        require_once __DIR__ . '/../../lib/PHPMailer/src/Exception.php';
        require_once __DIR__ . '/../../lib/PHPMailer/src/PHPMailer.php';
        require_once __DIR__ . '/../../lib/PHPMailer/src/SMTP.php';

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        try {
            $mail->CharSet    = 'UTF-8';
            $mail->isSMTP();
            $mail->Host       = MAIL_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = MAIL_USERNAME;
            $mail->Password   = MAIL_PASSWORD;
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = MAIL_PORT;

            $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
            $mail->addAddress($email, $name);

            $mail->isHTML(true);
            $mail->Subject = 'PharmaSync — Reset Your Password';
            $mail->Body    = "
                <h2>Password Reset Request</h2>
                <p>Hello " . htmlspecialchars($name) . ",</p>
                <p>We received a request to reset your password. Click the link below to set up a new password:</p>
                <p><a href='{$resetUrl}' style='padding: 10px 15px; background-color: #00bcd4; color: #fff; text-decoration: none; border-radius: 4px; display: inline-block;'>Reset Password</a></p>
                <p>This link expires in 1 hour. If you did not request this, please ignore this email.</p>
            ";
            $mail->AltBody = "Hello {$name},\n\nClick the link below to reset your password:\n{$resetUrl}\n\nThis link expires in 1 hour.";

            $mail->send();
            return true;
        } catch (\Throwable $e) {
            error_log('Mailer error: ' . $e->getMessage());
            return false;
        }
    }
}
