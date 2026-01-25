<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// CORS headers
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Database connection setup
$servername = "localhost";
$username = "u572625467_group_v";  // Your Hostinger database username
$password = "Northills_12345";   // Replace with your actual password
$dbname = "u572625467_northillscoa";  // Your Hostinger database name

$conn = new mysqli($servername, $username, $password, $dbname);

// Check the database connection
if ($conn->connect_error) {
    echo json_encode(["success" => false, "message" => "Database connection failed: " . $conn->connect_error]);
    exit();
}

// Retrieve JSON data from the request body
$data = json_decode(file_get_contents("php://input"), true);

if (!$data) {
    echo json_encode(["success" => false, "message" => "Invalid input data."]);
    exit();
}

// Extract data from request
$studentId = $data['student_id'];
$name = $data['name'];
$strand = $data['strand'];
$gradeLevel = $data['gradeLevel'];
$section = $data['section'];
$modeOfPayment = $data['modeOfPayment'];
$status = $data['status'];
$payment = $data['payment'];
$date = $data['date'];
$amountPaid = $data['amountPaid'];
$remarks = $data['remarks'];

// If mode of payment is Voucher, set amountPaid and balance to 0
if ($modeOfPayment === "Voucher") {
    $amountPaid = 0;
    $totalFee = 5000;
    $balance = 0;
    $remarks = "FULLY PAID";
} else {
    // Extract numeric grade level for filtering
    $currentGradeNumber = preg_replace('/[^0-9]/', '', $gradeLevel);
    
    // Get the latest payment record for the CURRENT grade level specifically
    // This ensures we get the correct balance even if there are payments for other grade levels
    $previousPaymentQuery = "SELECT total_fee, balance, grade_level 
                            FROM payments 
                            WHERE student_id = ? 
                            AND (grade_level = ? OR grade_level = ? OR grade_level LIKE ?)
                            ORDER BY payment_id DESC 
                            LIMIT 1";
    $previousPaymentStmt = $conn->prepare($previousPaymentQuery);
    
    // Prepare grade level patterns to match
    $gradeLevelPattern1 = "Grade " . $currentGradeNumber;
    $gradeLevelPattern2 = $currentGradeNumber;
    $gradeLevelPattern3 = "%" . $currentGradeNumber . "%";
    
    $previousPaymentStmt->bind_param("isss", $studentId, $gradeLevel, $gradeLevelPattern1, $gradeLevelPattern3);
    $previousPaymentStmt->execute();
    $previousPaymentResult = $previousPaymentStmt->get_result();

    if ($previousPaymentResult && $previousPaymentResult->num_rows > 0) {
        $previousPayment = $previousPaymentResult->fetch_assoc();
        // Use the balance from the latest payment for this grade level
        $totalFee = floatval($previousPayment['total_fee']);
        $currentBalance = floatval($previousPayment['balance']);
        // Calculate new balance by subtracting the amount paid from current balance
        $balance = $currentBalance - $amountPaid;
        // Ensure balance doesn't go negative
        if ($balance < 0) {
            $balance = 0;
        }
    } else {
        // If no previous payment for this grade level, use default total fee
        $totalFee = 5000; // Default total fee
        $balance = $totalFee - $amountPaid;
        // Ensure balance doesn't go negative
        if ($balance < 0) {
            $balance = 0;
        }
    }
    
    $previousPaymentStmt->close();
}

// Generate receipt number
$receiptQuery = "SELECT MAX(CAST(receipt_number AS UNSIGNED)) AS last_receipt FROM payments";
$result = $conn->query($receiptQuery);

if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $lastReceipt = $row['last_receipt'];

    if ($lastReceipt) {
        // Increment the last receipt number
        $receiptNumber = str_pad((int)$lastReceipt + 1, 5, "0", STR_PAD_LEFT);
    } else {
        // If no receipt found, start with 00001
        $receiptNumber = "00001";
    }
} else {
    // If query fails, start with 00001
    $receiptNumber = "00001";
}

// Insert the payment record
$insertQuery = "INSERT INTO payments 
    (student_id, name, strand, grade_level, section, mode_of_payment, status, payment, date, total_fee, amount_paid, balance, remarks, receipt_number)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt = $conn->prepare($insertQuery);

if (!$stmt) {
    echo json_encode(["success" => false, "message" => "Failed to prepare query: " . $conn->error]);
    exit();
}

// Bind parameters and execute
$stmt->bind_param(
    "issssssssddiss",
    $studentId, $name, $strand, $gradeLevel, $section, $modeOfPayment, $status,
    $payment, $date, $totalFee, $amountPaid, $balance, $remarks, $receiptNumber
);

if ($stmt->execute()) {
    echo json_encode(["success" => true, "message" => "Payment saved successfully.", "receiptNumber" => $receiptNumber]);
} else {
    echo json_encode(["success" => false, "message" => "Failed to save payment: " . $stmt->error]);
}

// Close the statement and connection
$stmt->close();
$conn->close();
?>