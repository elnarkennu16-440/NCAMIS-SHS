<?php
// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// CORS headers
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

// Database connection setup
$servername = "localhost";
$username = "u572625467_group_v";  // Your Hostinger database username
$password = "Northills_12345";   // Replace with your actual password
$dbname = "u572625467_northillscoa";  // Your Hostinger database name

// Create the connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check the database connection
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    echo json_encode(["success" => false, "message" => "Database connection failed."]);
    exit();
}

// Initialize response array
$response = ['success' => true];

// Check if this is a request for sections based on strand
if (isset($_GET['getSections']) && $_GET['getSections'] === 'true') {
    $strandParam = isset($_GET['strand']) ? $_GET['strand'] : null;
    
    if ($strandParam && $strandParam !== "All") {
        // Fetch sections for the specific strand
        $sql = "SELECT DISTINCT section FROM strands WHERE LOWER(strand) = LOWER(?) AND section IS NOT NULL AND section != '' ORDER BY section";
        
        $stmt = $conn->prepare($sql);
        
        if ($stmt === false) {
            error_log("Prepare failed: " . $conn->error);
            echo json_encode(["success" => false, "message" => "Database query preparation failed."]);
            exit();
        }
        
        $stmt->bind_param("s", $strandParam);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $sections = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $sections[] = $row['section'];
            }
        }
        
        $response['sections'] = $sections;
        $stmt->close();
    } else {
        // Return all sections if no strand is specified or "All" is selected
        $sql = "SELECT DISTINCT section FROM strands WHERE section IS NOT NULL AND section != '' ORDER BY section";
        $result = $conn->query($sql);
        
        $sections = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $sections[] = $row['section'];
            }
        }
        
        $response['sections'] = $sections;
    }
    
    // Return the response and exit
    echo json_encode($response);
    $conn->close();
    exit();
}

// Get the columns from both tables to ensure we're using the correct ones
$columnsQuery = "DESCRIBE personalinfo";
$columnsResult = $conn->query($columnsQuery);
$personalInfoColumns = [];
if ($columnsResult && $columnsResult->num_rows > 0) {
    while ($row = $columnsResult->fetch_assoc()) {
        $personalInfoColumns[] = $row['Field'];
    }
}

$columnsQuery = "DESCRIBE enrollmentdata";
$columnsResult = $conn->query($columnsQuery);
$enrollmentColumns = [];
if ($columnsResult && $columnsResult->num_rows > 0) {
    while ($row = $columnsResult->fetch_assoc()) {
        $enrollmentColumns[] = $row['Field'];
    }
}

// Fetch strands from the strands table for dropdown
$strandsSql = "SELECT DISTINCT strand FROM strands ORDER BY strand";
$strandsResult = $conn->query($strandsSql);
$strandOptions = [];

if ($strandsResult && $strandsResult->num_rows > 0) {
    while ($row = $strandsResult->fetch_assoc()) {
        $strandOptions[] = $row['strand'];
    }
}
$response['strandOptions'] = $strandOptions;

// Fetch sections from strands table for dropdown
$sectionSql = "SELECT DISTINCT section FROM strands WHERE section IS NOT NULL AND section != '' ORDER BY section";
$sectionResult = $conn->query($sectionSql);
$sectionOptions = [];

if ($sectionResult && $sectionResult->num_rows > 0) {
    while ($row = $sectionResult->fetch_assoc()) {
        $sectionOptions[] = $row['section'];
    }
}
$response['sectionOptions'] = $sectionOptions;

// Fetch school years from enrollmentdata table for dropdown - extract individual years
$schoolYearSql = "SELECT DISTINCT school_year FROM enrollmentdata WHERE school_year IS NOT NULL AND school_year != '' ORDER BY school_year DESC";
$schoolYearResult = $conn->query($schoolYearSql);
$schoolYearOptions = [];
$allYears = [];

if ($schoolYearResult && $schoolYearResult->num_rows > 0) {
    while ($row = $schoolYearResult->fetch_assoc()) {
        $schoolYear = $row['school_year'];
        
        // Extract years from school year format (e.g., "2025-2026" -> [2025, 2026])
        if (preg_match('/(\d{4})-(\d{4})/', $schoolYear, $matches)) {
            $startYear = (int)$matches[1];
            $endYear = (int)$matches[2];
            
            // Add both years to the list
            if (!in_array($startYear, $allYears)) {
                $allYears[] = $startYear;
            }
            if (!in_array($endYear, $allYears)) {
                $allYears[] = $endYear;
            }
        } else if (preg_match('/(\d{4})/', $schoolYear, $matches)) {
            // Handle single year format
            $year = (int)$matches[1];
            if (!in_array($year, $allYears)) {
                $allYears[] = $year;
            }
        }
    }
}

// Sort years in descending order
rsort($allYears);
$schoolYearOptions = $allYears;
$response['schoolYearOptions'] = $schoolYearOptions;

