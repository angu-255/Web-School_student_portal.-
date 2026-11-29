<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendJson(405, ["success" => false, "message" => "Use POST to reset a password."]);
}

$data = json_decode(file_get_contents("php://input"), true);
$token = is_array($data) && is_string($data["token"] ?? null) ? trim($data["token"]) : "";
$password = is_array($data) && is_string($data["password"] ?? null) ? $data["password"] : "";
if (!preg_match("/\A[a-f0-9]{64}\z/i", $token) || strlen($password) < 8 || strlen($password) > 128) {
    sendJson(400, ["success" => false, "message" => "Use a valid reset link and a password between 8 and 128 characters."]);
}

try {
    $pdo->beginTransaction();
    $findToken = $pdo->prepare(
        "SELECT token_id, account_type, account_id
         FROM portal_password_reset_tokens
         WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()
         LIMIT 1 FOR UPDATE"
    );
    $findToken->execute([hash("sha256", $token)]);
    $reset = $findToken->fetch();
    if (!$reset) {
        $pdo->rollBack();
        sendJson(400, ["success" => false, "message" => "This reset link is invalid or has expired. Request a new one."]);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    if ($reset["account_type"] === "student") {
        $updateAccount = $pdo->prepare(
            "UPDATE student_accounts SET password_hash = ?
             WHERE account_id = ? AND is_active = 1"
        );
    } else {
        $updateAccount = $pdo->prepare(
            "UPDATE users SET password_hash = ?
             WHERE user_id = ? AND is_active = 1
               AND role IN ('Administrator', 'Head Teacher', 'Portal Officer', 'Class Teacher')"
        );
    }
    $updateAccount->execute([$passwordHash, $reset["account_id"]]);
    if ($updateAccount->rowCount() !== 1) {
        $pdo->rollBack();
        sendJson(400, ["success" => false, "message" => "This reset link is invalid or has expired. Request a new one."]);
    }

    $consumeTokens = $pdo->prepare(
        "UPDATE portal_password_reset_tokens
         SET used_at = NOW()
         WHERE account_type = ? AND account_id = ? AND used_at IS NULL"
    );
    $consumeTokens->execute([$reset["account_type"], $reset["account_id"]]);
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Password reset failed: " . $exception->getMessage());
    sendJson(500, ["success" => false, "message" => "The password could not be updated. Please try again."]);
}

sendJson(200, ["success" => true, "message" => "Your password has been updated. You can now sign in."]);