<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// Handle OPTIONS preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Database credentials
$servername = "localhost";
$username = "u572625467_group_v";
$password = "Northills_12345";
$dbname = "u572625467_northillscoa";

// Connect to the database
$conn = new mysqli($servername, $username, $password, $dbname);

// Check database connection
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database connection failed: " . $conn->connect_error]);
    exit();
}

// Function to check if a student has passed all subjects IN THEIR SPECIFIC SECTION/STRAND
function checkGraduationEligibility($conn, $student_id) {
    // First, get the student's current enrollment details (Grade 12, section, strand)
    $stmt = $conn->prepare("
        SELECT grade_level, section, strand_track 
        FROM enrollmentdata 
        WHERE student_id = ? 
        ORDER BY enrollment_id DESC 
        LIMIT 1
    ");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $enrollment = $result->fetch_assoc();
    $stmt->close();

    // If not Grade 12, return false
    if (!$enrollment || $enrollment['grade_level'] !== 'Grade 12') {
        return false;
    }

    $section = $enrollment['section'];
    $strand_track = $enrollment['strand_track'];

    // Get all subjects for this specific grade, section, and strand
    // Note: subjects table uses 'grade' column (can be '12' or 'Grade 12')
    // and 'strand' column (not 'strand_track')
    $stmt = $conn->prepare("
        SELECT subject_id, semester 
        FROM subjects 
        WHERE (grade = '12' OR grade = 'Grade 12')
        AND section = ? 
        AND strand = ?
    ");
    $stmt->bind_param("ss", $section, $strand_track);
    $stmt->execute();
    $result = $stmt->get_result();
    $required_subjects = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // If no subjects found for this section/strand, cannot graduate
    if (empty($required_subjects)) {
        return false;
    }

    // Count subjects per semester
    $first_sem_subjects = [];
    $second_sem_subjects = [];
    
    foreach ($required_subjects as $subject) {
        if ($subject['semester'] === '1ST') {
            $first_sem_subjects[] = $subject['subject_id'];
        } elseif ($subject['semester'] === '2ND') {
            $second_sem_subjects[] = $subject['subject_id'];
        }
    }

    // Must have subjects in both semesters
    if (empty($first_sem_subjects) || empty($second_sem_subjects)) {
        return false;
    }

    // Check if student has PASSED grades for ALL required subjects
    $subject_ids = array_map(function($s) { return $s['subject_id']; }, $required_subjects);
    $placeholders = implode(',', array_fill(0, count($subject_ids), '?'));
    
    $stmt = $conn->prepare("
        SELECT 
            subject_id,
            semester,
            remarks
        FROM grades 
        WHERE student_id = ? 
        AND subject_id IN ($placeholders)
    ");
    
    // Bind parameters: student_id + all subject_ids
    $types = str_repeat('i', count($subject_ids) + 1);
    $params = array_merge([$student_id], $subject_ids);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_grades = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Create a map of graded subjects
    $graded_subjects = [];
    foreach ($student_grades as $grade) {
        $graded_subjects[$grade['subject_id']] = $grade['remarks'];
    }

    // Check if ALL required subjects are graded and PASSED
    foreach ($required_subjects as $subject) {
        $subject_id = $subject['subject_id'];
        
        // If subject not graded yet, cannot graduate
        if (!isset($graded_subjects[$subject_id])) {
            return false;
        }
        
        // If subject not passed, cannot graduate
        if ($graded_subjects[$subject_id] !== 'PASSED') {
            return false;
        }
    }

    // All subjects in both semesters are graded and passed
    return true;
}

// Function to update student status to GRADUATED
function updateStudentStatus($conn, $student_id) {
    $stmt = $conn->prepare("
        UPDATE finalstep 
        SET status = 'GRADUATED' 
        WHERE student_id = ?
    ");
    $stmt->bind_param("i", $student_id);
    $success = $stmt->execute();
    $stmt->close();
    return $success;
}

// Handle POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Read and decode the JSON input
    $data = json_decode(file_get_contents("php://input"), true);

    $subject_id = $data["subject_id"] ?? null;
    $grades = $data["grades"] ?? [];

    // Validate input
    if (!$subject_id || empty($grades)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Invalid input data."]);
        exit();
    }

    // Fetch semester for the subject
    $stmt = $conn->prepare("SELECT semester FROM subjects WHERE subject_id = ?");
    $stmt->bind_param("i", $subject_id);
    $stmt->execute();
    $stmt->bind_result($semester);
    $stmt->fetch();
    $stmt->close();

    if (!$semester) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Invalid subject ID or semester not found."]);
        exit();
    }

    // Start transaction
    $conn->begin_transaction();

    try {
        // Loop through the grades array and save or update each student's grades
        foreach ($grades as $grade) {
            $student_id = $grade["student_id"];
            $student_grade_level = $grade["student_grade_level"] ?? null;
            $first_quarter = $grade["first_quarter"] ?? null;
            $second_quarter = $grade["second_quarter"] ?? null;
            $final_grade = $grade["final_grade"] ?? null;
            $remarks = $grade["remarks"] ?? null;

            // Save grades
            $stmt = $conn->prepare("
                INSERT INTO grades (subject_id, student_id, student_grade_level, first_quarter, second_quarter, final_grade, remarks, semester)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                first_quarter = VALUES(first_quarter),
                second_quarter = VALUES(second_quarter),
                final_grade = VALUES(final_grade),
                remarks = VALUES(remarks),
                semester = VALUES(semester),
                student_grade_level = VALUES(student_grade_level)
            ");

            $stmt->bind_param(
                "iisddsss",
                $subject_id,
                $student_id,
                $student_grade_level,
                $first_quarter,
                $second_quarter,
                $final_grade,
                $remarks,
                $semester
            );

            if (!$stmt->execute()) {
                throw new Exception("Failed to save grades: " . $stmt->error);
            }
            $stmt->close();

            // Only check graduation eligibility for Grade 12 students
            if ($student_grade_level === 'Grade 12') {
                if (checkGraduationEligibility($conn, $student_id)) {
                    if (!updateStudentStatus($conn, $student_id)) {
                        throw new Exception("Failed to update student status to GRADUATED");
                    }
                }
            }
        }

        // Commit transaction
        $conn->commit();

        // Success response
        http_response_code(200);
        echo json_encode(["success" => true, "message" => "Grades saved successfully and graduation status updated if applicable."]);

    } catch (Exception $e) {
        // Rollback transaction on error
        $conn->rollback();
        http_response_code(500);
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }

} else {
    // Handle invalid HTTP methods
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Invalid request method. Only POST is allowed."]);
}

// Close the database connection
$conn->close();
?>