// Get search parameters
$name = isset($_GET['name']) ? $_GET['name'] : null;
$province = isset($_GET['province']) ? $_GET['province'] : null;
$municipality = isset($_GET['municipality']) ? $_GET['municipality'] : null;
$barangay = isset($_GET['barangay']) ? $_GET['barangay'] : null;
$birthday = isset($_GET['birthday']) ? $_GET['birthday'] : null;
$religion = isset($_GET['religion']) ? $_GET['religion'] : null;
$gender = isset($_GET['gender']) ? $_GET['gender'] : null;
$strand = isset($_GET['strand']) ? $_GET['strand'] : null;
$section = isset($_GET['section']) ? $_GET['section'] : null;
$yearLevel = isset($_GET['yearLevel']) ? $_GET['yearLevel'] : null;
$schoolYearFrom = isset($_GET['schoolYearFrom']) ? $_GET['schoolYearFrom'] : null;
$schoolYearTo = isset($_GET['schoolYearTo']) ? $_GET['schoolYearTo'] : null;
$ageFrom = isset($_GET['ageFrom']) ? (int)$_GET['ageFrom'] : null;
$ageTo = isset($_GET['ageTo']) ? (int)$_GET['ageTo'] : null;
$gradesFrom = isset($_GET['gradesFrom']) ? (float)$_GET['gradesFrom'] : null;
$gradesTo = isset($_GET['gradesTo']) ? (float)$_GET['gradesTo'] : null;
$academicStatus = isset($_GET['academicStatus']) ? $_GET['academicStatus'] : null;
$tuitionFeeStatus = isset($_GET['tuitionFeeStatus']) ? $_GET['tuitionFeeStatus'] : null;
$curriculum = isset($_GET['curriculum']) ? $_GET['curriculum'] : null;
$paymentCollectionDate = isset($_GET['paymentCollectionDate']) ? $_GET['paymentCollectionDate'] : null;

// Track which fields were used in the search for dynamic column display
$searchedFields = ['name']; // Always include name

// Add fields based on which parameters were provided
if (!empty($province)) $searchedFields[] = 'province';
if (!empty($municipality)) $searchedFields[] = 'municipality';
if (!empty($barangay)) $searchedFields[] = 'barangay';
if (!empty($birthday)) $searchedFields[] = 'birthday';
if (!empty($religion)) $searchedFields[] = 'religion';
if (!empty($gender)) $searchedFields[] = 'gender';
if (!empty($strand)) $searchedFields[] = 'strand';
if (!empty($section)) $searchedFields[] = 'section';
if (!empty($yearLevel)) $searchedFields[] = 'grade_level';
if (!empty($schoolYearFrom) || !empty($schoolYearTo)) $searchedFields[] = 'school_year';
if (!empty($ageFrom) && !empty($ageTo)) $searchedFields[] = 'age';
if (($gradesFrom !== null && $gradesFrom !== '') || ($gradesTo !== null && $gradesTo !== '')) $searchedFields[] = 'grades';
if (!empty($academicStatus)) $searchedFields[] = 'academic_status';
if (!empty($tuitionFeeStatus)) $searchedFields[] = 'tuition_fee_status';
if (!empty($curriculum)) $searchedFields[] = 'curriculum';

// Special cases
if (!empty($name)) {
    $searchedFields = ['name', 'email', 'grade_level', 'strand', 'section'];
}

// Check if birthday or date_of_birth is the right column
$birthdayColumn = in_array('birthday', $personalInfoColumns) ? 'birthday' : 'date_of_birth';

// Check if payment collection date filter is applied
$hasPaymentCollection = !empty($paymentCollectionDate);

