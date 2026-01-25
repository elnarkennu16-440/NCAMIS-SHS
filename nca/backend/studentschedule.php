<?php
// Prevent any output before headers
ob_start();

// Disable HTML error output and enable JSON-friendly error handling
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// Set JSON header first
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");
header("Access-Control-Max-Age: 3600");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Database credentials
$servername = "localhost";
$username = "u572625467_group_v";  // Your Hostinger database username
$password = "Northills_12345";   // Replace with your actual password
$dbname = "u572625467_northillscoa";  // Your Hostinger database name

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database connection failed: " . $conn->connect_error]);
    exit();
}

// Handle GET request to fetch subjects
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Get the faculty_id from query parameters
    $faculty_id = isset($_GET['faculty_id']) ? intval($_GET['faculty_id']) : 0;

    if ($faculty_id === 0) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Invalid faculty ID."]);
        exit();
    }

    try {
        // Query to fetch subjects for the given faculty_id
        $stmt = $conn->prepare("
            SELECT s.subject_id AS subject_id, s.description, s.codeNo, s.semester, s.teacher, s.schedule, s.grade, s.section, s.strand, s.unit
            FROM subjects s
            WHERE s.faculty_id = ?
        ");
        
        if (!$stmt) {
            throw new Exception("Query preparation failed: " . $conn->error);
        }
        
        $stmt->bind_param("i", $faculty_id);
        
        if (!$stmt->execute()) {
            throw new Exception("Query execution failed: " . $stmt->error);
        }
        
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $subjects = [];

            // Fetch rows and store in $subjects array
            while ($row = $result->fetch_assoc()) {
                $subjects[] = $row;
            }

            // Return success response with subjects
            http_response_code(200);
            echo json_encode([
                "success" => true,
                "subjects" => $subjects
            ]);
        } else {
            // Return response if no subjects found
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "No subjects found for this faculty."]);
        }

        $stmt->close();
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Error: " . $e->getMessage()]);
    }
}

$conn->close();

// Clean output buffer before exit
if (ob_get_length()) ob_end_clean();
?>