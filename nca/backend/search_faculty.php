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
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Max-Age: 3600");

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Function to send JSON response
function sendJsonResponse($data) {
    echo json_encode($data);
    exit();
}

// Function to send error response
function sendError($message) {
    sendJsonResponse([
        'success' => false,
        'message' => $message
    ]);
}

// Helper function to normalize year level to just the number
function normalizeYearLevel($yearLevel) {
    if (empty($yearLevel)) return null;
    
    // Handle special case of "11 & 12" - return both as separate values
    if (strpos($yearLevel, '11') !== false && strpos($yearLevel, '12') !== false) {
        return ['11', '12'];
    }
    
    // Extract just the numeric value (11, 12, etc.)
    return preg_replace('/[^0-9]/', '', $yearLevel);
}

try {
    // Database connection setup
    $servername = "localhost";
    $username = "u572625467_group_v";
    $password = "Northills_12345";
    $dbname = "u572625467_northillscoa";

    // Create the connection
    $conn = new mysqli($servername, $username, $password, $dbname);

    // Check the database connection
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }

    // Set charset
    $conn->set_charset("utf8mb4");

    // Initialize response array
    $response = ['success' => true];

    // Get type of request
    $requestType = isset($_GET['type']) ? $_GET['type'] : 'search';

    // Handle different request types
    switch($requestType) {
        case 'getOptions':
            // Get all unique faculty names from both faculty table and subjects table
            $facultySql = "SELECT DISTINCT facultyName FROM faculty WHERE facultyName IS NOT NULL AND facultyName != '' 
                          UNION 
                          SELECT DISTINCT teacher FROM subjects WHERE teacher IS NOT NULL AND teacher != '' 
                          ORDER BY facultyName";
            $facultyResult = $conn->query($facultySql);
            $facultyOptions = [];
            if ($facultyResult && $facultyResult->num_rows > 0) {
                while ($row = $facultyResult->fetch_assoc()) {
                    $facultyOptions[] = $row['facultyName'];
                }
            }
            $response['facultyOptions'] = $facultyOptions;

            // Get all unique subjects
            $subjectSql = "SELECT DISTINCT description FROM subjects WHERE description IS NOT NULL AND description != '' ORDER BY description";
            $subjectResult = $conn->query($subjectSql);
            $subjectOptions = [];
            if ($subjectResult && $subjectResult->num_rows > 0) {
                while ($row = $subjectResult->fetch_assoc()) {
                    $subjectOptions[] = $row['description'];
                }
            }
            $response['subjectOptions'] = $subjectOptions;

            // Get all unique strands from both faculty table and subjects table
            $strandSql = "SELECT DISTINCT strand FROM faculty WHERE strand IS NOT NULL AND strand != '' 
                         UNION 
                         SELECT DISTINCT strand FROM subjects WHERE strand IS NOT NULL AND strand != '' 
                         ORDER BY strand";
            $strandResult = $conn->query($strandSql);
            $strandOptions = [];
            if ($strandResult && $strandResult->num_rows > 0) {
                while ($row = $strandResult->fetch_assoc()) {
                    $strandOptions[] = $row['strand'];
                }
            }
            $response['strandOptions'] = $strandOptions;

            // Get all unique sections from both strands table and subjects table
            $sectionSql = "SELECT DISTINCT section FROM strands WHERE section IS NOT NULL AND section != '' 
                          UNION 
                          SELECT DISTINCT section FROM subjects WHERE section IS NOT NULL AND section != '' 
                          ORDER BY section";
            $sectionResult = $conn->query($sectionSql);
            $sectionOptions = [];
            if ($sectionResult && $sectionResult->num_rows > 0) {
                while ($row = $sectionResult->fetch_assoc()) {
                    $sectionOptions[] = $row['section'];
                }
            }
            $response['sectionOptions'] = $sectionOptions;

            // Get all unique year levels from both faculty table and subjects table
            $yearLevelSql = "SELECT DISTINCT grade_level FROM faculty WHERE grade_level IS NOT NULL AND grade_level != '' 
                            UNION 
                            SELECT DISTINCT grade FROM subjects WHERE grade IS NOT NULL AND grade != '' 
                            ORDER BY grade_level";
            $yearLevelResult = $conn->query($yearLevelSql);
            $yearLevelOptions = [];
            if ($yearLevelResult && $yearLevelResult->num_rows > 0) {
                while ($row = $yearLevelResult->fetch_assoc()) {
                    $yearLevel = normalizeYearLevel($row['grade_level'] ?? $row['grade']);
                    if ($yearLevel) {
                        if (is_array($yearLevel)) {
                            // Handle case where normalizeYearLevel returns array (e.g., "11 & 12")
                            foreach ($yearLevel as $level) {
                                if (!in_array($level, $yearLevelOptions)) {
                                    $yearLevelOptions[] = $level;
                                }
                            }
                        } else {
                            if (!in_array($yearLevel, $yearLevelOptions)) {
                                $yearLevelOptions[] = $yearLevel;
                            }
                        }
                    }
                }
            }
            sort($yearLevelOptions);
            $response['yearLevelOptions'] = $yearLevelOptions;

            break;

        case 'getFilteredOptions':
            $facultyName = isset($_GET['facultyName']) ? $_GET['facultyName'] : null;
            $strand = isset($_GET['strand']) ? $_GET['strand'] : null;
            $section = isset($_GET['section']) ? $_GET['section'] : null;
            $yearLevel = isset($_GET['yearLevel']) ? normalizeYearLevel($_GET['yearLevel']) : null;
            $subject = isset($_GET['subject']) ? $_GET['subject'] : null;

            // Get strands
            if (isset($_GET['getStrands']) && $_GET['getStrands'] === 'true') {
                // If no faculty is selected, get strands from faculty table
                if (!$facultyName || $facultyName === "All") {
                    $sql = "SELECT DISTINCT strand FROM faculty WHERE strand IS NOT NULL AND strand != ''";
                    $conditions = [];
                    
                    if ($yearLevel && $yearLevel !== "All") {
                        $conditions[] = "grade_level = '" . $conn->real_escape_string($yearLevel) . "'";
                    }
                    
                    if (!empty($conditions)) {
                        $sql .= " AND " . implode(" AND ", $conditions);
                    }
                    $sql .= " ORDER BY strand";
                } else {
                    // If faculty is selected, check if faculty actually has students in those strands
                    $sql = "SELECT DISTINCT s.strand 
                            FROM subjects s
                            INNER JOIN enrollmentdata e ON (
                                s.strand = e.strand_track AND
                                s.section = e.section AND
                                (REPLACE(e.grade_level, 'Grade ', '') = s.grade OR
                                 e.grade_level = CONCAT('Grade ', s.grade))
                            )
                            WHERE s.teacher = ? AND s.strand IS NOT NULL AND s.strand != ''";
                    
                    $params = [$facultyName];
                    $types = "s";
                    
                    if ($yearLevel && $yearLevel !== "All") {
                        $sql .= " AND s.grade = ?";
                        $params[] = $yearLevel;
                        $types .= "s";
                    }
                    if ($subject && $subject !== "All") {
                        $sql .= " AND s.description = ?";
                        $params[] = $subject;
                        $types .= "s";
                    }
                    
                    $sql .= " ORDER BY s.strand";
                }
                
                if (!$facultyName || $facultyName === "All") {
                    $result = $conn->query($sql);
                    $options = [];
                    if ($result && $result->num_rows > 0) {
                        while ($row = $result->fetch_assoc()) {
                            $options[] = $row['strand'];
                        }
                    }
                } else {
                    $stmt = $conn->prepare($sql);
                    if ($stmt) {
                        $stmt->bind_param($types, ...$params);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $options = [];
                        if ($result && $result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $options[] = $row['strand'];
                            }
                        }
                        $stmt->close();
                    } else {
                        $options = [];
                    }
                }
                $response['strands'] = $options;
            }
            
            // Get sections - filter by strand, year level, and subject combinations
            if (isset($_GET['getSections']) && $_GET['getSections'] === 'true') {
                if (!$facultyName || $facultyName === "All") {
                    // If no faculty selected, get sections from subjects table
                    $sql = "SELECT DISTINCT section FROM subjects WHERE section IS NOT NULL AND section != ''";
                    $conditions = [];
                    
                    if ($strand && $strand !== "All") {
                        $conditions[] = "strand = '" . $conn->real_escape_string($strand) . "'";
                    }
                    
                    if ($yearLevel && $yearLevel !== "All") {
                        $conditions[] = "grade = '" . $conn->real_escape_string($yearLevel) . "'";
                    }
                    
                    if ($subject && $subject !== "All") {
                        $conditions[] = "description = '" . $conn->real_escape_string($subject) . "'";
                    }
                    
                    if (!empty($conditions)) {
                        $sql .= " AND " . implode(" AND ", $conditions);
                    }
                    $sql .= " ORDER BY section";
                    
                    $result = $conn->query($sql);
                    $options = [];
                    if ($result && $result->num_rows > 0) {
                        while ($row = $result->fetch_assoc()) {
                            $options[] = $row['section'];
                        }
                    }
                } else {
                    // If faculty is selected, check if faculty actually has students in those sections
                    $sql = "SELECT DISTINCT s.section 
                            FROM subjects s
                            INNER JOIN enrollmentdata e ON (
                                s.strand = e.strand_track AND
                                s.section = e.section AND
                                (REPLACE(e.grade_level, 'Grade ', '') = s.grade OR
                                 e.grade_level = CONCAT('Grade ', s.grade))
                            )
                            WHERE s.teacher = ? AND s.section IS NOT NULL AND s.section != ''";
                    
                    $params = [$facultyName];
                    $types = "s";
                    
                    if ($strand && $strand !== "All") {
                        $sql .= " AND s.strand = ?";
                        $params[] = $strand;
                        $types .= "s";
                    }
                    
                    if ($yearLevel && $yearLevel !== "All") {
                        $sql .= " AND s.grade = ?";
                        $params[] = $yearLevel;
                        $types .= "s";
                    }
                    
                    if ($subject && $subject !== "All") {
                        $sql .= " AND s.description = ?";
                        $params[] = $subject;
                        $types .= "s";
                    }
                    
                    $sql .= " ORDER BY s.section";
                    
                    $stmt = $conn->prepare($sql);
                    if ($stmt) {
                        $stmt->bind_param($types, ...$params);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $options = [];
                        if ($result && $result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $options[] = $row['section'];
                            }
                        }
                        $stmt->close();
                    } else {
                        $options = [];
                    }
                }
                $response['sections'] = $options;
            }
            
            // Get subjects based on faculty + optional filters
            if (isset($_GET['getSubjects']) && $_GET['getSubjects'] === 'true') {
                if (!$facultyName || $facultyName === "All") {
                    // If no faculty selected, get subjects from subjects table
                    $sql = "SELECT DISTINCT description FROM subjects WHERE description IS NOT NULL AND description != ''";
                    $conditions = [];
                    
                    if ($strand && $strand !== "All") {
                        $conditions[] = "strand = '" . $conn->real_escape_string($strand) . "'";
                    }
                    if ($yearLevel && $yearLevel !== "All") {
                        $conditions[] = "grade = '" . $conn->real_escape_string($yearLevel) . "'";
                    }
                    
                    if (!empty($conditions)) {
                        $sql .= " AND " . implode(" AND ", $conditions);
                    }
                    $sql .= " ORDER BY description";
                    
                    $result = $conn->query($sql);
                    $options = [];
                    if ($result && $result->num_rows > 0) {
                        while ($row = $result->fetch_assoc()) {
                            $options[] = $row['description'];
                        }
                    }
                } else {
                    // If faculty is selected, check if faculty actually has students for those subjects
                    $sql = "SELECT DISTINCT s.description 
                            FROM subjects s
                            INNER JOIN enrollmentdata e ON (
                                s.strand = e.strand_track AND
                                s.section = e.section AND
                                (REPLACE(e.grade_level, 'Grade ', '') = s.grade OR
                                 e.grade_level = CONCAT('Grade ', s.grade))
                            )
                            WHERE s.teacher = ? AND s.description IS NOT NULL AND s.description != ''";
                    
                    $params = [$facultyName];
                    $types = "s";
                    
                    if ($strand && $strand !== "All") {
                        $sql .= " AND s.strand = ?";
                        $params[] = $strand;
                        $types .= "s";
                    }
                    
                    if ($yearLevel && $yearLevel !== "All") {
                        $sql .= " AND s.grade = ?";
                        $params[] = $yearLevel;
                        $types .= "s";
                    }
                    
                    $sql .= " ORDER BY s.description";
                    
                    $stmt = $conn->prepare($sql);
                    if ($stmt) {
                        $stmt->bind_param($types, ...$params);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $options = [];
                        if ($result && $result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $options[] = $row['description'];
                            }
                        }
                        $stmt->close();
                    } else {
                        $options = [];
                    }
                }
                
                error_log("Subject Query: " . $sql);
                error_log("Subjects found: " . implode(", ", $options));
                $response['subjects'] = $options;
            }
            
            // Get year levels
            if (isset($_GET['getYearLevels']) && $_GET['getYearLevels'] === 'true') {
                if (!$facultyName || $facultyName === "All") {
                    // If no faculty selected, get year levels from faculty table
                    $sql = "SELECT DISTINCT grade_level FROM faculty WHERE grade_level IS NOT NULL AND grade_level != ''";
                    $conditions = [];
                    
                    if ($strand && $strand !== "All") {
                        $conditions[] = "strand = '" . $conn->real_escape_string($strand) . "'";
                    }
                    if ($section && $section !== "All") {
                        // For sections, we need to check if the section exists in strands table for the given strand
                        $conditions[] = "strand = '" . $conn->real_escape_string($strand) . "'";
                    }
                    if ($subject && $subject !== "All") {
                        // For subjects, we need to check subjects table
                        $conditions[] = "strand = '" . $conn->real_escape_string($strand) . "'";
                    }
                    
                    if (!empty($conditions)) {
                        $sql .= " AND " . implode(" AND ", $conditions);
                    }
                    $sql .= " ORDER BY grade_level";
                    
                    $result = $conn->query($sql);
                    $options = [];
                    if ($result && $result->num_rows > 0) {
                        while ($row = $result->fetch_assoc()) {
                            $yearLevel = normalizeYearLevel($row['grade_level']);
                            if ($yearLevel) {
                                if (is_array($yearLevel)) {
                                    // Handle case where normalizeYearLevel returns array (e.g., "11 & 12")
                                    foreach ($yearLevel as $level) {
                                        if (!in_array($level, $options)) {
                                            $options[] = $level;
                                        }
                                    }
                                } else {
                                    if (!in_array($yearLevel, $options)) {
                                        $options[] = $yearLevel;
                                    }
                                }
                            }
                        }
                    }
                } else {
                    // If faculty is selected, check if faculty actually has students in those year levels
                    $sql = "SELECT DISTINCT s.grade 
                            FROM subjects s
                            INNER JOIN enrollmentdata e ON (
                                s.strand = e.strand_track AND
                                s.section = e.section AND
                                (REPLACE(e.grade_level, 'Grade ', '') = s.grade OR
                                 e.grade_level = CONCAT('Grade ', s.grade))
                            )
                            WHERE s.teacher = ? AND s.grade IS NOT NULL AND s.grade != ''";
                    
                    $params = [$facultyName];
                    $types = "s";
                    
                    if ($strand && $strand !== "All") {
                        $sql .= " AND s.strand = ?";
                        $params[] = $strand;
                        $types .= "s";
                    }
                    if ($section && $section !== "All") {
                        $sql .= " AND s.section = ?";
                        $params[] = $section;
                        $types .= "s";
                    }
                    if ($subject && $subject !== "All") {
                        $sql .= " AND s.description = ?";
                        $params[] = $subject;
                        $types .= "s";
                    }
                    
                    $sql .= " ORDER BY s.grade";
                    
                    $stmt = $conn->prepare($sql);
                    if ($stmt) {
                        $stmt->bind_param($types, ...$params);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $options = [];
                        if ($result && $result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $yearLevel = normalizeYearLevel($row['grade']);
                                if ($yearLevel) {
                                    if (is_array($yearLevel)) {
                                        // Handle case where normalizeYearLevel returns array (e.g., "11 & 12")
                                        foreach ($yearLevel as $level) {
                                            if (!in_array($level, $options)) {
                                                $options[] = $level;
                                            }
                                        }
                                    } else {
                                        if (!in_array($yearLevel, $options)) {
                                            $options[] = $yearLevel;
                                        }
                                    }
                                }
                            }
                        }
                        $stmt->close();
                    } else {
                        $options = [];
                    }
                }
                sort($options);
                $response['yearLevels'] = $options;
            }

            // Get faculty
            if (isset($_GET['getFaculty']) && $_GET['getFaculty'] === 'true') {
                // Check if subject or section filter is applied
                $hasSubjectFilter = !empty($subject) && $subject !== "All";
                $hasSectionFilter = !empty($section) && $section !== "All";
                $hasSubjectOrSectionFilter = $hasSubjectFilter || $hasSectionFilter;
                
                if ($hasSubjectOrSectionFilter) {
                    // If subject or section filter is applied, get faculty from subjects table
                    $sql = "SELECT DISTINCT teacher FROM subjects WHERE teacher IS NOT NULL AND teacher != ''";
                    $conditions = [];
                    
                    if ($strand && $strand !== "All") {
                        $conditions[] = "strand = '" . $conn->real_escape_string($strand) . "'";
                    }
                    if ($section && $section !== "All") {
                        $conditions[] = "section = '" . $conn->real_escape_string($section) . "'";
                    }
                    if ($yearLevel && $yearLevel !== "All") {
                        $conditions[] = "grade = '" . $conn->real_escape_string($yearLevel) . "'";
                    }
                    if ($subject && $subject !== "All") {
                        $conditions[] = "description = '" . $conn->real_escape_string($subject) . "'";
                    }
                    
                    if (!empty($conditions)) {
                        $sql .= " AND " . implode(" AND ", $conditions);
                    }
                    $sql .= " ORDER BY teacher";
                } else {
                    // If no subject or section filter, get faculty from faculty table
                    if (!$facultyName || $facultyName === "All") {
                        $sql = "SELECT DISTINCT facultyName FROM faculty WHERE facultyName IS NOT NULL AND facultyName != ''";
                        $conditions = [];
                        
                        if ($strand && $strand !== "All") {
                            $conditions[] = "strand = '" . $conn->real_escape_string($strand) . "'";
                        }
                        if ($yearLevel && $yearLevel !== "All") {
                            $conditions[] = "(grade_level = '" . $conn->real_escape_string($yearLevel) . "' OR grade_level = '11 & 12')";
                        }
                        
                        if (!empty($conditions)) {
                            $sql .= " AND " . implode(" AND ", $conditions);
                        }
                        $sql .= " ORDER BY facultyName";
                    } else {
                        // If faculty is selected, use existing logic from subjects table
                        $sql = "SELECT DISTINCT teacher FROM subjects WHERE 1=1";
                        $conditions = [];
                        
                        if ($strand && $strand !== "All") {
                            $conditions[] = "strand = '" . $conn->real_escape_string($strand) . "'";
                        }
                        if ($section && $section !== "All") {
                            $conditions[] = "section = '" . $conn->real_escape_string($section) . "'";
                        }
                        if ($yearLevel && $yearLevel !== "All") {
                            $conditions[] = "grade = '" . $conn->real_escape_string($yearLevel) . "'";
                        }
                        if ($subject && $subject !== "All") {
                            $conditions[] = "description = '" . $conn->real_escape_string($subject) . "'";
                        }
                        
                        if (!empty($conditions)) {
                            $sql .= " AND " . implode(" AND ", $conditions);
                        }
                        $sql .= " AND teacher IS NOT NULL AND teacher != '' ORDER BY teacher";
                    }
                }
                
                $result = $conn->query($sql);
                $options = [];
                if ($result && $result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()) {
                        $options[] = $row['facultyName'] ?? $row['teacher'];
                    }
                }
                $response['faculty'] = $options;
            }

            break;

        case 'getFacultyGrades':
            $facultyName = isset($_GET['facultyName']) ? $_GET['facultyName'] : null;

            if (!empty($facultyName) && $facultyName !== "All") {
                $gradesSql = "SELECT DISTINCT grade FROM subjects WHERE teacher = ? ORDER BY grade";
                $stmt = $conn->prepare($gradesSql);
                $stmt->bind_param("s", $facultyName);
                $stmt->execute();
                $result = $stmt->get_result();
                $grades = [];
                while ($row = $result->fetch_assoc()) {
                    $grades[] = $row['grade'];
                }
                $stmt->close();
                $response['success'] = true;
                $response['grades'] = $grades;
                $response['facultyName'] = $facultyName; // Debug info
                $response['count'] = count($grades); // Debug info
            } else {
                $response['success'] = false;
                $response['message'] = "Faculty name is required.";
            }
            break;

        case 'searchFaculty':
            // Get search parameters
            $facultyName = isset($_GET['facultyName']) ? $_GET['facultyName'] : null;
            $subject = isset($_GET['subject']) ? $_GET['subject'] : null;
            $strand = isset($_GET['strand']) ? $_GET['strand'] : null;
            $section = isset($_GET['section']) ? $_GET['section'] : null;
            $yearLevel = isset($_GET['yearLevel']) ? normalizeYearLevel($_GET['yearLevel']) : null;

            $hasFaculty = !empty($facultyName) && $facultyName !== "All";
            
            // Debug logging
            error_log("=== FACULTY SEARCH DEBUG ===");
            error_log("Faculty Name: " . ($facultyName ? $facultyName : 'Not provided'));
            error_log("Has Faculty: " . ($hasFaculty ? 'YES' : 'NO'));
            // Check if we have only faculty name (no other filters)
            $hasOnlyFaculty = $hasFaculty && 
                             (!$strand || $strand === "All") && 
                             (!$section || $section === "All") && 
                             (!$yearLevel || $yearLevel === "All") && 
                             (!$subject || $subject === "All");
            
            // Check if we have faculty + strand only (show all students of faculty with that strand)
            $hasFacultyAndStrandOnly = $hasFaculty && $strand && $strand !== "All" && 
                                       (!$section || $section === "All") && 
                                       (!$yearLevel || $yearLevel === "All") && 
                                       (!$subject || $subject === "All");
            
            $hasOtherFilters = (!empty($subject) && $subject !== "All") || 
                              (!empty($strand) && $strand !== "All" && !$hasFacultyAndStrandOnly) || 
                              (!empty($section) && $section !== "All") || 
                              (!empty($yearLevel) && $yearLevel !== "All");

            // Check if we have filters but no faculty (should show faculty list)
            $hasFiltersNoFaculty = !$hasFaculty && (
                (!empty($subject) && $subject !== "All") ||
                (!empty($strand) && $strand !== "All") ||
                (!empty($section) && $section !== "All") ||
                (!empty($yearLevel) && $yearLevel !== "All")
            );

            if ($hasFaculty) {
                error_log("Taking FACULTY branch - should return students");
                // Check if we have faculty + strand + year level filter
                $hasFacultyStrandYearLevel = $hasFaculty && $strand && $strand !== "All" && 
                                            $yearLevel && $yearLevel !== "All" &&
                                            (!$section || $section === "All") && 
                                            (!$subject || $subject === "All");
                
                // Check if we have faculty + year level filter (all strands in that grade)
                $hasFacultyYearLevel = $hasFaculty && $yearLevel && $yearLevel !== "All" && 
                                      (!$strand || $strand === "All") && 
                                      (!$section || $section === "All") && 
                                      (!$subject || $subject === "All");
                
                // Check if we have faculty + strand filter (show all students of faculty with that strand)
                $hasFacultyAndStrand = $hasFaculty && $strand && $strand !== "All" && 
                                       (!$section || $section === "All") && 
                                       (!$yearLevel || $yearLevel === "All") && 
                                       (!$subject || $subject === "All");
                
                if ($hasOnlyFaculty) {
                    // Show ALL students of faculty (all grades/strands/sections they handle)
                    $studentSql = "SELECT DISTINCT
                                    e.student_id,
                                    p.first_name,
                                    p.last_name,
                                    p.middle_name,
                                    CONCAT(p.last_name, ', ', p.first_name, 
                                           CASE WHEN p.middle_name IS NOT NULL AND p.middle_name != '' 
                                           THEN CONCAT(' ', SUBSTRING(p.middle_name, 1, 1), '.') 
                                           ELSE '' END) as student_name,
                                    e.grade_level,
                                    e.strand_track as strand,
                                    e.section,
                                    s.description as subject,
                                    s.section as faculty_section
                                   FROM subjects s
                                   INNER JOIN enrollmentdata e ON (
                                       s.strand = e.strand_track AND
                                       s.section = e.section AND
                                       (REPLACE(e.grade_level, 'Grade ', '') = s.grade OR
                                        e.grade_level = CONCAT('Grade ', s.grade))
                                   )
                                   INNER JOIN personalinfo p ON e.student_id = p.student_id
                                   WHERE s.teacher = ?";
                    
                    $params = [$facultyName];
                    $types = "s";
                } else if ($hasFacultyStrandYearLevel) {
                    // Show students of faculty with specific strand and year level
                    // subjects.grade has numbers (11, 12)
                    // enrollmentdata.grade_level has text (Grade 11, Grade 12)
                    // IMPORTANT: Must match section too, so faculty only sees their own sections
                    $studentSql = "SELECT DISTINCT
                                    e.student_id,
                                    p.first_name,
                                    p.last_name,
                                    p.middle_name,
                                    CONCAT(p.last_name, ', ', p.first_name, 
                                           CASE WHEN p.middle_name IS NOT NULL AND p.middle_name != '' 
                                           THEN CONCAT(' ', SUBSTRING(p.middle_name, 1, 1), '.') 
                                           ELSE '' END) as student_name,
                                    e.grade_level,
                                    e.strand_track as strand,
                                    e.section,
                                    s.description as subject,
                                    s.section as faculty_section
                                   FROM subjects s
                                   INNER JOIN enrollmentdata e ON (
                                       s.strand = e.strand_track AND
                                       s.section = e.section AND
                                       (REPLACE(e.grade_level, 'Grade ', '') = s.grade OR
                                        e.grade_level = CONCAT('Grade ', s.grade))
                                   )
                                   INNER JOIN personalinfo p ON e.student_id = p.student_id
                                   WHERE s.teacher = ? 
                                   AND s.strand = ? 
                                   AND s.grade = ?";
                    
                    $params = [$facultyName, $strand, $yearLevel];
                    $types = "sss";
                } else if ($hasFacultyYearLevel) {
                    // Show all students of faculty in specific year level (all strands they teach in that level)
                    // subjects.grade has numbers (11, 12)
                    // enrollmentdata.grade_level has text (Grade 11, Grade 12)
                    $studentSql = "SELECT DISTINCT
                                    e.student_id,
                                    p.first_name,
                                    p.last_name,
                                    p.middle_name,
                                    CONCAT(p.last_name, ', ', p.first_name, 
                                           CASE WHEN p.middle_name IS NOT NULL AND p.middle_name != '' 
                                           THEN CONCAT(' ', SUBSTRING(p.middle_name, 1, 1), '.') 
                                           ELSE '' END) as student_name,
                                    e.grade_level,
                                    e.strand_track as strand,
                                    e.section,
                                    s.description as subject,
                                    s.section as faculty_section
                                   FROM subjects s
                                   INNER JOIN enrollmentdata e ON (
                                       s.strand = e.strand_track AND
                                       s.section = e.section AND
                                       (REPLACE(e.grade_level, 'Grade ', '') = s.grade OR
                                        e.grade_level = CONCAT('Grade ', s.grade))
                                   )
                                   INNER JOIN personalinfo p ON e.student_id = p.student_id
                                   WHERE s.teacher = ? 
                                   AND s.grade = ?";
                    
                    $params = [$facultyName, $yearLevel];
                    $types = "ss";
                } else if ($hasFacultyAndStrand) {
                    // Show all students of faculty with specific strand (both Grade 11 and 12 if they teach both)
                    // Match strand and section, ignoring grade level
                    $studentSql = "SELECT DISTINCT
                                    e.student_id,
                                    p.first_name,
                                    p.last_name,
                                    p.middle_name,
                                    CONCAT(p.last_name, ', ', p.first_name, 
                                           CASE WHEN p.middle_name IS NOT NULL AND p.middle_name != '' 
                                           THEN CONCAT(' ', SUBSTRING(p.middle_name, 1, 1), '.') 
                                           ELSE '' END) as student_name,
                                    e.grade_level,
                                    e.strand_track as strand,
                                    e.section,
                                    s.description as subject,
                                    s.section as faculty_section
                                   FROM subjects s
                                   INNER JOIN enrollmentdata e ON (
                                       s.strand = e.strand_track AND
                                       s.section = e.section AND
                                       (REPLACE(e.grade_level, 'Grade ', '') = s.grade OR
                                        e.grade_level = CONCAT('Grade ', s.grade))
                                   )
                                   INNER JOIN personalinfo p ON e.student_id = p.student_id
                                   WHERE s.teacher = ? AND s.strand = ?";
                    
                    $params = [$facultyName, $strand];
                    $types = "ss";
                } else {
                    // Regular faculty filter with specific grade/section matching
                    // subjects.grade has numbers (11, 12)
                    // enrollmentdata.grade_level has text (Grade 11, Grade 12)
                    $studentSql = "SELECT DISTINCT
                                    e.student_id,
                                    p.first_name,
                                    p.last_name,
                                    p.middle_name,
                                    CONCAT(p.last_name, ', ', p.first_name, 
                                           CASE WHEN p.middle_name IS NOT NULL AND p.middle_name != '' 
                                           THEN CONCAT(' ', SUBSTRING(p.middle_name, 1, 1), '.') 
                                           ELSE '' END) as student_name,
                                    e.grade_level,
                                    e.strand_track as strand,
                                    e.section,
                                    s.description as subject,
                                    s.section as faculty_section
                                   FROM subjects s
                                   INNER JOIN enrollmentdata e ON (
                                       (REPLACE(e.grade_level, 'Grade ', '') = s.grade OR
                                        e.grade_level = CONCAT('Grade ', s.grade))
                                       AND s.strand = e.strand_track 
                                       AND s.section = e.section
                                   )
                                   INNER JOIN personalinfo p ON e.student_id = p.student_id
                                   WHERE s.teacher = ?";
                    
                    $params = [$facultyName];
                    $types = "s";
                    
                    if ($strand && $strand !== "All") {
                        $studentSql .= " AND s.strand = ?";
                        $params[] = $strand;
                        $types .= "s";
                    }
                    
                    if ($section && $section !== "All") {
                        $studentSql .= " AND s.section = ?";
                        $params[] = $section;
                        $types .= "s";
                    }
                    
                    if ($yearLevel && $yearLevel !== "All") {
                        $studentSql .= " AND s.grade = ?";
                        $params[] = $yearLevel;
                        $types .= "s";
                    }
                    
                    if ($subject && $subject !== "All") {
                        $studentSql .= " AND s.description = ?";
                        $params[] = $subject;
                        $types .= "s";
                    }
                }
                
                $studentSql .= " ORDER BY p.last_name, p.first_name";
                    
                    $stmt = $conn->prepare($studentSql);
                    if ($stmt === false) {
                        throw new Exception("Failed to prepare students query: " . $conn->error);
                    }
                    
                // Debug logging
                error_log("=== FACULTY SEARCH DEBUG ===");
                error_log("Faculty Name: " . $facultyName);
                error_log("Strand: " . ($strand ? $strand : 'Not set'));
                error_log("Year Level: " . ($yearLevel ? $yearLevel : 'Not set'));
                error_log("Section: " . ($section ? $section : 'Not set'));
                error_log("Subject: " . ($subject ? $subject : 'Not set'));
                error_log("Query Type: " . ($hasOnlyFaculty ? 'Faculty Only' : ($hasFacultyStrandYearLevel ? 'Faculty+Strand+YearLevel' : ($hasFacultyYearLevel ? 'Faculty+YearLevel' : ($hasFacultyAndStrand ? 'Faculty+Strand' : 'Other')))));
                error_log("SQL: " . $studentSql);
                error_log("Params: " . json_encode($params));
                    
                $stmt->bind_param($types, ...$params);
                    $stmt->execute();
                    $result = $stmt->get_result();
                
                $students = [];
                $addedStudents = []; // Track unique students
                    
                    while ($row = $result->fetch_assoc()) {
                        // Check if student already added (avoid duplicates)
                        $studentKey = $row['student_id'] . '_' . $row['grade_level'] . '_' . $row['strand'] . '_' . $row['section'];
                        if (!isset($addedStudents[$studentKey])) {
                            // Keep the grade_level as is from enrollmentdata
                            $row['year_level'] = $row['grade_level'];
                            $students[] = $row;
                            $addedStudents[$studentKey] = true;
                        }
                    }
                    $stmt->close();
                
                // Debug logging - results
                error_log("Total Students Found: " . count($students));
                if (count($students) > 0) {
                    error_log("First 3 students:");
                    foreach (array_slice($students, 0, 3) as $i => $s) {
                        error_log("  " . ($i+1) . ". " . $s['student_name'] . " - " . $s['grade_level'] . " " . $s['strand'] . " - " . $s['section']);
                    }
                }
                error_log("===========================");
                
                $response['data'] = $students;
                $response['count'] = count($students);
                $response['type'] = 'students';
                $response['facultyName'] = $facultyName;
                $response['hasOtherFilters'] = $hasOtherFilters;
                $response['strand'] = $strand;
                $response['yearLevel'] = $yearLevel;
                $response['hasOnlyFaculty'] = $hasOnlyFaculty;
                $response['hasFacultyStrandYearLevel'] = $hasFacultyStrandYearLevel;
                $response['hasFacultyYearLevel'] = $hasFacultyYearLevel;
                
                error_log("Setting response type to: students");
                error_log("Students count: " . count($students));
            } else {
                error_log("Taking NO FACULTY branch - should return faculty list");
                // No faculty name provided - show faculty list based on filters
                $faculty = [];
                
                // Always use subjects table for more accurate faculty-subject relationships
                $sql = "SELECT DISTINCT 
                            s.teacher as faculty_name,
                            s.strand,
                            s.grade as year_level,
                            s.description as subject,
                            s.section
                        FROM subjects s 
                        WHERE s.teacher IS NOT NULL AND s.teacher != ''";
                
                $params = [];
                $types = "";
                
                // Apply filters
                if ($subject && $subject !== "All") {
                    $sql .= " AND s.description = ?";
                    $params[] = $subject;
                    $types .= "s";
                }
                
                if ($strand && $strand !== "All") {
                    $sql .= " AND s.strand = ?";
                    $params[] = $strand;
                    $types .= "s";
                }
                
                if ($yearLevel && $yearLevel !== "All") {
                    $sql .= " AND s.grade = ?";
                    $params[] = $yearLevel;
                    $types .= "s";
                }
                
                if ($section && $section !== "All") {
                    $sql .= " AND s.section = ?";
                    $params[] = $section;
                    $types .= "s";
                }
                
                $sql .= " ORDER BY s.teacher, s.strand, s.grade, s.section";
                
                // Debug logging
                error_log("=== FACULTY LIST SEARCH DEBUG ===");
                error_log("Subject: " . ($subject ? $subject : 'Not set'));
                error_log("Strand: " . ($strand ? $strand : 'Not set'));
                error_log("Year Level: " . ($yearLevel ? $yearLevel : 'Not set'));
                error_log("Section: " . ($section ? $section : 'Not set'));
                error_log("SQL: " . $sql);
                error_log("Params: " . json_encode($params));
                
                if (!empty($params)) {
                    $stmt = $conn->prepare($sql);
                    if ($stmt === false) {
                        throw new Exception("Failed to prepare faculty query: " . $conn->error);
                    }
                    
                    $stmt->bind_param($types, ...$params);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    while ($row = $result->fetch_assoc()) {
                        // Format year level consistently
                        if (isset($row['year_level'])) {
                            if ($yearLevel && $yearLevel !== "All") {
                                // If filtering by specific year level, show only that year level
                                $row['year_level'] = $yearLevel;
                            } else {
                                // Show the actual grade level from subjects table
                                $row['year_level'] = $row['year_level'];
                            }
                        }
                        $faculty[] = $row;
                    }
                    
                    $stmt->close();
                } else {
                    // No filters - get all faculty
                    $result = $conn->query($sql);
                    
                    while ($row = $result->fetch_assoc()) {
                        // Format year level consistently
                        if (isset($row['year_level'])) {
                            $row['year_level'] = $row['year_level'];
                        }
                        $faculty[] = $row;
                    }
                }
                
                // Debug logging - results
                error_log("Total Faculty Found: " . count($faculty));
                if (count($faculty) > 0) {
                    error_log("First 3 faculty:");
                    foreach (array_slice($faculty, 0, 3) as $i => $f) {
                        error_log("  " . ($i+1) . ". " . $f['faculty_name'] . " - " . $f['year_level'] . " " . $f['strand'] . " - " . $f['section']);
                    }
                }
                error_log("===============================");
                
                $response['data'] = $faculty;
                $response['count'] = count($faculty);
                $response['type'] = 'faculty';
                
                error_log("Setting response type to: faculty");
                error_log("Faculty count: " . count($faculty));
            }
            break;

        default:
            sendError("Invalid request type");
    }

    $conn->close();
    sendJsonResponse($response);

} catch (Exception $e) {
    error_log("API Error: " . $e->getMessage());
    sendError("An error occurred: " . $e->getMessage());
} finally {
    // Clean output buffer before exit
    if (ob_get_length()) ob_end_clean();
}
?>