// FIXED: Main SQL query with proper tuition fee status logic
if ($hasPaymentCollection) {
    // When payment collection filter is applied, join with payments table
    $sql = "SELECT DISTINCT
                p.student_id,
                p.first_name,
                p.middle_name,
                p.last_name,
                p.sex AS gender,
                p.$birthdayColumn AS birthday,
                p.religion,
                p.email,
                e.grade_level,
                e.strand_track,
                e.section,
                e.school_year,
                e.curriculum,
                pa.province,
                pa.municipality,
                pa.barangay,
                fs.status AS finalstep_status,
                pay.mode_of_payment,
                pay.date AS payment_date,
                pay.amount_paid,
                COALESCE(
                    (SELECT AVG(final_grade) 
                     FROM grades g 
                     WHERE g.student_id = p.student_id 
                     GROUP BY g.student_id), 
                    NULL
                ) AS final_grade,
                CASE 
                    WHEN UPPER(fs.status) IN ('GRADUATE', 'GRADUATED') THEN 'GRADUATED'
                    WHEN UPPER(fs.status) IN ('DROP', 'DROPPED') THEN 'DROPPED'
                    WHEN UPPER(fs.status) IN ('TRANSFER', 'TRANSFERRED') THEN 'TRANSFERRED'
                    WHEN (SELECT AVG(final_grade) FROM grades g WHERE g.student_id = p.student_id GROUP BY g.student_id) >= 75 THEN 'PASSED'
                    WHEN (SELECT AVG(final_grade) FROM grades g WHERE g.student_id = p.student_id GROUP BY g.student_id) < 75 THEN 'FAILED'
                    ELSE NULL
                END AS academic_status,
                COALESCE(
                    (SELECT 
                        CASE 
                            WHEN pay2.mode_of_payment = 'Voucher' THEN 'Voucher'
                            WHEN pay2.mode_of_payment IN ('Cash', 'Online Payment') AND LOWER(pay2.remarks) LIKE '%fully paid%' THEN 'Fully Paid'
                            WHEN pay2.mode_of_payment IN ('Cash', 'Online Payment') AND LOWER(pay2.remarks) LIKE '%partial%' THEN 'Partial'
                            ELSE 'No Payment'
                        END
                     FROM payments pay2 
                     WHERE pay2.student_id = p.student_id 
                     LIMIT 1), 
                    'No Payment'
                ) AS tuition_fee_status
            FROM 
                personalinfo p
            INNER JOIN 
                payments pay ON p.student_id = pay.student_id
            LEFT JOIN 
                enrollmentdata e ON p.student_id = e.student_id
            LEFT JOIN 
                permanent_address pa ON p.student_id = pa.student_id
            LEFT JOIN 
                finalstep fs ON p.student_id = fs.student_id";
} else {
    // Regular query without payment collection filter
    $sql = "SELECT DISTINCT
                p.student_id,
                p.first_name,
                p.middle_name,
                p.last_name,
                p.sex AS gender,
                p.$birthdayColumn AS birthday,
                p.religion,
                p.email,
                e.grade_level,
                e.strand_track,
                e.section,
                e.school_year,
                e.curriculum,
                pa.province,
                pa.municipality,
                pa.barangay,
                fs.status AS finalstep_status,
                COALESCE(
                    (SELECT AVG(final_grade) 
                     FROM grades g 
                     WHERE g.student_id = p.student_id 
                     GROUP BY g.student_id), 
                    NULL
                ) AS final_grade,
                CASE 
                    WHEN UPPER(fs.status) IN ('GRADUATE', 'GRADUATED') THEN 'GRADUATED'
                    WHEN UPPER(fs.status) IN ('DROP', 'DROPPED') THEN 'DROPPED'
                    WHEN UPPER(fs.status) IN ('TRANSFER', 'TRANSFERRED') THEN 'TRANSFERRED'
                    WHEN (SELECT AVG(final_grade) FROM grades g WHERE g.student_id = p.student_id GROUP BY g.student_id) >= 75 THEN 'PASSED'
                    WHEN (SELECT AVG(final_grade) FROM grades g WHERE g.student_id = p.student_id GROUP BY g.student_id) < 75 THEN 'FAILED'
                    ELSE NULL
                END AS academic_status,
                COALESCE(
                    (SELECT pay.mode_of_payment
                     FROM payments pay 
                     WHERE pay.student_id = p.student_id 
                     LIMIT 1), 
                    NULL
                ) AS mode_of_payment,
                COALESCE(
                    (SELECT pay.remarks
                     FROM payments pay 
                     WHERE pay.student_id = p.student_id 
                     LIMIT 1), 
                    NULL
                ) AS payment_remarks,
                COALESCE(
                    (SELECT 
                        CASE 
                            WHEN pay.mode_of_payment = 'Voucher' THEN 'Voucher'
                            WHEN pay.mode_of_payment IN ('Cash', 'Online Payment') AND LOWER(pay.remarks) LIKE '%fully paid%' THEN 'Fully Paid'
                            WHEN pay.mode_of_payment IN ('Cash', 'Online Payment') AND LOWER(pay.remarks) LIKE '%partial%' THEN 'Partial'
                            ELSE 'No Payment'
                        END
                     FROM payments pay 
                     WHERE pay.student_id = p.student_id 
                     LIMIT 1), 
                    'No Payment'
                ) AS tuition_fee_status
            FROM 
                personalinfo p
            LEFT JOIN 
                enrollmentdata e ON p.student_id = e.student_id
            LEFT JOIN 
                permanent_address pa ON p.student_id = pa.student_id
            LEFT JOIN 
                finalstep fs ON p.student_id = fs.student_id";
}

$where_added = false;
$params = [];
$types = "";

// Add WHERE clause
$sql .= " WHERE 1=1";
$where_added = true;

// Add conditions based on search parameters
if ($name) {
    // Split the name to search in first, middle, or last name
    $nameParts = explode(" ", $name);
    $nameConditions = [];
    
    // Create a more comprehensive search for names
    foreach ($nameParts as $part) {
        if (trim($part) !== "") {
            $nameConditions[] = "(LOWER(p.first_name) LIKE LOWER(?) OR LOWER(p.middle_name) LIKE LOWER(?) OR LOWER(p.last_name) LIKE LOWER(?))";
            $part = "%$part%";
            $params[] = $part;
            $params[] = $part;
            $params[] = $part;
            $types .= "sss";
        }
    }
    
    if (!empty($nameConditions)) {
        $sql .= " AND (" . implode(" OR ", $nameConditions) . ")";
    }
}

