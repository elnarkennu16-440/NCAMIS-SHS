<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// CORS headers
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

// Database connection setup
$servername = "localhost";
$username = "u572625467_group_v";
$password = "Northills_12345";
$dbname = "u572625467_northillscoa";

// Create the connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check the database connection
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    echo json_encode(["success" => false, "message" => "Database connection failed."]);
    exit();
}

// Get the POST data
$data = json_decode(file_get_contents("php://input"), true);

// Validate input
if (!isset($data['student_id']) || !isset($data['status'])) {
    echo json_encode(["success" => false, "message" => "Missing required parameters."]);
    exit();
}

$student_id = intval($data['student_id']);
$status = strtolower($data['status']);

// Map the UI status to database status - ONLY Enrolled, Drop, Transfer allowed
$db_status = '';
switch($status) {
    case 'enrolled':
        $db_status = 'APPROVE';
        break;
    case 'drop':
        $db_status = 'DROP';
        break;
    case 'transfer':
        $db_status = 'TRANSFER';
        break;
    default:
        echo json_encode(["success" => false, "message" => "Invalid status value. Only enrolled, drop, or transfer allowed."]);
        exit();
}

try {
    // Update the status in finalstep table (REMOVED updated_at)
    $sql = "UPDATE finalstep SET status = ? WHERE student_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $db_status, $student_id);
    
    if ($stmt->execute()) {
        echo json_encode([
            "success" => true, 
            "message" => "Status updated successfully",
            "student_id" => $student_id,
            "new_status" => $status,
            "db_status" => $db_status
        ]);
    } else {
        throw new Exception("Failed to update status: " . $stmt->error);
    }
    
    $stmt->close();
    
} catch (Exception $e) {
    error_log("Error updating status: " . $e->getMessage());
    echo json_encode(["success" => false, "message" => "Failed to update status: " . $e->getMessage()]);
}

$conn->close();
?>