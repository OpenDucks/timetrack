<?php
namespace Arbeitszeit\Mails\Provider;

use Arbeitszeit\Arbeitszeit;
use Arbeitszeit\Exceptions;
use Arbeitszeit\Mails\MailsProviderInterface;
use PHPMailer\PHPMailer\PHPMailer;
class PHPMailerMailsProvider implements MailsProviderInterface {

    private static $arbeit;
    private $ini;

    public function __construct(Arbeitszeit $arbeit, $user, $html = false){
        self::$arbeit = $arbeit;
        self::mail_init($user, $html);
    }

    public static function mail_init($user, $html){
        try {
            if (!self::$arbeit instanceof Arbeitszeit || !is_string($user) || $user === "") {
                Exceptions::error_rep("Cannot initialize mail without a valid username.");
                return false;
            }
            $userdata = self::$arbeit->benutzer()->get_user($user);
            if (!is_array($userdata) || !is_string($userdata["email"] ?? null)
                || !filter_var($userdata["email"], FILTER_VALIDATE_EMAIL)) {
                Exceptions::error_rep("Cannot initialize mail without a valid recipient.");
                return false;
            }
            $ini = self::$arbeit->get_app_ini()["smtp"] ?? null;
            if (!is_array($ini) || !isset($ini["host"], $ini["username"], $ini["password"], $ini["port"])) {
                Exceptions::error_rep("Cannot initialize mail without SMTP configuration.");
                return false;
            }
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $ini["host"];
            $mail->SMTPAuth = true;
            $mail->Username = $ini["username"];
            $mail->Password = $ini["password"];
            if(($ini["usessl"] ?? false) == true){
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }
            $mail->Port = $ini["port"];
            if (!$mail->setFrom($ini["username"], "TimeTrack")) {
                Exceptions::error_rep("Failed to set mail sender: " . $mail->ErrorInfo);
                return false;
            }

            $name = is_string($userdata["name"] ?? null) ? $userdata["name"] : "";
            $r = $mail->addAddress($userdata["email"], $name);
            if(!$r){
                Exceptions::error_rep("Failed to add recipient to mail: " . $mail->ErrorInfo);
                return false;
            }

            if($html == true){
                $mail->isHTML(true);
            }
        } catch(\Throwable $e){
            Exceptions::error_rep("Failed to initialize mail: " . $e->getMessage());
            return false;
        }

        return $mail;
    }

    public function send(array $mailData){
        try {
            if (!is_string($mailData["username"] ?? null) || !is_string($mailData["subject"] ?? null)
                || !is_string($mailData["body"] ?? null)) {
                Exceptions::error_rep("Cannot send mail with incomplete message data.");
                return false;
            }
            $mail = self::mail_init($mailData["username"], true);
            if (!$mail instanceof PHPMailer) {
                return false;
            }
            $mail->CharSet = "UTF-8";
            $mail->Encoding = "base64";
            $mail->Subject = $mailData["subject"];
            $mail->Body = $mailData["body"];
            $mail->isHTML(true);
            if (!$mail->send()) {
                Exceptions::error_rep("Failed to send mail: " . $mail->ErrorInfo);
                return false;
            }
            Exceptions::error_rep("Mail sent to user '{$mailData["username"]}'");
            return true;
        } catch(\Throwable $e){
            Exceptions::error_rep("Failed to send mail: " . $e->getMessage());
            return false;
        }
    }
}
