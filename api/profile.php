<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

$user = requirePortalRole("student");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendJson(405, ["success" => false, "message" => "Use POST to update your profile."]);
}

$data = json_decode(file_get_contents("php://input"), true);
$name = is_array($data) && is_string($data["name"] ?? null) ? trim($data["name"]) : "";
$email = is_array($data) && is_string($data["email"] ?? null)
    ? strtolower(trim($data["email"]))
    : "";

if ($name === "" || strlen($name) > 100) {
    sendJson(400, ["success" => false, "message" => "Enter a name between 1 and 100 characters."]);
}

if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendJson(400, ["success" => false, "message" => "Enter a valid email address."]);
}

try {
    $account = $pdo->prepare(
        "SELECT student_id FROM student_accounts
         WHERE account_id = ? AND is_active = 1
         LIMIT 1"
    );
    $account->execute([$user["id"]]);
    $accountStudentId = $account->fetchColumn();
    if ($accountStudentId === false) {
        sendJson(404, ["success" => false, "message" => "The student account is not available."]);
    }

    $update = $pdo->prepare(
        "UPDATE student_accounts
         SET display_name = ?, email = ?, updated_at = NOW()
         WHERE account_id = ?"
    );
    $update->execute([$name, $email, $user["id"]]);
    $_SESSION["portal_user"]["name"] = $name;
    $user["name"] = $name;

    $_SESSION["portal_user"]["email"] = $email;
    $user["email"] = $email;
} catch (PDOException $exception) {
    if ($exception->getCode() === "23000") {
        sendJson(409, ["success" => false, "message" => "That email address is already in use."]);
    }

    error_log("Student profile update failed: " . $exception->getMessage());
    sendJson(500, ["success" => false, "message" => "Your profile could not be updated."]);
}

sendJson(200, ["success" => true, "message" => "Profile updated.", "user" => $user]);
