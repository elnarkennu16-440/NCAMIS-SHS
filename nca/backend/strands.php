<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Enable error logging
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors to users
ini_set('log_errors', 1);
ini_set('error_log', 'strands_error.log'); // Log errors to a file

$servername = "localhost";
$username = "u572625467_group_v";  // Your Hostinger database username
$password = "Northills_12345";   // Replace with your actual password
$dbname = "u572625467_northillscoa";  // Your Hostinger database name

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database connection failed."]);
    exit();
}

$requestMethod = $_SERVER["REQUEST_METHOD"];
$data = json_decode(file_get_contents("php://input"));

// Log the request method and data for debugging
error_log("Request Method: $requestMethod");
if ($data) {
    error_log("Request Data: " . json_encode($data));
}

switch ($requestMethod) {
    case "GET":
        $sql = "SELECT * FROM strands";
        $result = $conn->query($sql);
        
        if (!$result) {
            error_log("Query Error: " . $conn->error);
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Error fetching strands: " . $conn->error]);
            break;
        }
        
        $strands = [];
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $strands[] = $row;
            }
        }
        echo json_encode($strands);
        break;

    case "POST":
        if (!empty($data->strand) && !empty($data->description) && !empty($data->start) && !empty($data->end) && !empty($data->curriculum) && !empty($data->grade) && !empty($data->slots)) {
            // Validate slots is a positive integer
            if (!is_numeric($data->slots) || intval($data->slots) <= 0) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Slots must be a positive number."]);
                break;
            }
            
            $stmt = $conn->prepare("INSERT INTO strands (strand, description, section, start, end, curriculum, grade, slots) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            
            if (!$stmt) {
                error_log("Prepare Error: " . $conn->error);
                http_response_code(500);
                echo json_encode(["success" => false, "message" => "Failed to prepare statement: " . $conn->error]);
                break;
            }
            
            $stmt->bind_param("sssssssi", $data->strand, $data->description, $data->section, $data->start, $data->end, $data->curriculum, $data->grade, $data->slots);
            
            if ($stmt->execute()) {
                echo json_encode(["success" => true, "message" => "Strand added successfully."]);
            } else {
                error_log("Execute Error: " . $stmt->error);
                http_response_code(500);
                echo json_encode(["success" => false, "message" => "Failed to add strand: " . $stmt->error]);
            }
            $stmt->close();
        } else {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Invalid data for strand. All fields including slots are required."]);
        }
        break;

    case "PUT":
        if (!empty($data->strand_id) && !empty($data->strand) && !empty($data->description) && !empty($data->start) && !empty($data->end) && !empty($data->curriculum) && !empty($data->grade) && !empty($data->slots)) {
            // Validate slots is a positive integer
            if (!is_numeric($data->slots) || intval($data->slots) <= 0) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Slots must be a positive number."]);
                break;
            }
            
            $stmt = $conn->prepare("UPDATE strands SET strand = ?, description = ?, section = ?, start = ?, end = ?, curriculum = ?, grade = ?, slots = ? WHERE strand_id = ?");
            
            if (!$stmt) {
                error_log("Prepare Error: " . $conn->error);
                http_response_code(500);
                echo json_encode(["success" => false, "message" => "Failed to prepare statement: " . $conn->error]);
                break;
            }
            
            $stmt->bind_param("sssssssii", $data->strand, $data->description, $data->section, $data->start, $data->end, $data->curriculum, $data->grade, $data->slots, $data->strand_id);
            
            if ($stmt->execute()) {
                echo json_encode(["success" => true, "message" => "Strand updated successfully."]);
            } else {
                error_log("Execute Error: " . $stmt->error);
                http_response_code(500);
                echo json_encode(["success" => false, "message" => "Failed to update strand: " . $stmt->error]);
            }
            $stmt->close();
        } else {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Invalid data for update. All fields including slots are required."]);
        }
        break;

    case "DELETE":
        if (!empty($data->strand_id)) {
            $stmt = $conn->prepare("DELETE FROM strands WHERE strand_id = ?");
            
            if (!$stmt) {
                error_log("Prepare Error: " . $conn->error);
                http_response_code(500);
                echo json_encode(["success" => false, "message" => "Failed to prepare statement: " . $conn->error]);
                break;
            }
            
            $stmt->bind_param("i", $data->strand_id);
            
            if ($stmt->execute()) {
                echo json_encode(["success" => true, "message" => "Strand deleted successfully."]);
            } else {
                error_log("Execute Error: " . $stmt->error);
                http_response_code(500);
                echo json_encode(["success" => false, "message" => "Failed to delete strand: " . $stmt->error]);
            }
            $stmt->close();
        } else {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Invalid data for deletion."]);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Method Not Allowed"]);
        break;
}

$conn->close();
?>