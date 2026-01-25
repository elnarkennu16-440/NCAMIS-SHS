<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Enable error logging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', 'update_slots_error.log');

$servername = "localhost";
$username = "u572625467_group_v";
$password = "Northills_12345";
$dbname = "u572625467_northillscoa";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database connection failed."]);
    exit();
}

$requestMethod = $_SERVER["REQUEST_METHOD"];

if ($requestMethod !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method Not Allowed"]);
    exit();
}

$data = json_decode(file_get_contents("php://input"));

// Log the request data for debugging
error_log("Update Slots Request Data: " . json_encode($data));

// Validate required fields
if (empty($data->strand) || empty($data->grade) || empty($data->section) || empty($data->action)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Missing required fields: strand, grade, section, and action are required."]);
    exit();
}

// Validate action
if ($data->action !== 'decrease' && $data->action !== 'increase') {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid action. Only 'decrease' or 'increase' are allowed."]);
    exit();
}

try {
    // First, check if the strand record exists
    $checkStmt = $conn->prepare("SELECT slots FROM strands WHERE strand = ? AND grade = ? AND section = ?");
    if (!$checkStmt) {
        throw new Exception("Failed to prepare check statement: " . $conn->error);
    }
    
    $checkStmt->bind_param("sss", $data->strand, $data->grade, $data->section);
    $checkStmt->execute();
    $result = $checkStmt->get_result();
    
    if ($result->num_rows === 0) {
        error_log("No strand found matching: strand={$data->strand}, grade={$data->grade}, section={$data->section}");
        echo json_encode(["success" => false, "message" => "No matching strand found."]);
        $checkStmt->close();
        $conn->close();
        exit();
    }
    
    $row = $result->fetch_assoc();
    $currentSlots = intval($row['slots']);
    
    error_log("Current slots for strand {$data->strand}, grade {$data->grade}, section {$data->section}: {$currentSlots}");
    
    // Calculate new slots based on action
    if ($data->action === 'decrease') {
        if ($currentSlots <= 0) {
            echo json_encode(["success" => false, "message" => "Cannot decrease slots. No slots available."]);
            $checkStmt->close();
            $conn->close();
            exit();
        }
        $newSlots = $currentSlots - 1;
    } else { // increase
        $newSlots = $currentSlots + 1;
    }
    
    $checkStmt->close();
    
    // Update the slots
    $updateStmt = $conn->prepare("UPDATE strands SET slots = ? WHERE strand = ? AND grade = ? AND section = ?");
    if (!$updateStmt) {
        throw new Exception("Failed to prepare update statement: " . $conn->error);
    }
    
    $updateStmt->bind_param("isss", $newSlots, $data->strand, $data->grade, $data->section);
    
    if ($updateStmt->execute()) {
        if ($updateStmt->affected_rows > 0) {
            error_log("Successfully updated slots from {$currentSlots} to {$newSlots} for strand {$data->strand}");
            echo json_encode([
                "success" => true, 
                "message" => "Slots updated successfully.",
                "previous_slots" => $currentSlots,
                "new_slots" => $newSlots
            ]);
        } else {
            echo json_encode(["success" => false, "message" => "No rows were updated. Please check the strand details."]);
        }
    } else {
        throw new Exception("Failed to update slots: " . $updateStmt->error);
    }
    
    $updateStmt->close();
    
} catch (Exception $e) {
    error_log("Error in update_strand_slots.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "An error occurred while updating slots: " . $e->getMessage()]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>