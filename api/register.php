<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendJson(405, ["success" => false, "message" => "Use POST to create a student account."]);
}

$data = json_decode(file_get_contents("php://input"), true);
$name = is_array($data) && is_string($data["name"] ?? null) ? trim($data["name"]) : "";
$email = is_array($data) && is_string($data["email"] ?? null)
    ? strtolower(trim($data["email"]))
    : "";
$password = is_array($data) && is_string($data["password"] ?? null) ? $data["password"] : "";

if ($name === "" || strlen($name) > 100) {
    sendJson(400, ["success" => false, "message" => "Enter your full name as it appears in the school record."]);
}

if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendJson(400, ["success" => false, "message" => "Enter a valid email address."]);
}

if (strlen($password) < 5 || strlen($password) > 10) {
    sendJson(400, ["success" => false, "message" => "Use a password between 5 and 10 characters."]);
}

try {
    $username = "portal_" . bin2hex(random_bytes(12));
    $insert = $pdo->prepare(
        "INSERT INTO student_accounts
            (student_id, username, email, display_name, password_hash, must_change_password, is_active)
         VALUES (NULL, ?, ?, ?, ?, 0, 1)"
    );
    $insert->execute([
        $username,
        $email,
        $name,
        password_hash($password, PASSWORD_DEFAULT),
    ]);

    $accountId = (int)$pdo->lastInsertId();

    $user = [
        "id" => $accountId,
        "email" => $email,
        "username" => $username,
        "name" => $name,
        "role" => "student",
        "actualRole" => "Student",
        "studentId" => null,
    ];
    session_regenerate_id(true);
    $_SESSION["portal_user"] = $user;
    $_SESSION["user_id"] = $user["id"];
    $_SESSION["student_id"] = $user["studentId"];
    $_SESSION["username"] = $user["username"];
    $_SESSION["role"] = $user["role"];

    sendJson(201, [
        "success" => true,
        "message" => "Student account created.",
        "user" => $user,
    ]);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($exception->getCode() === "23000") {
        sendJson(409, ["success" => false, "message" => "An account with this email address already exists."]);
    }

    error_log("Student account registration failed: " . $exception->getMessage());
    sendJson(500, ["success" => false, "message" => "The account could not be created. Please try again."]);
}
