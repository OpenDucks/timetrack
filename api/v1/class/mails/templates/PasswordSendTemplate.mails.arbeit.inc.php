<?php

namespace Arbeitszeit\Mails\Templates;

use Arbeitszeit\Mails\MailsTemplateInterface;
use Arbeitszeit\Arbeitszeit;
use Arbeitszeit\Exceptions;
use Arbeitszeit\Mails\MailTemplateData;

class PasswordSendTemplate implements MailsTemplateInterface {
    public function render(array $data): MailTemplateData {
            $arbeit = new Arbeitszeit();
            $i18n = $arbeit->i18n();
            $loc = $i18n->loadLanguage(null, "emails/password_send");
            $base_url = Arbeitszeit::get_app_ini()["general"]["base_url"];
            $password = $data["password"];
            $type = $data["type"] ?? 0;
            $conn = $arbeit->db();
            $sql = "SELECT * FROM `users` WHERE username = ?;";
            $res = $conn->sendQuery($sql);
            $res->execute([$data["username"]]);
            $count = $res->rowCount();
            $ii = Arbeitszeit::get_app_ini()["general"]["app_name"];

            if($count == 1){
                $data = $res->fetch(\PDO::FETCH_ASSOC);
            } else {
                Exceptions::error_rep("An error occurred while fetching user data from database for user '{$data["username"]}'. See previous message for more information.");
                throw new \RuntimeException("Could not find password mail recipient.");
            }
            $subject = "{$loc["subject"]} | {$ii}";
            if($type == 1){
                $password = "{$loc["note"]}";
            }
            $text = <<< DATA
            <p>{$loc["greetings"]} {$data["name"]},</p>

            <p>{$loc["message"]}: https://{$base_url}/</p>

            <p>{$loc["password"]}: "{$password}"</p>

            <br>
            <p>{$loc["end"]}</p>
            <br>
            <b>({$loc["noreply"]})</b>

            <hr>

            <i>{$loc["gdpr"]}: https://{$base_url}/privacy_policy</i>
            <br>
            <span style="color:red"><b>{$loc["confidential"]}</b></span>

        DATA;
        return new MailTemplateData($subject, $text, $data["username"]);
    }
}
