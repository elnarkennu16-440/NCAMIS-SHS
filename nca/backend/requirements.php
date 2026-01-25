<?php
// Handle CORS Preflight (OPTIONS request)
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Database connection
$servername = "localhost";
$username = "u572625467_group_v";  // Your Hostinger database username
$password = "Northills_12345";   // Replace with your actual password
$dbname = "u572625467_northillscoa";  // Your Hostinger database name

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["message" => "Database connection failed: " . $conn->connect_error]);
    exit();
}

// Handle GET request to fetch existing data
if ($_SERVER['REQUEST_METHOD'] == 'GET') {
    header("Content-Type: application/json");

    $student_id = $_GET['student_id'] ?? null;

    if (!$student_id) {
        http_response_code(400);
        echo json_encode(["message" => "Student ID is required."]);
        exit();
    }

    $sql = "SELECT * FROM finalstep WHERE student_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        echo json_encode(["status" => "success", "requirements" => $row]);
    } else {
        echo json_encode(["status" => "error", "message" => "No records found for the student ID."]);
    }

    $stmt->close();
    $conn->close();
    exit();
}

// Handle POST request for updating or inserting data
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    header("Content-Type: application/json");

    // Log incoming data for debugging
    $input = file_get_contents("php://input");
    error_log("Incoming data: " . $input);
    
    $data = json_decode($input, true);

    if ($data === null) {
        error_log("JSON decode error: " . json_last_error_msg());
        http_response_code(400);
        echo json_encode(["message" => "Invalid JSON format."]);
        exit();
    }

    $student_id = $data['student_id'] ?? null;
    $requirements = $data['requirements'] ?? null;
    $remark = $data['remark'] ?? "PENDING";
    $section = $data['section'] ?? null;

    if (!$student_id || !$requirements) {
        http_response_code(400);
        echo json_encode(["message" => "Student ID and requirements are required."]);
        exit();
    }

    $update_values = [];
    foreach ($requirements as $key => $status) {
        $update_values[$key] = $status;
    }

    // Check if record exists and get current status
    $check_sql = "SELECT status FROM finalstep WHERE student_id = ?";
    $stmt_check = $conn->prepare($check_sql);
    $stmt_check->bind_param("i", $student_id);
    $stmt_check->execute();
    $result = $stmt_check->get_result();

    $current_status = null;
    $record_exists = false;
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $current_status = $row['status'];
        $record_exists = true;
        error_log("Current status for student $student_id: $current_status, New status: $remark");
    }

    // Safety check: Prevent updates if already APPROVE or GRADUATED
    // This should rarely happen since only PENDING applicants are in the applicants list
    // But this protects against direct URL access or race conditions
    if ($current_status === 'APPROVE' || $current_status === 'GRADUATED') {
        error_log("Student $student_id has status '$current_status' - cannot be modified. Only PENDING applicants can be updated.");
        echo json_encode([
            "success" => false, 
            "message" => "This applicant has already been " . strtolower($current_status) . " and cannot be modified. Only pending applicants can be updated.",
            "current_status" => $current_status
        ]);
        $stmt_check->close();
        $conn->close();
        exit();
    }
    
    // Allow PENDING to APPROVE, or NULL to APPROVE (new applicant)
    // Allow status changes from PENDING to other statuses
    if ($current_status && $current_status !== 'PENDING' && $current_status !== null) {
        error_log("Warning: Student $student_id has unexpected status '$current_status'. Allowing update to proceed.");
    }

    // Start transaction for atomic operations
    $conn->autocommit(FALSE);
    $transaction_success = false;
    
    try {
        if ($record_exists) {
            // Update existing record
            $update_sql = "UPDATE finalstep SET " . implode(', ', array_map(fn($col) => "$col = ?", array_keys($update_values))) . ", status = ? WHERE student_id = ?";
            $stmt_update = $conn->prepare($update_sql);

            if (!$stmt_update) {
                throw new Exception("Failed to prepare the update statement: " . $conn->error);
            }

            $params = array_values($update_values);
            $params[] = $remark;
            $params[] = $student_id;
            $stmt_update->bind_param(str_repeat('s', count($update_values)) . 'si', ...$params);

            if (!$stmt_update->execute()) {
                throw new Exception("Failed to update finalstep: " . $stmt_update->error);
            }
            
            // Update section if provided
            if ($section) {
                $section_sql = "UPDATE enrollmentdata SET section = ? WHERE student_id = ?";
                $stmt_section = $conn->prepare($section_sql);
                if (!$stmt_section) {
                    throw new Exception("Failed to prepare section update: " . $conn->error);
                }
                $stmt_section->bind_param("si", $section, $student_id);
                if (!$stmt_section->execute()) {
                    throw new Exception("Failed to update section: " . $stmt_section->error);
                }
                $stmt_section->close();
            }
            
            // If status is changing to APPROVE, decrease slots BEFORE committing
            $is_approving = (strtoupper(trim($remark)) === 'APPROVE' && strtoupper(trim($current_status ?? '')) !== 'APPROVE');
            $slots_updated = false;
            
            if ($is_approving && $section) {
                // Get strand and grade from enrollmentdata
                $enrollment_sql = "SELECT strand_track, grade_level FROM enrollmentdata WHERE student_id = ?";
                $stmt_enrollment = $conn->prepare($enrollment_sql);
                if (!$stmt_enrollment) {
                    throw new Exception("Failed to prepare enrollment query: " . $conn->error);
                }
                $stmt_enrollment->bind_param("i", $student_id);
                if (!$stmt_enrollment->execute()) {
                    throw new Exception("Failed to get enrollment data: " . $stmt_enrollment->error);
                }
                $enrollment_result = $stmt_enrollment->get_result();
                
                if ($enrollment_result->num_rows > 0) {
                    $enrollment_data = $enrollment_result->fetch_assoc();
                    $strand_name = $enrollment_data['strand_track'];
                    $grade_level = $enrollment_data['grade_level'];
                    
                    // Extract grade number from grade level (e.g., "Grade 11" -> "11")
                    preg_match('/\d+/', $grade_level, $grade_matches);
                    $grade = $grade_matches[0] ?? null;
                    
                    if ($strand_name && $grade && $section) {
                        // Update strand slots (decrease by 1) - MUST happen before commit
                        $slots_sql = "UPDATE strands SET slots = slots - 1 WHERE strand = ? AND grade = ? AND section = ? AND slots > 0";
                        $stmt_slots = $conn->prepare($slots_sql);
                        if (!$stmt_slots) {
                            throw new Exception("Failed to prepare slots update: " . $conn->error);
                        }
                        $stmt_slots->bind_param("sss", $strand_name, $grade, $section);
                        
                        if (!$stmt_slots->execute()) {
                            throw new Exception("Failed to update slots: " . $stmt_slots->error);
                        }
                        
                        if ($stmt_slots->affected_rows > 0) {
                            $slots_updated = true;
                            error_log("Successfully decreased slots for strand: $strand_name, grade: $grade, section: $section");
                        } else {
                            throw new Exception("Cannot decrease slots. No available slots or invalid strand/grade/section combination.");
                        }
                        $stmt_slots->close();
                    } else {
                        throw new Exception("Missing strand, grade, or section information for slot update.");
                    }
                } else {
                    throw new Exception("No enrollment data found for student.");
                }
                $stmt_enrollment->close();
            }
            
            // Commit transaction only if everything succeeded
            $conn->commit();
            $transaction_success = true;
            
            echo json_encode([
                "success" => true, 
                "message" => "Requirements successfully updated.",
                "previous_status" => $current_status,
                "new_status" => $remark,
                "status_changed" => ($current_status !== $remark),
                "slots_updated" => $slots_updated
            ]);
            
            $stmt_update->close();
        } else {
            // Insert new record if not found
            $insert_sql = "INSERT INTO finalstep (student_id, " . implode(", ", array_keys($update_values)) . ", status) VALUES (?, " . implode(", ", array_fill(0, count($update_values), '?')) . ", ?)";
            $stmt_insert = $conn->prepare($insert_sql);

            if (!$stmt_insert) {
                throw new Exception("Failed to prepare the insert statement: " . $conn->error);
            }

            $params = array_merge([$student_id], array_values($update_values), [$remark]);
            $stmt_insert->bind_param('i' . str_repeat('s', count($update_values)) . 's', ...$params);

            if (!$stmt_insert->execute()) {
                throw new Exception("Failed to insert new requirements record: " . $stmt_insert->error);
            }
            
            // Update section if provided
            if ($section) {
                $section_sql = "UPDATE enrollmentdata SET section = ? WHERE student_id = ?";
                $stmt_section = $conn->prepare($section_sql);
                if (!$stmt_section) {
                    throw new Exception("Failed to prepare section update: " . $conn->error);
                }
                $stmt_section->bind_param("si", $section, $student_id);
                if (!$stmt_section->execute()) {
                    throw new Exception("Failed to update section: " . $stmt_section->error);
                }
                $stmt_section->close();
            }
            
            // If status is APPROVE, decrease slots BEFORE committing
            $is_approving = (strtoupper(trim($remark)) === 'APPROVE');
            $slots_updated = false;
            
            if ($is_approving && $section) {
                // Get strand and grade from enrollmentdata
                $enrollment_sql = "SELECT strand_track, grade_level FROM enrollmentdata WHERE student_id = ?";
                $stmt_enrollment = $conn->prepare($enrollment_sql);
                if (!$stmt_enrollment) {
                    throw new Exception("Failed to prepare enrollment query: " . $conn->error);
                }
                $stmt_enrollment->bind_param("i", $student_id);
                if (!$stmt_enrollment->execute()) {
                    throw new Exception("Failed to get enrollment data: " . $stmt_enrollment->error);
                }
                $enrollment_result = $stmt_enrollment->get_result();
                
                if ($enrollment_result->num_rows > 0) {
                    $enrollment_data = $enrollment_result->fetch_assoc();
                    $strand_name = $enrollment_data['strand_track'];
                    $grade_level = $enrollment_data['grade_level'];
                    
                    // Extract grade number from grade level (e.g., "Grade 11" -> "11")
                    preg_match('/\d+/', $grade_level, $grade_matches);
                    $grade = $grade_matches[0] ?? null;
                    
                    if ($strand_name && $grade && $section) {
                        // Update strand slots (decrease by 1) - MUST happen before commit
                        $slots_sql = "UPDATE strands SET slots = slots - 1 WHERE strand = ? AND grade = ? AND section = ? AND slots > 0";
                        $stmt_slots = $conn->prepare($slots_sql);
                        if (!$stmt_slots) {
                            throw new Exception("Failed to prepare slots update: " . $conn->error);
                        }
                        $stmt_slots->bind_param("sss", $strand_name, $grade, $section);
                        
                        if (!$stmt_slots->execute()) {
                            throw new Exception("Failed to update slots: " . $stmt_slots->error);
                        }
                        
                        if ($stmt_slots->affected_rows > 0) {
                            $slots_updated = true;
                            error_log("Successfully decreased slots for strand: $strand_name, grade: $grade, section: $section");
                        } else {
                            throw new Exception("Cannot decrease slots. No available slots or invalid strand/grade/section combination.");
                        }
                        $stmt_slots->close();
                    } else {
                        throw new Exception("Missing strand, grade, or section information for slot update.");
                    }
                } else {
                    throw new Exception("No enrollment data found for student.");
                }
                $stmt_enrollment->close();
            }
            
            // Commit transaction only if everything succeeded
            $conn->commit();
            $transaction_success = true;
            
            echo json_encode([
                "success" => true, 
                "message" => "New record created and requirements updated.",
                "previous_status" => null,
                "new_status" => $remark,
                "status_changed" => true,
                "slots_updated" => $slots_updated
            ]);
            
            $stmt_insert->close();
        }
        
    } catch (Exception $e) {
        // Rollback transaction on any error
        $conn->rollback();
        error_log("Transaction failed for student $student_id: " . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            "success" => false,
            "message" => "Failed to update: " . $e->getMessage()
        ]);
        $stmt_check->close();
        $conn->close();
        exit();
    } finally {
        // Re-enable autocommit
        $conn->autocommit(TRUE);
    }

    $stmt_check->close();
    $conn->close();
}
?>