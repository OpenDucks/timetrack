<?php

namespace Arbeitszeit\Mails\Templates;

use Arbeitszeit\Mails\MailsTemplateInterface;
use Arbeitszeit\Arbeitszeit;
use Arbeitszeit\Exceptions;
use Arbeitszeit\Mails\MailTemplateData;
use Arbeitszeit\PasswordResetService;

class PasswordResetTemplate implements MailsTemplateInterface {
    public function render(array $data): MailTemplateData {
            $token = $data["token"] ?? null;
            if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
                throw new \InvalidArgumentException("A server-issued password reset token is required.");
            }
            $arbeit = new Arbeitszeit();
            $i18n = $arbeit->i18n();
            $loc = $i18n->loadLanguage(null, "emails/password_reset");
            $base_url = Arbeitszeit::get_app_ini()["general"]["base_url"];
            $ii = Arbeitszeit::get_app_ini()["general"]["app_name"];
            $conn = $arbeit->db();
            $sql = "SELECT * FROM `users` WHERE username = ?;";
            $res = $conn->sendQuery($sql);
            $res->execute([$data["username"]]);
            $count = $res->rowCount();

            if($count == 1){
                $data = $res->fetch(\PDO::FETCH_ASSOC);
            } else {
                Exceptions::error_rep("An error occurred while fetching user data from database for user '{$data["username"]}'. See previous message for more information.");
                throw new \RuntimeException("Could not find password reset recipient.");
            }
            // base_url is configured without a scheme; never derive this from the Host header.
            $resetUrl = "https://" . rtrim($base_url, "/") . "/suite/actions/auth/reset.php?token=" . rawurlencode($token);
            $resetUrl = htmlspecialchars($resetUrl, ENT_QUOTES, "UTF-8");
            $name = htmlspecialchars($data["name"], ENT_QUOTES, "UTF-8");
            $securityNote = str_replace('{minutes}', (string) (PasswordResetService::TOKEN_TTL / 60), $loc["security_note"]);
            $subject = "{$loc["subject"]} | {$ii}";
            $text = <<< DATA

            {$loc["greetings"]} {$name},

            {$loc["message"]}

            <p>{$loc["note"]}</p>

            Link: <a href="{$resetUrl}">{$resetUrl}</a>

            <p><b>{$securityNote}</b></p>

        DATA;
        return new MailTemplateData($subject, $text, $data["username"]);
    }
}
