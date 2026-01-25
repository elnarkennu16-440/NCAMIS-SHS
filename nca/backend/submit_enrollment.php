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
ini_set('error_log', 'submit_enrollment_error.log');

// Set timezone to Philippines
date_default_timezone_set('Asia/Manila');

$servername = "localhost";
$username = "u572625467_group_v";
$password = "Northills_12345";
$dbname = "u572625467_northillscoa";

$conn = new mysqli($servername, $username, $password, $dbname);

// Set MySQL timezone to Philippines
$conn->query("SET time_zone = '+08:00'");

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database connection failed."]);
    exit();
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method Not Allowed"]);
    exit();
}

$data = json_decode(file_get_contents("php://input"));

// Log the request data for debugging
error_log("Submit Enrollment Request Data: " . json_encode($data));

// Validate required fields
if (empty($data->name) || empty($data->email) || empty($data->contactNumber) || 
    empty($data->section) || empty($data->strand)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Missing required fields."]);
    exit();
}

// Start transaction
$conn->begin_transaction();

try {
    // First, find the student ID based on name and email
    $findStudentStmt = $conn->prepare("
        SELECT p.student_id 
        FROM personalinfo p 
        WHERE LOWER(CONCAT(p.first_name, ' ', p.last_name)) LIKE LOWER(?) 
        AND p.email = ?
        LIMIT 1
    ");
    
    if (!$findStudentStmt) {
        throw new Exception("Failed to prepare find student statement: " . $conn->error);
    }
    
    $searchName = "%" . trim($data->name) . "%";
    $findStudentStmt->bind_param("ss", $searchName, $data->email);
    $findStudentStmt->execute();
    $studentResult = $findStudentStmt->get_result();
    
    if ($studentResult->num_rows === 0) {
        throw new Exception("Student not found with the provided name and email.");
    }
    
    $studentRow = $studentResult->fetch_assoc();
    $studentId = $studentRow['student_id'];
    
    error_log("Found student ID: " . $studentId);
    $findStudentStmt->close();
    
    // Check if student is already enrolled in Grade 12
    $checkEnrollmentStmt = $conn->prepare("
        SELECT grade_level, section 
        FROM enrollmentdata 
        WHERE student_id = ? AND grade_level = 'Grade 12'
    ");
    
    if (!$checkEnrollmentStmt) {
        throw new Exception("Failed to prepare check enrollment statement: " . $conn->error);
    }
    
    $checkEnrollmentStmt->bind_param("i", $studentId);
    $checkEnrollmentStmt->execute();
    $enrollmentResult = $checkEnrollmentStmt->get_result();
    
    if ($enrollmentResult->num_rows > 0) {
        $enrollmentRow = $enrollmentResult->fetch_assoc();
        echo json_encode([
            "success" => false, 
            "message" => "Student is already enrolled in Grade 12, Section " . $enrollmentRow['section']
        ]);
        $checkEnrollmentStmt->close();
        $conn->rollback();
        $conn->close();
        exit();
    }
    $checkEnrollmentStmt->close();
    
    // Check if student has unpaid balance from Grade 11
    $balanceCheckStmt = $conn->prepare("
        SELECT balance, total_fee, amount_paid 
        FROM payments 
        WHERE student_id = ? 
        AND (grade_level = 'Grade 11' OR grade_level = '11')
        ORDER BY payment_id DESC 
        LIMIT 1
    ");
    
    if (!$balanceCheckStmt) {
        throw new Exception("Failed to prepare balance check statement: " . $conn->error);
    }
    
    $balanceCheckStmt->bind_param("i", $studentId);
    $balanceCheckStmt->execute();
    $balanceResult = $balanceCheckStmt->get_result();
    
    $hasUnpaidBalance = false;
    $currentBalance = 0;
    $totalFee = 0;
    
    if ($balanceResult->num_rows > 0) {
        $balanceData = $balanceResult->fetch_assoc();
        $currentBalance = floatval($balanceData['balance']);
        $totalFee = floatval($balanceData['total_fee']);
        
        // Check if there's an unpaid balance (balance > 0)
        if ($currentBalance > 0) {
            $hasUnpaidBalance = true;
        }
    }
    
    $balanceCheckStmt->close();
    
    // If student has unpaid balance, prevent enrollment
    if ($hasUnpaidBalance) {
        $formattedBalance = "₱" . number_format($currentBalance, 2);
        echo json_encode([
            "success" => false, 
            "message" => "Cannot enroll. You have an unpaid balance of " . $formattedBalance . " from Grade 11. Please pay your balance of " . $formattedBalance . " first or contact the administrator to resolve this before enrolling in Grade 12.",
            "has_balance" => true,
            "balance" => $currentBalance,
            "formatted_balance" => $formattedBalance
        ]);
        $conn->rollback();
        $conn->close();
        exit();
    }
    
    // Check if the selected section has available slots
    $checkSlotsStmt = $conn->prepare("
        SELECT slots 
        FROM strands 
        WHERE strand = ? AND grade = '12' AND section = ?
    ");
    
    if (!$checkSlotsStmt) {
        throw new Exception("Failed to prepare check slots statement: " . $conn->error);
    }
    
    $checkSlotsStmt->bind_param("ss", $data->strand, $data->section);
    $checkSlotsStmt->execute();
    $slotsResult = $checkSlotsStmt->get_result();
    
    if ($slotsResult->num_rows === 0) {
        throw new Exception("Section not found for the specified strand.");
    }
    
    $slotsRow = $slotsResult->fetch_assoc();
    $currentSlots = intval($slotsRow['slots']);
    
    if ($currentSlots <= 0) {
        echo json_encode([
            "success" => false, 
            "message" => "No available slots in the selected section. Please choose another section."
        ]);
        $checkSlotsStmt->close();
        $conn->rollback();
        $conn->close();
        exit();
    }
    
    error_log("Current available slots: " . $currentSlots);
    $checkSlotsStmt->close();
    
    // UPDATE existing enrollment record (don't insert new record)
    $updateEnrollmentStmt = $conn->prepare("
        UPDATE enrollmentdata 
        SET grade_level = 'Grade 12', 
            section = ?, 
            g12_enrollment_date = NOW()
        WHERE student_id = ?
    ");
    
    if (!$updateEnrollmentStmt) {
        throw new Exception("Failed to prepare update enrollment statement: " . $conn->error);
    }
    
    $updateEnrollmentStmt->bind_param("si", $data->section, $studentId);
    
    if (!$updateEnrollmentStmt->execute()) {
        throw new Exception("Failed to update enrollment data: " . $updateEnrollmentStmt->error);
    }
    
    // Check if any rows were affected
    if ($updateEnrollmentStmt->affected_rows === 0) {
        throw new Exception("No enrollment record found to update for this student.");
    }
    
    error_log("Updated enrollment data for student ID: " . $studentId);
    $updateEnrollmentStmt->close();
    
    // Update contact information if provided
    $updateContactStmt = $conn->prepare("
        UPDATE personalinfo 
        SET contact_number = ? 
        WHERE student_id = ?
    ");
    
    if ($updateContactStmt) {
        $updateContactStmt->bind_param("si", $data->contactNumber, $studentId);
        $updateContactStmt->execute();
        $updateContactStmt->close();
    }
    
    // Decrease the slot count
    $newSlots = $currentSlots - 1;
    $updateSlotsStmt = $conn->prepare("
        UPDATE strands 
        SET slots = ? 
        WHERE strand = ? AND grade = '12' AND section = ?
    ");
    
    if (!$updateSlotsStmt) {
        throw new Exception("Failed to prepare update slots statement: " . $conn->error);
    }
    
    $updateSlotsStmt->bind_param("iss", $newSlots, $data->strand, $data->section);
    
    if (!$updateSlotsStmt->execute()) {
        throw new Exception("Failed to update slot count: " . $updateSlotsStmt->error);
    }
    
    error_log("Updated slots from {$currentSlots} to {$newSlots} for strand {$data->strand}, section {$data->section}");
    $updateSlotsStmt->close();
    
    // finalstep operations removed as they are no longer needed
    
    // Commit the transaction
    $conn->commit();
    
    echo json_encode([
        "success" => true,
        "message" => "Enrollment successful! Student has been enrolled in Grade 12, Section " . $data->section,
        "student_id" => $studentId,
        "grade_level" => "Grade 12",
        "section" => $data->section,
        "strand" => $data->strand,
        "remaining_slots" => $newSlots
    ]);
    
} catch (Exception $e) {
    // Rollback the transaction
    $conn->rollback();
    
    error_log("Error in submit_enrollment.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "success" => false, 
        "message" => "An error occurred during enrollment: " . $e->getMessage()
    ]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>