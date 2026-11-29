<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendJson(405, ["success" => false, "message" => "Use POST to sign in."]);
}

$data = json_decode(file_get_contents("php://input"), true);
$rawUsername = is_array($data) && is_string($data["username"] ?? null)
    ? trim($data["username"])
    : "";
$rawEmail = is_array($data) && is_string($data["email"] ?? null)
    ? strtolower(trim($data["email"]))
    : "";
$rawIdentifier = is_array($data) && is_string($data["identifier"] ?? null)
    ? trim($data["identifier"])
    : "";
$password = is_array($data) && is_string($data["password"] ?? null) ? $data["password"] : "";
$requestedRole = is_array($data)
    ? strtolower(trim((string)($data["role"] ?? "")))
    : "";
$username = $rawUsername !== "" ? $rawUsername : $rawIdentifier;
$email = $rawEmail !== "" ? $rawEmail : "";
$studentIdentity = $email !== "" ? $email : $username;
if ($email === "" && filter_var($studentIdentity, FILTER_VALIDATE_EMAIL) !== false) {
    $studentIdentity = strtolower($studentIdentity);
}

if (
    $studentIdentity === ""
    || strlen($studentIdentity) > 254
    || $password === ""
    || strlen($password) > 128
) {
    sendJson(400, ["success" => false, "message" => "Enter a valid sign-in and password."]);
}

if ($requestedRole === "student") {
    $studentLoginByEmail = filter_var($studentIdentity, FILTER_VALIDATE_EMAIL) !== false;
    $identityColumn = $studentLoginByEmail ? "account.email" : "account.username";
    $stmt = $pdo->prepare(
        "SELECT
            account.account_id,
            account.student_id,
            account.username,
            account.email,
            account.password_hash,
            COALESCE(
                NULLIF(account.display_name, ''),
                NULLIF(CONCAT_WS(' ', student.first_name, student.last_name), '')
            ) AS display_name
         FROM student_accounts AS account
         LEFT JOIN students AS student ON student.student_id = account.student_id
         WHERE {$identityColumn} = ?
           AND account.is_active = 1
           AND (account.student_id IS NULL OR student.status = 'Active')
         LIMIT 1"
    );
    $stmt->execute([$studentIdentity]);
    $account = $stmt->fetch();

    if (!$account || !password_verify($password, $account["password_hash"])) {
        sendJson(401, ["success" => false, "message" => "The username, password, or account type is incorrect."]);
    }

    $user = [
        "id" => (int)$account["account_id"],
        "email" => $account["email"],
        "username" => $account["username"],
        "name" => $account["display_name"],
        "role" => "student",
        "actualRole" => "Student",
        "studentId" => $account["student_id"] === null ? null : (int)$account["student_id"],
    ];
    $update = $pdo->prepare("UPDATE student_accounts SET last_login = NOW() WHERE account_id = ?");
    $update->execute([$user["id"]]);
} elseif ($requestedRole === "admin") {
    if ($username === "" || strlen($username) > 50) {
        sendJson(400, ["success" => false, "message" => "Enter a valid username and password."]);
    }

    $stmt = $pdo->prepare(
        "SELECT user_id, username, password_hash, full_name, role, linked_id
         FROM users
         WHERE username = ?
           AND is_active = 1
                     AND role IN ('Administrator', 'Head Teacher', 'Portal Officer', 'Class Teacher')
         LIMIT 1"
    );
    $stmt->execute([$username]);
    $account = $stmt->fetch();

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
} else {
    sendJson(400, ["success" => false, "message" => "Choose Student or Admin before signing in."]);
}

session_regenerate_id(true);
$_SESSION["portal_user"] = $user;
$_SESSION["user_id"] = $user["id"];
$_SESSION["student_id"] = $user["studentId"];
$_SESSION["username"] = $user["username"];
$_SESSION["role"] = $user["role"];

sendJson(200, [
    "success" => true,
    "message" => "Login successful.",
    "user" => $user,
]);