// Province filter
if ($province) {
    $sql .= " AND LOWER(pa.province) LIKE LOWER(?)";
    $params[] = "%$province%";
    $types .= "s";
}

// Municipality filter
if ($municipality) {
    $sql .= " AND LOWER(pa.municipality) LIKE LOWER(?)";
    $params[] = "%$municipality%";
    $types .= "s";
}

// Barangay filter
if ($barangay) {
    $sql .= " AND LOWER(pa.barangay) LIKE LOWER(?)";
    $params[] = "%$barangay%";
    $types .= "s";
}

if ($birthday) {
    $sql .= " AND p.$birthdayColumn = ?";
    $params[] = $birthday;
    $types .= "s";
}

if ($religion) {
    // Case-insensitive partial match search for religion
    $sql .= " AND LOWER(p.religion) LIKE LOWER(?)";
    $params[] = "%$religion%";
    $types .= "s";
}

if ($gender) {
    $sql .= " AND LOWER(p.sex) = LOWER(?)";
    $params[] = $gender;
    $types .= "s";
}

if ($strand) {
    // Make the strand search case-insensitive for better matching
    $sql .= " AND LOWER(e.strand_track) = LOWER(?)";
    $params[] = $strand;
    $types .= "s";
}

if ($section) {
    // Make the section search case-insensitive for better matching
    $sql .= " AND LOWER(e.section) = LOWER(?)";
    $params[] = $section;
    $types .= "s";
}

if ($yearLevel) {
    // Handle both formats: "Grade 11" and "11"
    $numericYearLevel = preg_replace('/[^0-9]/', '', $yearLevel);
    
    // Create condition to match both "Grade 11" and "11"
    $sql .= " AND (e.grade_level = ? OR e.grade_level = ? OR e.grade_level = ?)";
    $params[] = $numericYearLevel;
    $params[] = "Grade " . $numericYearLevel;
    $params[] = "grade " . $numericYearLevel;
    $types .= "sss";
}

if ($schoolYearFrom && $schoolYearTo) {
    // Handle range of years (e.g., from 2025 to 2027)
    $fromYear = (int)$schoolYearFrom;
    $toYear = (int)$schoolYearTo;
    
    // Create school year ranges that fall within the selected range
    $schoolYearConditions = [];
    for ($year = $fromYear; $year <= $toYear; $year++) {
        $nextYear = $year + 1;
        $schoolYearRange = $year . '-' . $nextYear;
        $schoolYearConditions[] = "e.school_year = ?";
        $params[] = $schoolYearRange;
        $types .= "s";
    }
    
    if (!empty($schoolYearConditions)) {
        $sql .= " AND (" . implode(" OR ", $schoolYearConditions) . ")";
    }
} elseif ($schoolYearFrom) {
    // Single year selection
    $fromYear = (int)$schoolYearFrom;
    $nextYear = $fromYear + 1;
    $schoolYearRange = $fromYear . '-' . $nextYear;
    
    $sql .= " AND e.school_year = ?";
    $params[] = $schoolYearRange;
    $types .= "s";
}

if ($ageFrom !== null && $ageTo !== null) {
    // Calculate date range based on age - INCLUDE the boundary ages
    $currentDate = date('Y-m-d');
    $fromDate = date('Y-m-d', strtotime("-" . ($ageTo + 1) . " years +1 day", strtotime($currentDate)));
    $toDate = date('Y-m-d', strtotime("-$ageFrom years", strtotime($currentDate)));
    
    $sql .= " AND p.$birthdayColumn BETWEEN ? AND ?";
    $params[] = $fromDate;
    $params[] = $toDate;
    $types .= "ss";
}

// Handle grades filter with subquery - now supports range
if ($gradesFrom !== null && $gradesTo !== null) {
    // Filter students whose average grade is between gradesFrom and gradesTo
    $sql .= " AND p.student_id IN (
        SELECT student_id 
        FROM grades 
        GROUP BY student_id 
        HAVING AVG(final_grade) >= ? AND AVG(final_grade) <= ?
    )";
    $params[] = $gradesFrom;
    $params[] = $gradesTo;
    $types .= "dd";
} elseif ($gradesFrom !== null) {
    // Filter students whose average grade is >= gradesFrom
    $sql .= " AND p.student_id IN (
        SELECT student_id 
        FROM grades 
        GROUP BY student_id 
        HAVING AVG(final_grade) >= ?
    )";
    $params[] = $gradesFrom;
    $types .= "d";
} elseif ($gradesTo !== null) {
    // Filter students whose average grade is <= gradesTo
    $sql .= " AND p.student_id IN (
        SELECT student_id 
        FROM grades 
        GROUP BY student_id 
        HAVING AVG(final_grade) <= ?
    )";
    $params[] = $gradesTo;
    $types .= "d";
}

