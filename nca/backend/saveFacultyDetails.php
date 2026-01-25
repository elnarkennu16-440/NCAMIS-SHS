<?php
error_reporting(E_ALL);

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$servername = "localhost";
$username = "u572625467_group_v";  // Your Hostinger database username
$password = "Northills_12345";   // Replace with your actual password
$dbname = "u572625467_northillscoa";  // Your Hostinger database name

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    echo json_encode(["success" => false, "message" => "Database connection failed: " . $conn->connect_error]);
    exit();
}

$data = json_decode(file_get_contents("php://input"), true);

if (!$data) {
    echo json_encode(["success" => false, "message" => "Invalid data format."]);
    exit();
}

try {
    $faculty_id = $data['faculty_id'];

    // Check if faculty_id exists in the facultyinfo table
    $stmt = $conn->prepare("SELECT * FROM facultyinfo WHERE faculty_id = ?");
    $stmt->bind_param("i", $faculty_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        // If faculty_id exists, proceed with updating the data
        echo json_encode(["success" => true, "message" => "Faculty already exists. Proceeding with updates."]);
    } else {
        // If faculty_id does not exist, insert new data
        echo json_encode(["success" => true, "message" => "Faculty not found. Adding new record."]);
    }

    // Begin transaction to ensure atomicity of all inserts/updates
    $conn->begin_transaction();

    // Convert the base64-encoded image to binary data for BLOB fields
    $image_data = isset($data['image_path']) ? base64_decode($data['image_path']) : null;

    // Insert or Update Faculty Information
    $stmt = $conn->prepare("
        INSERT INTO facultyinfo (faculty_id, first_name, last_name, middle_name, suffix, age, birthday, birthplace, civil_status, religion, citizenship, sex, contact_number, email, image_path)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        first_name = VALUES(first_name),
        last_name = VALUES(last_name),
        middle_name = VALUES(middle_name),
        suffix = VALUES(suffix),
        age = VALUES(age),
        birthday = VALUES(birthday),
        birthplace = VALUES(birthplace),
        civil_status = VALUES(civil_status),
        religion = VALUES(religion),
        citizenship = VALUES(citizenship),
        sex = VALUES(sex),
        contact_number = VALUES(contact_number),
        email = VALUES(email),
        image_path = VALUES(image_path)
    ");
    $stmt->bind_param(
        "issssssssssssss",
        $faculty_id,
        $data['first_name'],
        $data['last_name'],
        $data['middle_name'],
        $data['suffix'],
        $data['age'],
        $data['birthday'],
        $data['birthplace'],
        $data['civil_status'],
        $data['religion'],
        $data['citizenship'],
        $data['sex'],
        $data['contact_number'],
        $data['email'],
        $image_data
    );
    if (!$stmt->execute()) {
        throw new Exception("Error saving faculty info: " . $stmt->error);
    }
    $stmt->close();

    // Insert or Update Present Address
    $stmt = $conn->prepare("
        INSERT INTO facultypresent (faculty_id, house_street_purok, barangay, municipality, province, zip_code)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        house_street_purok = VALUES(house_street_purok),
        barangay = VALUES(barangay),
        municipality = VALUES(municipality),
        province = VALUES(province),
        zip_code = VALUES(zip_code)
    ");
    $stmt->bind_param(
        "isssss",
        $faculty_id,
        $data['present_address']['house_street_purok'],
        $data['present_address']['barangay'],
        $data['present_address']['municipality'],
        $data['present_address']['province'],
        $data['present_address']['zip_code']
    );
    if (!$stmt->execute()) {
        throw new Exception("Error saving present address: " . $stmt->error);
    }
    $stmt->close();

    // Insert or Update Permanent Address
    $stmt = $conn->prepare("
        INSERT INTO facultypermanent (faculty_id, house_street_purok, barangay, municipality, province, zip_code)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        house_street_purok = VALUES(house_street_purok),
        barangay = VALUES(barangay),
        municipality = VALUES(municipality),
        province = VALUES(province),
        zip_code = VALUES(zip_code)
    ");
    $stmt->bind_param(
        "isssss",
        $faculty_id,
        $data['permanent_address']['house_street_purok'],
        $data['permanent_address']['barangay'],
        $data['permanent_address']['municipality'],
        $data['permanent_address']['province'],
        $data['permanent_address']['zip_code']
    );
    if (!$stmt->execute()) {
        throw new Exception("Error saving permanent address: " . $stmt->error);
    }
    $stmt->close();

    // Insert or Update Elementary Education
    if (isset($data['elementary'])) {
        $stmt = $conn->prepare("
            INSERT INTO facultyelem (faculty_id, school_name, year_graduated)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE
            school_name = VALUES(school_name),
            year_graduated = VALUES(year_graduated)
        ");
        $stmt->bind_param(
            "iss",
            $faculty_id,
            $data['elementary']['school_name'],
            $data['elementary']['year_graduated']
        );
        if (!$stmt->execute()) {
            throw new Exception("Error saving elementary education: " . $stmt->error);
        }
        $stmt->close();
    }

    // Insert or Update Junior High Education
    if (isset($data['junior'])) {
        $stmt = $conn->prepare("
            INSERT INTO facultyjunior (faculty_id, school_name, year_graduated)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE
            school_name = VALUES(school_name),
            year_graduated = VALUES(year_graduated)
        ");
        $stmt->bind_param(
            "iss",
            $faculty_id,
            $data['junior']['school_name'],
            $data['junior']['year_graduated']
        );
        if (!$stmt->execute()) {
            throw new Exception("Error saving junior education: " . $stmt->error);
        }
        $stmt->close();
    }

    // Insert or Update College Education
    if (isset($data['college'])) {
        $stmt = $conn->prepare("
            INSERT INTO facultycollege (faculty_id, school_name, course, year_graduated)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
            school_name = VALUES(school_name),
            course = VALUES(course),
            year_graduated = VALUES(year_graduated)
        ");
        $stmt->bind_param(
            "isss",
            $faculty_id,
            $data['college']['school_name'],
            $data['college']['course'],
            $data['college']['year_graduated']
        );
        if (!$stmt->execute()) {
            throw new Exception("Error saving college education: " . $stmt->error);
        }
        $stmt->close();
    }

    // Insert or Update Father Information
    if (isset($data['father'])) {
        $stmt = $conn->prepare("
            INSERT INTO facultyfather (faculty_id, first_name, last_name, middle_name, age, occupation, phone_number, educational_attainment)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
            first_name = VALUES(first_name),
            last_name = VALUES(last_name),
            middle_name = VALUES(middle_name),
            age = VALUES(age),
            occupation = VALUES(occupation),
            phone_number = VALUES(phone_number),
            educational_attainment = VALUES(educational_attainment)
        ");
        $stmt->bind_param(
            "isssisss",
            $faculty_id,
            $data['father']['first_name'],
            $data['father']['last_name'],
            $data['father']['middle_name'],
            $data['father']['age'],
            $data['father']['occupation'],
            $data['father']['phone_number'],
            $data['father']['educational_attainment']
        );
        if (!$stmt->execute()) {
            throw new Exception("Error saving father's data: " . $stmt->error);
        }
        $stmt->close();
    }

    // Insert or Update Mother Information
    if (isset($data['mother'])) {
        $stmt = $conn->prepare("
            INSERT INTO facultymother (faculty_id, first_name, last_name, middle_name, age, occupation, phone_number, educational_attainment)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
            first_name = VALUES(first_name),
            last_name = VALUES(last_name),
            middle_name = VALUES(middle_name),
            age = VALUES(age),
            occupation = VALUES(occupation),
            phone_number = VALUES(phone_number),
            educational_attainment = VALUES(educational_attainment)
        ");
        $stmt->bind_param(
            "isssisss",
            $faculty_id,
            $data['mother']['first_name'],
            $data['mother']['last_name'],
            $data['mother']['middle_name'],
            $data['mother']['age'],
            $data['mother']['occupation'],
            $data['mother']['phone_number'],
            $data['mother']['educational_attainment']
        );
        if (!$stmt->execute()) {
            throw new Exception("Error saving mother's data: " . $stmt->error);
        }
        $stmt->close();
    }

    // Insert or Update Siblings
    if (isset($data['siblings']) && is_array($data['siblings'])) {
        // First delete existing siblings
        $deleteStmt = $conn->prepare("DELETE FROM facultysibling WHERE faculty_id = ?");
        $deleteStmt->bind_param("i", $faculty_id);
        $deleteStmt->execute();
        $deleteStmt->close();
        
        // Then insert new siblings
        foreach ($data['siblings'] as $sibling) {
            if (!empty($sibling['first_name']) || !empty($sibling['last_name'])) {
                $stmt = $conn->prepare("
                    INSERT INTO facultysibling (faculty_id, first_name, last_name, middle_name, age, occupation, phone_number, educational_attainment)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param(
                    "isssisss",
                    $faculty_id,
                    $sibling['first_name'],
                    $sibling['last_name'],
                    $sibling['middle_name'],
                    $sibling['age'],
                    $sibling['occupation'],
                    $sibling['phone_number'],
                    $sibling['educational_attainment']
                );
                if (!$stmt->execute()) {
                    throw new Exception("Error saving sibling data: " . $stmt->error);
                }
                $stmt->close();
            }
        }
    }

    // Commit transaction to save all changes
    $conn->commit();
    echo json_encode(["success" => true, "message" => "Faculty record saved successfully."]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(["success" => false, "message" => "Error: " . $e->getMessage()]);
}

$conn->close();
?>