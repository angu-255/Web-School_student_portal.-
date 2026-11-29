<?php

require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/../config/database.php";

$user = requirePortalUser();

if ($user["role"] === "admin") {
    $user = refreshStaffPortalSession($pdo, $user);
    if ($_SERVER["REQUEST_METHOD"] !== "GET") {
        sendJson(405, ["success" => false, "message" => "Staff can only view assignment submissions here."]);
    }
    if (!in_array($user["actualRole"], ["Administrator", "Head Teacher", "Class Teacher"], true)) {
        sendJson(403, ["success" => false, "message" => "Your staff role cannot view assignment submissions."]);
    }
    if ($user["actualRole"] === "Class Teacher" && empty($user["staffId"])) {
        sendJson(403, ["success" => false, "message" => "This teacher account is not linked to a staff record."]);
    }

    $sql = "SELECT submission.submission_id AS id,
                   assignment.title AS assignmentTitle,
                   student.admission_no AS admissionNo,
                   CONCAT(student.first_name, ' ', student.last_name) AS studentName,
                   submission.response,
                   submission.submitted_at AS submittedAt,
                   submission.updated_at AS updatedAt
            FROM assignment_submissions AS submission
            INNER JOIN assignment_view AS assignment ON assignment.assignment_id = submission.assignment_id
            INNER JOIN students AS student ON student.student_id = submission.student_id";
    $parameters = [];
    if ($user["actualRole"] === "Class Teacher") {
        $sql .= " INNER JOIN classes AS classroom ON classroom.class_id = student.class_id
                  WHERE classroom.class_teacher_id = ?";
        $parameters[] = $user["staffId"];
    }
    $sql .= " ORDER BY COALESCE(submission.updated_at, submission.submitted_at) DESC";
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    sendJson(200, ["success" => true, "submissions" => $statement->fetchAll()]);
}

if ($user["role"] !== "student") {
    sendJson(403, ["success" => false, "message" => "You do not have permission to access assignment submissions."]);
}

$studentId = (int)($user["studentId"] ?? 0);

if ($studentId < 1) {
    sendJson(403, ["success" => false, "message" => "Link your student account to school records before submitting assignments."]);
}

if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $statement = $pdo->prepare(
        "SELECT assignment_id AS assignmentId,
                response,
                submitted_at AS submittedAt,
                updated_at AS updatedAt
         FROM assignment_submissions
         WHERE student_id = ?"
    );
    $statement->execute([$studentId]);
    sendJson(200, ["success" => true, "submissions" => $statement->fetchAll()]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendJson(405, ["success" => false, "message" => "Use GET or POST for assignment submissions."]);
}

$data = json_decode(file_get_contents("php://input"), true);
$assignmentId = is_array($data)
    ? filter_var($data["assignmentId"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
$response = is_array($data) && is_string($data["response"] ?? null)
    ? trim($data["response"])
    : "";

if ($assignmentId === false || $response === "" || strlen($response) > 5000) {
    sendJson(400, ["success" => false, "message" => "Enter an assignment response of 1 to 5,000 characters."]);
}

$assignment = $pdo->prepare(
    "SELECT assignment.title, assignment.due_date
     FROM assignment_view AS assignment
     INNER JOIN students AS student ON student.class_id = assignment.class_id
     WHERE assignment.assignment_id = ?
       AND student.student_id = ?
       AND student.status = 'Active'
     LIMIT 1"
);
$assignment->execute([$assignmentId, $studentId]);
$assignmentDetails = $assignment->fetch();

if (!$assignmentDetails) {
    sendJson(404, ["success" => false, "message" => "This assignment is not available to your student account."]);
}

if ($assignmentDetails["due_date"] < date("Y-m-d")) {
    sendJson(409, ["success" => false, "message" => "The due date has passed, so this assignment can no longer be submitted."]);
}

try {
    $submission = $pdo->prepare(
        "INSERT INTO assignment_submissions (assignment_id, student_id, response)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE response = VALUES(response), updated_at = NOW()"
    );
    $submission->execute([$assignmentId, $studentId, $response]);

    $submitted = $pdo->prepare(
        "SELECT submitted_at AS submittedAt, updated_at AS updatedAt
         FROM assignment_submissions
         WHERE assignment_id = ? AND student_id = ?"
    );
    $submitted->execute([$assignmentId, $studentId]);
    $submissionDetails = $submitted->fetch();
} catch (PDOException $exception) {
    error_log("Assignment submission failed: " . $exception->getMessage());
    sendJson(500, ["success" => false, "message" => "The assignment response could not be saved."]);
}

sendJson(200, [
    "success" => true,
    "message" => "Assignment response submitted.",
    "assignmentId" => $assignmentId,
    "response" => $response,
    "submission" => $submissionDetails,
]);