if ($academicStatus) {
    switch(strtoupper($academicStatus)) {
        case 'GRADUATED':
            $sql .= " AND UPPER(fs.status) IN ('GRADUATE', 'GRADUATED')";
            break;
        case 'DROPPED':
            $sql .= " AND UPPER(fs.status) IN ('DROP', 'DROPPED')";
            break;
        case 'TRANSFERRED':
        case 'TRANSFER':
            $sql .= " AND UPPER(fs.status) IN ('TRANSFER', 'TRANSFERRED')";
            break;
        case 'PASSED':
            $sql .= " AND (
                UPPER(COALESCE(fs.status, '')) NOT IN ('GRADUATE', 'GRADUATED', 'DROP', 'DROPPED', 'TRANSFER', 'TRANSFERRED')
                AND (SELECT AVG(final_grade) FROM grades g WHERE g.student_id = p.student_id GROUP BY g.student_id) >= 75
            )";
            break;
        case 'FAILED':
            $sql .= " AND (
                UPPER(COALESCE(fs.status, '')) NOT IN ('GRADUATE', 'GRADUATED', 'DROP', 'DROPPED', 'TRANSFER', 'TRANSFERRED')
                AND (SELECT AVG(final_grade) FROM grades g WHERE g.student_id = p.student_id GROUP BY g.student_id) < 75
            )";
            break;
    }
}

// FIXED: Corrected tuition fee status filter logic
if ($tuitionFeeStatus) {
    if ($tuitionFeeStatus === 'Voucher') {
        // Filter for Voucher based on mode_of_payment = 'Voucher'
        $sql .= " AND p.student_id IN (
            SELECT student_id 
            FROM payments 
            WHERE mode_of_payment = 'Voucher'
        )";
    } elseif ($tuitionFeeStatus === 'Fully Paid') {
        // Filter for Fully Paid based ONLY on remarks containing 'fully paid' (ALL payment modes)
        $sql .= " AND p.student_id IN (
            SELECT student_id 
            FROM payments 
            WHERE LOWER(remarks) LIKE '%fully paid%'
        )";
    } elseif ($tuitionFeeStatus === 'Partial') {
        // Filter for Partial based on remarks containing 'partial'
        $sql .= " AND p.student_id IN (
            SELECT student_id 
            FROM payments 
            WHERE LOWER(remarks) LIKE '%partial%'
            AND LOWER(remarks) NOT LIKE '%fully paid%'
        )";
    } elseif ($tuitionFeeStatus === 'No Payment') {
        $sql .= " AND p.student_id NOT IN (SELECT student_id FROM payments WHERE student_id IS NOT NULL)";
    }
}

// Curriculum filter
if ($curriculum) {
    $sql .= " AND LOWER(e.curriculum) = LOWER(?)";
    $params[] = $curriculum;
    $types .= "s";
}

