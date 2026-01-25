<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// CORS headers
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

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

// Fetch the name parameter from the query string
$name = isset($_GET['name']) ? $_GET['name'] : '';

// Sanitize input
$name = $conn->real_escape_string($name);

// SQL query to fetch student data based on the name
$sql = "SELECT 
            personalinfo.student_id, 
            CONCAT(personalinfo.last_name, ', ', personalinfo.first_name) AS name,
            enrollmentdata.grade_level, 
            enrollmentdata.section, 
            enrollmentdata.strand_track
        FROM personalinfo
        JOIN enrollmentdata ON personalinfo.student_id = enrollmentdata.student_id
        WHERE CONCAT(personalinfo.first_name, ' ', personalinfo.last_name) LIKE ?";

$stmt = $conn->prepare($sql);

// Check for errors in preparing the query
if (!$stmt) {
    echo json_encode(["success" => false, "message" => "Failed to prepare query: " . $conn->error]);
    exit();
}

// Bind parameters and execute the query
$searchName = "%$name%";
$stmt->bind_param('s', $searchName);
$stmt->execute();
$result = $stmt->get_result();

// Check if data is found
$applicants = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $studentId = $row["student_id"];
        $currentGradeLevel = $row["grade_level"];

        // Extract numeric grade level for filtering
        $currentGradeNumber = preg_replace('/[^0-9]/', '', $currentGradeLevel);
        
        // Get the latest payment record for the CURRENT grade level specifically
        // This ensures we get the correct balance even if there are payments for other grade levels
        $paymentQuery = "SELECT balance, total_fee, grade_level 
                        FROM payments 
                        WHERE student_id = ? 
                        AND (grade_level = ? OR grade_level = ? OR grade_level LIKE ?)
                        ORDER BY payment_id DESC 
                        LIMIT 1";
        $paymentStmt = $conn->prepare($paymentQuery);
        
        // Prepare grade level patterns to match
        $gradeLevelPattern1 = "Grade " . $currentGradeNumber;
        $gradeLevelPattern2 = $currentGradeNumber;
        $gradeLevelPattern3 = "%" . $currentGradeNumber . "%";
        
        $paymentStmt->bind_param('isss', $studentId, $currentGradeLevel, $gradeLevelPattern1, $gradeLevelPattern3);
        $paymentStmt->execute();
        $paymentResult = $paymentStmt->get_result();

        $latestBalance = 5000; // Default balance
        $totalFee = 5000; // Default total fee

        if ($paymentResult && $paymentResult->num_rows > 0) {
            $paymentData = $paymentResult->fetch_assoc();
            // Use the balance from the latest payment for this grade level
            $latestBalance = floatval($paymentData['balance']);
            $totalFee = floatval($paymentData['total_fee']);
        }

        $applicants[] = [
            "student_id" => $row["student_id"],
            "name" => $row["name"],
            "grade_level" => $row["grade_level"],
            "section" => $row["section"],
            "strand" => $row["strand_track"],
            "latest_balance" => $latestBalance, // Current balance for this grade level
            "total_fee" => $totalFee // Total fee for this grade level
        ];

        $paymentStmt->close();
    }
    echo json_encode(["success" => true, "applicants" => $applicants]);
} else {
    echo json_encode(["success" => false, "message" => "No students found."]);
}

// Close the statement and connection
$stmt->close();
$conn->close();
?>