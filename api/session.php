<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";
$user = currentPortalUser();

if ($user === null) {
    sendJson(401, ["success" => false, "message" => "Please sign in to continue."]);
}

$user = refreshStudentPortalSession($pdo, $user);
if (($user["role"] ?? null) === "admin") {
    $user = refreshStaffPortalSession($pdo, $user);
}

sendJson(200, ["success" => true, "user" => $user]);