// Payment Collection Date filter
if ($paymentCollectionDate) {
    // Parse flexible date input with slashes as placeholders
    // Examples: 01/mm/yyyy, dd/12/yyyy, dd/mm/2025, 01/12/2025, etc.
    $dateInput = trim($paymentCollectionDate);
    
    $day = null;
    $month = null;
    $year = null;
    
    // Check if input contains slashes
    if (strpos($dateInput, '/') !== false) {
        // Has slashes - parse as dd/mm/yyyy format
        $dateParts = explode('/', $dateInput);
        
        // Parse day (first part) - check if first part exists and is not empty
        if (isset($dateParts[0]) && trim($dateParts[0]) !== '' && is_numeric(trim($dateParts[0]))) {
            $dayValue = intval(trim($dateParts[0]));
            // Validate day (1-31)
            if ($dayValue >= 1 && $dayValue <= 31) {
                $day = $dayValue;
            }
        }
        
        // Parse month (second part) - check if second part exists and is not empty
        if (isset($dateParts[1]) && trim($dateParts[1]) !== '' && is_numeric(trim($dateParts[1]))) {
            $monthValue = intval(trim($dateParts[1]));
            // Validate month (1-12)
            if ($monthValue >= 1 && $monthValue <= 12) {
                $month = $monthValue;
            }
        }
        
        // Parse year (third part) - check if third part exists and is not empty
        if (isset($dateParts[2]) && trim($dateParts[2]) !== '' && is_numeric(trim($dateParts[2]))) {
            $yearValue = intval(trim($dateParts[2]));
            // Validate year (reasonable range)
            if ($yearValue >= 1900 && $yearValue <= 2100) {
                $year = $yearValue;
            }
        }
    } else {
        // No slashes - could be just year, just month, or just day
        $numericValue = intval($dateInput);
        
        if (strlen($dateInput) == 4 && ($numericValue >= 1900 && $numericValue <= 2100)) {
            // 4 digits - likely a year
            $year = $numericValue;
        } elseif (strlen($dateInput) <= 2 && $numericValue >= 1) {
            // 1-2 digits - could be day or month
            if ($numericValue >= 1 && $numericValue <= 12) {
                // Could be month (1-12) - but prioritize day if ambiguous
                // For now, treat as day if it's a valid day
                if ($numericValue >= 1 && $numericValue <= 31) {
                    $day = $numericValue;
                } else {
                    $month = $numericValue;
                }
            } elseif ($numericValue >= 1 && $numericValue <= 31) {
                // Definitely a day (13-31)
                $day = $numericValue;
            }
        }
    }
    
    if ($hasPaymentCollection) {
        // Debug logging
        error_log("Payment Collection Filter - Input: '$dateInput', Day: " . ($day ?? 'null') . ", Month: " . ($month ?? 'null') . ", Year: " . ($year ?? 'null'));
        
        // When payment collection filter is active, filter by payment date
        if ($day !== null && $month !== null && $year !== null) {
            // Full date: dd/mm/yyyy - exact match
            $dateStr = sprintf("%04d-%02d-%02d", $year, $month, $day);
            $sql .= " AND DATE(pay.date) = ?";
            $params[] = $dateStr;
            $types .= "s";
        } elseif ($day !== null && $month !== null && $year === null) {
            // Day and month: dd/mm - all dates with that day and month (any year)
            $sql .= " AND MONTH(pay.date) = ? AND DAY(pay.date) = ?";
            $params[] = $month;
            $params[] = $day;
            $types .= "ii";
        } elseif ($day !== null && $month === null && $year !== null) {
            // Day and year: dd/yyyy - all dates with that day and year (any month)
            $sql .= " AND YEAR(pay.date) = ? AND DAY(pay.date) = ?";
            $params[] = $year;
            $params[] = $day;
            $types .= "ii";
        } elseif ($day === null && $month !== null && $year !== null) {
            // Month and year: mm/yyyy - all dates in that month and year
            $sql .= " AND YEAR(pay.date) = ? AND MONTH(pay.date) = ?";
            $params[] = $year;
            $params[] = $month;
            $types .= "ii";
        } elseif ($day === null && $month === null && $year !== null) {
            // Year only: yyyy - all dates in that year
            $sql .= " AND YEAR(pay.date) = ?";
            $params[] = $year;
            $types .= "i";
        } elseif ($day === null && $month !== null && $year === null) {
            // Month only: mm - all dates in that month (regardless of year)
            $sql .= " AND MONTH(pay.date) = ?";
            $params[] = $month;
            $types .= "i";
        } elseif ($day !== null && $month === null && $year === null) {
            // Day only: dd - all dates with that day (regardless of month and year)
            // This should match days like 1, 01, 2, 02, etc.
            error_log("Applying day-only filter: DAY = $day");
            $sql .= " AND DAY(pay.date) = ?";
            $params[] = $day;
            $types .= "i";
        }
    }
}

// Add GROUP BY to ensure uniqueness
if ($hasPaymentCollection) {
    // When payment collection filter is active, include payment fields in GROUP BY
    $sql .= " GROUP BY p.student_id, p.first_name, p.middle_name, p.last_name, p.sex, p.$birthdayColumn, p.religion, p.email, e.grade_level, e.strand_track, e.section, e.school_year, e.curriculum, pa.province, pa.municipality, pa.barangay, pay.mode_of_payment, pay.date, pay.amount_paid";
} else {
    $sql .= " GROUP BY p.student_id, p.first_name, p.middle_name, p.last_name, p.sex, p.$birthdayColumn, p.religion, p.email, e.grade_level, e.strand_track, e.section, e.school_year, e.curriculum, pa.province, pa.municipality, pa.barangay";
}

$students = [];

