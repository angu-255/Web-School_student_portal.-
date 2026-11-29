<?php

$databaseHost = getenv("SCHOOL_DB_HOST") ?: "127.0.0.1";
$databaseName = getenv("SCHOOL_DB_NAME") ?: "school_student_portal_db";
$databaseUser = getenv("SCHOOL_DB_USER") ?: "root";
$databasePassword = getenv("SCHOOL_DB_PASSWORD") ?: "";

try {
    $pdo = new PDO(
        "mysql:host={$databaseHost};dbname={$databaseName};charset=utf8mb4",
        $databaseUser,
        $databasePassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $exception) {
    error_log("School portal database connection failed: " . $exception->getMessage());
    http_response_code(503);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode([
        "success" => false,
        "message" => "The school database is unavailable. Check the XAMPP MySQL service and database settings."
    ]);
    exit;
}
