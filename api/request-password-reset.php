<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendJson(405, ["success" => false, "message" => "Use POST to request a password reset."]);
}

$data = json_decode(file_get_contents("php://input"), true);
$role = is_array($data) && is_string($data["role"] ?? null) ? strtolower(trim($data["role"])) : "";
$identifier = is_array($data) && is_string($data["identifier"] ?? null) ? trim($data["identifier"]) : "";
if (!in_array($role, ["student", "admin"], true) || $identifier === "" || strlen($identifier) > 254) {
    sendJson(400, ["success" => false, "message" => "Enter a valid account type and email or username."]);
}

$responseMessage = "If an active account matches those details, a reset link will be sent to the email address on file.";
$ipAddress = inet_pton($_SERVER["REMOTE_ADDR"] ?? "") ?: inet_pton("0.0.0.0");

try {
    $cleanup = $pdo->prepare(
        "DELETE FROM portal_password_reset_requests
         WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)"
    );
    $cleanup->execute();

    $recordRequest = $pdo->prepare("INSERT INTO portal_password_reset_requests (ip_address) VALUES (?)");
    $recordRequest->execute([$ipAddress]);
    $recentRequests = $pdo->prepare(
        "SELECT COUNT(*) FROM portal_password_reset_requests
         WHERE ip_address = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)"
    );
    $recentRequests->execute([$ipAddress]);
    if ((int)$recentRequests->fetchColumn() > 5) {
        sendJson(202, ["success" => true, "message" => $responseMessage]);
    }

    if ($role === "student") {
        $lookup = $pdo->prepare(
            "SELECT account.account_id AS account_id, account.email AS email
             FROM student_accounts AS account
             LEFT JOIN students AS student ON student.student_id = account.student_id
             WHERE (account.username = ? OR LOWER(account.email) = ?)
               AND account.is_active = 1
               AND (account.student_id IS NULL OR student.status = 'Active')
               AND account.email IS NOT NULL AND account.email <> ''
             LIMIT 1"
        );
        $lookup->execute([$identifier, strtolower($identifier)]);
        $accountType = "student";
    } else {
        $lookup = $pdo->prepare(
            "SELECT portal.user_id AS account_id, staff.email AS email
             FROM users AS portal
             INNER JOIN staff ON staff.staff_id = portal.linked_id
             WHERE (portal.username = ? OR LOWER(staff.email) = ?)
               AND portal.is_active = 1
               AND portal.role IN ('Administrator', 'Head Teacher', 'Portal Officer', 'Class Teacher')
               AND staff.email IS NOT NULL AND staff.email <> ''
             ORDER BY portal.user_id DESC
             LIMIT 1"
        );
        $lookup->execute([$identifier, strtolower($identifier)]);
        $accountType = "staff";
    }

    $account = $lookup->fetch();
    if ($account) {
        $invalidate = $pdo->prepare(
            "UPDATE portal_password_reset_tokens
             SET used_at = NOW()
             WHERE account_type = ? AND account_id = ? AND used_at IS NULL"
        );
        $invalidate->execute([$accountType, $account["account_id"]]);

        $token = bin2hex(random_bytes(32));
        $saveToken = $pdo->prepare(
            "INSERT INTO portal_password_reset_tokens (account_type, account_id, token_hash, expires_at)
             VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))"
        );
        $saveToken->execute([$accountType, $account["account_id"], hash("sha256", $token)]);

        $frontendUrl = rtrim(getenv("PORTAL_FRONTEND_URL") ?: "http://localhost:5173", "/");
        $resetLink = $frontendUrl . "/reset-password?token=" . rawurlencode($token);
        $fromAddress = getenv("PORTAL_MAIL_FROM") ?: "no-reply@localhost";
        if (!filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            $fromAddress = "no-reply@localhost";
        }
        $subject = "Reset your School Student Portal password";
        $body = "A password reset was requested for your School Student Portal account.\n\n"
            . "Use this link within 30 minutes to choose a new password:\n{$resetLink}\n\n"
            . "If you did not request this change, you can ignore this email.";
        $headers = "From: School Student Portal <{$fromAddress}>\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n";
        if (!mail($account["email"], $subject, $body, $headers)) {
            error_log("Password reset email could not be delivered.");
        }
    }
} catch (Throwable $exception) {
    error_log("Password reset request failed: " . $exception->getMessage());
    sendJson(500, ["success" => false, "message" => "The request could not be processed. Please try again later."]);
}

sendJson(202, ["success" => true, "message" => $responseMessage]);