// Execute query with prepared statement if there are parameters
if (!empty($params)) {
    $stmt = $conn->prepare($sql);
    
    // Check if prepare was successful
    if ($stmt === false) {
        error_log("Prepare failed: " . $conn->error);
        $response['success'] = false;
        $response['message'] = "Database query preparation failed: " . $conn->error;
        $response['query'] = $sql;
        echo json_encode($response);
        exit();
    }
    
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            // Format date if needed
            if (isset($row['birthday'])) {
                $row['birthday'] = date('Y-m-d', strtotime($row['birthday']));
            }
            
            // Calculate age
            if (isset($row['birthday'])) {
                $birthDate = new DateTime($row['birthday']);
                $today = new DateTime('today');
                $age = $birthDate->diff($today)->y;
                $row['age'] = $age;
            }
            
            // Determine academic status based on finalstep status first, then grades
            if (isset($row['finalstep_status']) && !empty($row['finalstep_status'])) {
                $status = strtoupper($row['finalstep_status']);
                if (in_array($status, ['GRADUATE', 'GRADUATED'])) {
                    $row['academic_status'] = 'GRADUATED';
                } else if (in_array($status, ['DROP', 'DROPPED'])) {
                    $row['academic_status'] = 'DROPPED';
                } else if (in_array($status, ['TRANSFER', 'TRANSFERRED'])) {
                    $row['academic_status'] = 'TRANSFERRED';
                }
            }
            // Check grades if no finalstep status or if finalstep status is empty
            if ((!isset($row['finalstep_status']) || empty($row['finalstep_status'])) && isset($row['final_grade'])) {
                $row['academic_status'] = $row['final_grade'] >= 75 ? 'PASSED' : 'FAILED';
            }
            
            // Override tuition_fee_status display based on filter applied
            if ($tuitionFeeStatus === 'Fully Paid') {
                $row['tuition_fee_status'] = 'Fully Paid';
            } elseif ($tuitionFeeStatus === 'Partial') {
                $row['tuition_fee_status'] = 'Partial';
            }
            
            // Clean up the tuition fee status display for Partial remarks only
            if (isset($row['tuition_fee_status'])) {
                if (strpos($row['tuition_fee_status'], 'Partial') !== false && strpos($row['tuition_fee_status'], 'reference') !== false) {
                    $row['tuition_fee_status'] = 'Partial';
                }
            }
            
            $students[] = $row;
        }
    }
    
    $stmt->close();
} else {
    // If no search parameters, execute simple query
    $result = $conn->query($sql);
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            // Format date if needed
            if (isset($row['birthday'])) {
                $row['birthday'] = date('Y-m-d', strtotime($row['birthday']));
            }
            
            // Calculate age
            if (isset($row['birthday'])) {
                $birthDate = new DateTime($row['birthday']);
                $today = new DateTime('today');
                $age = $birthDate->diff($today)->y;
                $row['age'] = $age;
            }
            
            // Determine academic status based on finalstep status first, then grades
            if (isset($row['finalstep_status']) && !empty($row['finalstep_status'])) {
                $status = strtoupper($row['finalstep_status']);
                if (in_array($status, ['GRADUATE', 'GRADUATED'])) {
                    $row['academic_status'] = 'GRADUATED';
                } else if (in_array($status, ['DROP', 'DROPPED'])) {
                    $row['academic_status'] = 'DROPPED';
                } else if (in_array($status, ['TRANSFER', 'TRANSFERRED'])) {
                    $row['academic_status'] = 'TRANSFERRED';
                }
            }
            // Check grades if no finalstep status or if finalstep status is empty
            if ((!isset($row['finalstep_status']) || empty($row['finalstep_status'])) && isset($row['final_grade'])) {
                $row['academic_status'] = $row['final_grade'] >= 75 ? 'PASSED' : 'FAILED';
            }
            
            // Override tuition_fee_status display based on filter applied
            if ($tuitionFeeStatus === 'Fully Paid') {
                $row['tuition_fee_status'] = 'Fully Paid';
            } elseif ($tuitionFeeStatus === 'Partial') {
                $row['tuition_fee_status'] = 'Partial';
            }
            
            // Clean up the tuition fee status display for Partial remarks only
            if (isset($row['tuition_fee_status'])) {
                if (strpos($row['tuition_fee_status'], 'Partial') !== false && strpos($row['tuition_fee_status'], 'reference') !== false) {
                    $row['tuition_fee_status'] = 'Partial';
                }
            }
            
            $students[] = $row;
        }
    }
}

$response['students'] = $students;
$response['count'] = count($students);
$response['searched_fields'] = $searchedFields;

// Create PDF function with proper formatting
function createPDF($students, $reportTitle, $searchedFields) {
    require_once('fpdf/fpdf.php');
    
    class PDF extends FPDF {
        function Header() {
            $this->Image('school_logo.png', 10, 10, 30);
            $this->SetFont('Arial', 'B', 14);
            $this->Cell(30);
            $this->Cell(0, 10, 'NORTHILLS COLLEGE OF ASIA (NCA), INC.', 0, 1, 'C');
            $this->SetFont('Arial', '', 12);
            $this->Cell(30);
            $this->Cell(0, 10, 'Daet, Camarines Norte', 0, 1, 'C');
            $this->Ln(20);
        }
        
        function Footer() {
            $this->SetY(-15);
            $this->SetFont('Arial', 'I', 8);
            $this->Cell(0, 10, 'Admin          ' . date('F j, Y g:ia'), 0, 0, 'R');
        }
    }
    
    $pdf = new PDF();
    $pdf->AddPage();
    
    $pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 10, strtoupper($reportTitle), 0, 1, 'C');
    $pdf->Ln(10);
    
    $pdf->SetFont('Arial', 'B', 12);
    
    $columns = ['name'];
    
    foreach ($searchedFields as $field) {
        if ($field !== 'name') {
            if ($field === 'grade_level') {
                $columns[] = 'grade level';
            } else if ($field === 'strand_track' || $field === 'strand') {
                $columns[] = 'strand';
            } else if ($field === 'grades') {
                $columns[] = 'grades';
            } else if ($field === 'tuition_fee_status') {
                $columns[] = 'tuition fee status';
            } else {
                $columns[] = $field;
            }
        }
    }
    
    if (in_array('grades', $searchedFields) && count($columns) == 2 && $columns[1] == 'grades') {
        $pdf->Cell(100, 10, 'NAME', 1, 0, 'C');
        $pdf->Cell(90, 10, 'GRADES', 1, 1, 'C');
    } else {
        $columnCount = count($columns);
        $columnWidth = 190 / $columnCount;
        
        foreach ($columns as $column) {
            $pdf->Cell($columnWidth, 10, strtoupper($column), 1, 0, 'C');
        }
        $pdf->Ln();
    }
    
    $pdf->SetFont('Arial', '', 12);
    
    if (in_array('grades', $searchedFields) && count($columns) == 2 && $columns[1] == 'grades') {
        foreach ($students as $student) {
            $name = $student['last_name'] . ', ' . $student['first_name'] . 
                  ($student['middle_name'] ? ' ' . substr($student['middle_name'], 0, 1) . '.' : '');
            $pdf->Cell(100, 10, $name, 1, 0);
            $pdf->Cell(90, 10, number_format($student['final_grade'], 0), 1, 1, 'C');
        }
    } else {
        foreach ($students as $student) {
            foreach ($columns as $column) {
                $value = getStudentValue($student, $column);
                $pdf->Cell($columnWidth, 10, $value, 1, 0);
            }
            $pdf->Ln();
        }
    }
    
    $pdf->Output('D', $reportTitle . '.pdf');
    exit;
}

