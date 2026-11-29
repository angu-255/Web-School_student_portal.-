<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);

    echo json_encode([
        "success" => false,
        "message" => "Not logged in."
    ]);

    exit;
}

$stmt = $pdo->query(
    "SELECT *
     FROM assignments
     ORDER BY due_date ASC"
);

$assignments = $stmt->fetchAll();

echo json_encode([
    "success" => true,
    "assignments" => $assignments
]);