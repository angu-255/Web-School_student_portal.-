<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

$configuredKey = getenv("ADMIN_SETUP_KEY");
$setupEnabled = is_string($configuredKey) && strlen($configuredKey) >= 32;

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $hasActiveUser = (int)$pdo->query(
        "SELECT COUNT(*) FROM users WHERE is_active = 1"
    )->fetchColumn() > 0;

    sendJson(200, [
        "success" => true,
        "configured" => $setupEnabled,
        "available" => $setupEnabled && !$hasActiveUser,
    ]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendJson(405, ["success" => false, "message" => "Use GET or POST for first-administrator setup."]);
}

if (!$setupEnabled) {
    sendJson(503, [
        "success" => false,
        "message" => "First-administrator setup is unavailable. Configure ADMIN_SETUP_KEY with at least 32 characters.",
    ]);
}

$data = json_decode(file_get_contents("php://input"), true);
$name = is_array($data) && is_string($data["name"] ?? null) ? trim($data["name"]) : "";
$username = is_array($data) && is_string($data["username"] ?? null) ? trim($data["username"]) : "";
$password = is_array($data) && is_string($data["password"] ?? null) ? $data["password"] : "";
$candidateKey = is_array($data) && is_string($data["setupKey"] ?? null) ? $data["setupKey"] : "";

if (!hash_equals($configuredKey, $candidateKey)) {
    sendJson(403, ["success" => false, "message" => "The administrator setup key is incorrect."]);
}

if ($name === "" || strlen($name) > 100) {
    sendJson(400, ["success" => false, "message" => "Enter a name between 1 and 100 characters."]);
}

if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
    sendJson(400, ["success" => false, "message" => "Use a username of 3 to 50 letters, numbers, dots, dashes, or underscores."]);
}

if (strlen($password) < 12 || strlen($password) > 128) {
    sendJson(400, ["success" => false, "message" => "Use an administrator password between 12 and 128 characters."]);
}

$lockName = "school_portal_first_admin_setup";
$lockStatement = $pdo->prepare("SELECT GET_LOCK(?, 5)");
$lockStatement->execute([$lockName]);
if ((string)$lockStatement->fetchColumn() !== "1") {
    sendJson(503, ["success" => false, "message" => "Administrator setup is busy. Please try again."]);
}

$newUser = null;
$setupError = null;

try {
    $pdo->beginTransaction();
    $hasActiveUser = (int)$pdo->query(
        "SELECT COUNT(*) FROM users WHERE is_active = 1"
    )->fetchColumn() > 0;

    if ($hasActiveUser) {
        $pdo->rollBack();
        $setupError = ["status" => 409, "message" => "An active school administrator account already exists."];
    } else {
        $insert = $pdo->prepare(
            "INSERT INTO users (username, password_hash, full_name, role, is_active)
             VALUES (?, ?, ?, 'Administrator', 1)"
        );
        $insert->execute([$username, password_hash($password, PASSWORD_DEFAULT), $name]);
        $userId = (int)$pdo->lastInsertId();
        $pdo->commit();

        $newUser = [
            "id" => $userId,
            "email" => null,
            "username" => $username,
            "name" => $name,
            "role" => "admin",
            "actualRole" => "Administrator",
            "studentId" => null,
        ];
    }
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($exception->getCode() === "23000") {
        $setupError = ["status" => 409, "message" => "That administrator username is already in use."];
    } else {
        error_log("First administrator setup failed: " . $exception->getMessage());
        $setupError = ["status" => 500, "message" => "The administrator account could not be created."];
    }
} finally {
    $releaseLock = $pdo->prepare("SELECT RELEASE_LOCK(?)");
    $releaseLock->execute([$lockName]);
}

if ($setupError !== null) {
    sendJson($setupError["status"], ["success" => false, "message" => $setupError["message"]]);
}

session_regenerate_id(true);
$_SESSION["portal_user"] = $newUser;
$_SESSION["user_id"] = $newUser["id"];
$_SESSION["student_id"] = null;
$_SESSION["username"] = $newUser["username"];
$_SESSION["role"] = $newUser["role"];

sendJson(201, [
    "success" => true,
    "message" => "Administrator account created.",
    "user" => $newUser,
]);
