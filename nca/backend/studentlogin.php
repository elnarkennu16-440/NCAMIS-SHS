<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$servername = "localhost";
$username = "u572625467_group_v";  // Your Hostinger database username
$password = "Northills_12345";   // Replace with your actual password
$dbname = "u572625467_northillscoa";  // Your Hostinger database name

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    echo json_encode(["success" => false, "message" => "Database connection failed."]);
    exit();
}

$data = json_decode(file_get_contents("php://input"));

if (!$data || !isset($data->user_id) || !isset($data->password)) {
    echo json_encode(["success" => false, "message" => "Incomplete data provided."]);
    exit();
}

$user_id = $conn->real_escape_string($data->user_id);
$password = $conn->real_escape_string($data->password);

// Validate user_id and password, and check status from finalstep table
$query = "
    SELECT e.student_id, f.status 
    FROM enrolledstudent e
    LEFT JOIN finalstep f ON e.student_id = f.student_id
    WHERE e.user_id = ? AND e.password = ?
";

$stmt = $conn->prepare($query);
$stmt->bind_param("ss", $user_id, $password);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
    $stmt->bind_result($student_id, $status);
    $stmt->fetch();

    // Check if status is DROP or TRANSFER
    if ($status === 'DROP' || $status === 'DROPPED') {
        echo json_encode([
            "success" => false,
            "message" => "Access denied. This student has been dropped from the system. Please contact the registrar's office for more information."
        ]);
    } elseif ($status === 'TRANSFER' || $status === 'TRANSFERRED') {
        echo json_encode([
            "success" => false,
            "message" => "Access denied. This student has been transferred. Please contact the registrar's office for assistance."
        ]);
    } elseif ($status === 'GRADUATED' || $status === 'GRADUATE') {
        echo json_encode([
            "success" => false,
            "message" => "Access denied. This student has already graduated. The system is no longer accessible. Please contact the administrator for assistance."
        ]);
    } elseif ($status === 'APPROVE' || $status === 'APPROVED') {
        // Status is approved, allow login
        echo json_encode([
            "success" => true,
            "message" => "Login successful.",
            "student_id" => $student_id
        ]);
    } else {
        // Status is null or other value (student not in finalstep table yet or pending)
        echo json_encode([
            "success" => false,
            "message" => "Your enrollment is still pending approval. Please contact the registrar's office for updates on your enrollment status."
        ]);
    }
} else {
    echo json_encode([
        "success" => false,
        "message" => "Invalid credentials. Please check your username and password."
    ]);
}

$stmt->close();
$conn->close();
?>