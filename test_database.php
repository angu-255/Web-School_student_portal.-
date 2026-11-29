
<?php
header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/config/database.php";

try {
    $pdo->query("SELECT 1");

    echo json_encode([
        "success" => true,
        "message" => "Database connection successful!"
    ]);
} catch (Throwable $exception) {
    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Database test failed."
    ]);
}
