<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendJson(405, ["success" => false, "message" => "Use POST to sign in."]);
}

$data = json_decode(file_get_contents("php://input"), true);
$username = is_array($data) && is_string($data["username"] ?? null)
    ? trim($data["username"])
    : "";
$password = is_array($data) && is_string($data["password"] ?? null)
    ? $data["password"]    : "";

if ($username === "" || strlen($username) > 50 || $password === "" || strlen($password) > 128) {
    sendJson(400, ["success" => false, "message" => "Enter a valid username and password."]);
}

$statement = $pdo->prepare(
    "SELECT user_id, username, password_hash, full_name, role, linked_id
     FROM users
     WHERE username = ?
       AND is_active = 1
       AND role IN ('Administrator', 'Head Teacher', 'Portal Officer', 'Class Teacher')
     LIMIT 1"
);
$statement->execute([$username]);
$account = $statement->fetch();

if (!$account || !password_verify($password, $account["password_hash"])) {
    sendJson(401, ["success" => false, "message" => "The username, password, or account type is incorrect."]);
}

$user = [
    "id" => (int)$account["user_id"],
    "email" => null,
    "username" => $account["username"],
    "name" => $account["full_name"],
    "role" => "admin",
    "actualRole" => $account["role"],
    "staffId" => $account["linked_id"] === null ? null : (int)$account["linked_id"],
    "studentId" => null,
];

$update = $pdo->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
$update->execute([$user["id"]]);

session_regenerate_id(true);
$_SESSION["portal_user"] = $user;
$_SESSION["user_id"] = $user["id"];
$_SESSION["student_id"] = null;
$_SESSION["username"] = $user["username"];
$_SESSION["role"] = $user["role"];

sendJson(200, [
    "success" => true,
    "message" => "Login successful.",
    "user" => $user,
]);
