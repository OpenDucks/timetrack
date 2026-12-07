<?php
require_once $_SERVER["DOCUMENT_ROOT"] . "/api/v1/inc/arbeit.inc.php";

use Arbeitszeit\Arbeitszeit;
use Arbeitszeit\Auth;
use Arbeitszeit\Exceptions;
use Arbeitszeit\PasswordResetService;
use Arbeitszeit\Mails\Provider\PHPMailerMailsProvider;

$arbeitszeit = new Arbeitszeit;
$auth = new Auth;

$ini = $arbeitszeit->get_app_ini();
header("Cache-Control: no-store");
header("Referrer-Policy: no-referrer");

$method = $_SERVER["REQUEST_METHOD"] ?? "GET";
if ($method !== "GET" && $method !== "POST") {
    header("Allow: GET, POST");
    http_response_code(405);
    exit;
}

$resets = new PasswordResetService($arbeitszeit->db()->__get("connection"));
if ($method === "POST") {
    // Handle a completion attempt first; never authorize it with an email address.
    if (isset($_POST["password"]) || isset($_POST["token"]) || isset($_POST["auth"])) {
        $user = null;
        if (is_string($_POST["password"] ?? null) && is_string($_POST["token"] ?? null)) {
            try {
                $user = $resets->reset($_POST["token"], $_POST["password"]);
            } catch (\Throwable $error) {
                Exceptions::error_rep("Password reset failed; check database availability and migrations.");
            }
        }
        if ($user !== null) {
            // Notification failure must not undo or misreport a committed password change.
            try {
                $arbeitszeit->mails()->init(new PHPMailerMailsProvider($arbeitszeit, $user["username"]));
                $arbeitszeit->mails()->sendMail("PasswordChangedTemplate", $user);
            } catch (\Throwable $error) {
                Exceptions::error_rep("Could not send password-change notification.");
            }
        }
        $status = $user !== null ? "password_changed" : "password_change_failed";
        header("Location: /suite/login.php?" . $arbeitszeit->statusMessages()->URIBuilder($status), true, 303);
        exit;
    }

    if (is_string($_POST["email"] ?? null) && filter_var($_POST["email"], FILTER_VALIDATE_EMAIL)) {
        try {
            $username = $arbeitszeit->benutzer()->get_username_from_email($_POST["email"]);
            if (is_string($username)) {
                $auth->reset_password($username);
            }
        } catch (\Throwable $error) {
            Exceptions::error_rep("Could not process password-reset request.");
        }
    }
    // Same response for existing, unknown and malformed addresses.
    header("Location: /suite/login.php?" . $arbeitszeit->statusMessages()->URIBuilder("password_reset"), true, 303);
    exit;
}

$token = is_string($_GET["token"] ?? null) ? $_GET["token"] : "";
$validToken = false;
try {
    $validToken = $resets->findUser($token) !== null;
} catch (\Throwable $error) {
    Exceptions::error_rep("Could not validate password-reset link.");
}
if (!$validToken) {
    http_response_code(400);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Passwort zurücksetzen | <?= htmlspecialchars($ini["general"]["app_name"], ENT_QUOTES, "UTF-8"); ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&family=JetBrains+Mono&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/v8.css?v=1">
</head>
<body>
  <div class="animated-bg"></div>

  <main style="display:flex;justify-content:center;align-items:center;min-height:100vh;flex-direction:column;">
    <div class="card" style="max-width: 420px; width: 100%;">
      <h2 class="text-center">🔐 <?= $language["pw_reset_title"] ?? "Reset your password" ?></h2>
      <?php if ($validToken): ?>
      <p><?= $language["pw_reset_note"] ?? "Please enter your new password below (maximum 72 bytes)." ?></p>

      <form method="POST" action="/suite/actions/auth/reset.php">
        <input class="input" type="password" name="password" autocomplete="new-password" placeholder="<?= $language["pw_reset_placeholder"] ?? "New password"; ?>" required>
        <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, "UTF-8"); ?>">
        <button type="submit" name="reset" value="true"><?= $language["pw_reset_submit"] ?? "Submit" ?></button>
      </form>
      <?php else: ?>
      <p>This reset link is invalid or has expired. Please request a new link.</p>
      <a href="/suite/forgot_password.php">Request a password reset</a>
      <?php endif; ?>
    </div>
  </main>

  <?php include $_SERVER["DOCUMENT_ROOT"] . "/assets/gui/standard_footer.php"; ?>
</body>
</html>