function createExcel($students, $reportTitle, $searchedFields) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $reportTitle . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    $columns = ['name'];
    
    foreach ($searchedFields as $field) {
        if ($field !== 'name') {
            if ($field === 'grade_level') {
                $columns[] = 'grade level';
            } else if ($field === 'strand_track' || $field === 'strand') {
                $columns[] = 'strand';
            } else if ($field === 'grades') {
                $columns[] = 'grades';
            } else if ($field === 'tuition_fee_status') {
                $columns[] = 'tuition fee status';
            } else {
                $columns[] = $field;
            }
        }
    }
    
    $headers = array_merge(['No.'], array_map('strtoupper', $columns));
    fputcsv($output, $headers);
    
    foreach ($students as $index => $student) {
        $row = [$index + 1];
        
        foreach ($columns as $column) {
            $row[] = getStudentValue($student, $column);
        }
        
        fputcsv($output, $row);
    }
    
    fclose($output);
    exit;
}

function getStudentValue($student, $column) {
    switch (strtolower($column)) {
        case 'name':
            return $student['last_name'] . ', ' . $student['first_name'] . 
                  ($student['middle_name'] ? ' ' . substr($student['middle_name'], 0, 1) . '.' : '');
        case 'email':
            return $student['email'] ?? '-';
        case 'gender':
            return $student['gender'] ?? '-';
        case 'birthday':
            return $student['birthday'] ?? '-';
        case 'religion':
            return $student['religion'] ?? '-';
        case 'province':
            return $student['province'] ?? '-';
        case 'municipality':
            return $student['municipality'] ?? '-';
        case 'barangay':
            return $student['barangay'] ?? '-';
        case 'strand':
            return $student['strand_track'] ?? '-';
        case 'grade level':
            return $student['grade_level'] ?? '-';
        case 'section':
            return $student['section'] ?? '-';
        case 'school year':
            return $student['school_year'] ?? '-';
        case 'age':
            return $student['age'] ?? '-';
        case 'grades':
            return isset($student['final_grade']) ? number_format($student['final_grade'], 0) : '-';
        case 'academic status':
            if (isset($student['finalstep_status'])) {
                $status = strtoupper($student['finalstep_status']);
                if (in_array($status, ['GRADUATE', 'GRADUATED'])) {
                    return 'GRADUATED';
                } else if (in_array($status, ['DROP', 'DROPPED'])) {
                    return 'DROPPED';
                } else if (in_array($status, ['TRANSFER', 'TRANSFERRED'])) {
                    return 'TRANSFERRED';
                }
            }
            if (isset($student['final_grade'])) {
                return $student['final_grade'] >= 75 ? 'PASSED' : 'FAILED';
            }
            return '-';
        case 'tuition fee status':
            return $student['tuition_fee_status'] ?? 'No Payment';
        case 'curriculum':
            return $student['curriculum'] ?? '-';
        default:
            return '-';
    }
}

$exportType = isset($_GET['export']) ? $_GET['export'] : null;
$reportTitle = isset($_GET['reportTitle']) ? $_GET['reportTitle'] : 'Student Report';

if ($exportType) {
    switch($exportType) {
        case 'pdf':
            createPDF($students, $reportTitle, $searchedFields);
            break;
        case 'excel':
        case 'csv':
            createExcel($students, $reportTitle, $searchedFields);
            break;
        default:
            $response['export'] = ["success" => false, "message" => "Invalid export type"];
    }
}

echo json_encode($response);
$conn->close();
?>