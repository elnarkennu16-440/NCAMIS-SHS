<?php
// Start output buffering to catch any unexpected output
ob_start();

// Turn off error display - CRITICAL FIX for JSON output
error_reporting(0);
ini_set('display_errors', 0);

// CORS headers - ensure these are sent before ANY output
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    ob_end_clean(); // Clear any output
    http_response_code(200);
    exit();
}

// Log file setup
$log_file = "payment_log.txt";

// Log function
function log_message($message) {
    global $log_file;
    $timestamp = date("Y-m-d H:i:s");
    file_put_contents($log_file, "$timestamp: $message\n", FILE_APPEND);
}

// Helper function to output error responses
function output_error($message) {
    // Clear any output that might have been sent
    while (ob_get_level()) ob_end_clean();
    
    // Send clean JSON
    echo json_encode(["success" => false, "message" => $message]);
    exit; // Important to exit immediately
}

// Helper function to output success responses
function output_success($data = []) {
    // Clear any output that might have been sent
    while (ob_get_level()) ob_end_clean();
    
    // Send clean JSON
    echo json_encode(array_merge(["success" => true], $data));
    exit; // Important to exit immediately
}

// Simple redirect function without intermediate page
function redirect_with_html($url) {
    // Log the redirect for tracking purposes
    log_message("Redirecting to: $url");
    
    // Clear any previous output
    while (ob_get_level()) ob_end_clean();
    
    // Set redirect header
    header("Location: $url");
    exit;
}

try {
    // Database connection setup - wrap in try/catch to handle errors cleanly
    $servername = "localhost";
    $username = "u572625467_group_v";
    $password = "Northills_12345";
    $dbname = "u572625467_northillscoa";

    $conn = new mysqli($servername, $username, $password, $dbname);

    // Check the database connection
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }

    // Paymongo API credentials
    $paymongo_public_key = getenv('PAYMONGO_PUBLIC_KEY') ?: "YOUR_PAYMONGO_PUBLIC_KEY_HERE";
    $paymongo_secret_key = getenv('PAYMONGO_SECRET_KEY') ?: "YOUR_PAYMONGO_SECRET_KEY_HERE";

    // Get the action from the request
    $action = $_GET['action'] ?? '';

    // Process different actions based on request
    switch ($action) {
        case 'fetch_records':
            fetch_payment_records($conn);
            break;
        case 'create_payment':
            create_payment_record($conn, $paymongo_secret_key);
            break;
        case 'payment_callback':
            process_payment_callback($conn, $paymongo_secret_key);
            break;
        case 'verify_payment':
            verify_payment($conn, $paymongo_secret_key);
            break;
        case 'webhook':
            handle_webhook($conn, $paymongo_secret_key);
            break;
        default:
            output_error("Invalid action specified");
            break;
    }

    // Close connection if we reach this point (should not normally happen due to exit in output functions)
    $conn->close();

} catch (Exception $e) {
    // Log the exception for server-side debugging
    log_message("Exception: " . $e->getMessage());
    
    // Return a clean error response
    output_error($e->getMessage());
}

// Function to fetch payment records
function fetch_payment_records($conn) {
    try {
        // Check if student_id is provided
        if (!isset($_GET['student_id']) || empty($_GET['student_id'])) {
            output_error("Student ID is required");
        }
        
        $studentId = $_GET['student_id'];
        
        // Fetch payment records for the student
        $query = "SELECT * FROM payments WHERE student_id = ? ORDER BY receipt_number DESC";
        $stmt = $conn->prepare($query);
        
        if (!$stmt) {
            throw new Exception("Failed to prepare query: " . $conn->error);
        }
        
        $stmt->bind_param("i", $studentId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $payment_records = [];
        while ($row = $result->fetch_assoc()) {
            $payment_records[] = $row;
        }
        
        $stmt->close();
        
        // Return the payment records
        output_success(["payment_records" => $payment_records]);
    } catch (Exception $e) {
        output_error($e->getMessage());
    }
}

// Function to create a payment record and paymongo link
function create_payment_record($conn, $paymongo_secret_key) {
    try {
        // Get JSON data from request
        $request_body = file_get_contents("php://input");
        if (empty($request_body)) {
            throw new Exception("Empty request body");
        }
        
        $data = json_decode($request_body, true);
        
        if (!$data || json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Invalid JSON data: " . json_last_error_msg());
        }
        
        // Extract data from request
        if (!isset($data['student_id']) || !isset($data['amount'])) {
            throw new Exception("Missing required fields: student_id and amount are required");
        }
        
        $studentId = $data['student_id'];
        $amount = $data['amount']; // Amount in centavos
        $name = $data['name'] ?? '';
        $strand = $data['strand'] ?? '';
        $gradeLevel = $data['grade_level'] ?? '';
        $section = $data['section'] ?? '';
        
        // If name is not provided, try to get it from database
        if (empty($name) || empty($strand) || empty($gradeLevel) || empty($section)) {
            try {
                // Get student details from personalinfo and enrollmentdata tables
                $studentQuery = "SELECT CONCAT(p.first_name, ' ', p.last_name) as name, 
                                        e.strand_track as strand, 
                                        e.grade_level, 
                                        e.section 
                                 FROM personalinfo p
                                 JOIN enrollmentdata e ON p.student_id = e.student_id
                                 WHERE p.student_id = ?";
                $studentStmt = $conn->prepare($studentQuery);
                $studentStmt->bind_param("i", $studentId);
                $studentStmt->execute();
                $studentResult = $studentStmt->get_result();
                
                if ($studentData = $studentResult->fetch_assoc()) {
                    $name = $name ?: $studentData['name'];
                    $strand = $strand ?: $studentData['strand'];
                    $gradeLevel = $gradeLevel ?: $studentData['grade_level'];
                    $section = $section ?: $studentData['section'];
                }
                
                $studentStmt->close();
            } catch (Exception $e) {
                // Just log the error but continue - we can use default values
                log_message("Error fetching student data: " . $e->getMessage());
            }
        }
        
        // Convert amount from centavos to pesos for comparison
        $amountInPesos = $amount / 100;
        
        // Get current balance from latest payment record
        $balanceQuery = "SELECT balance, total_fee FROM payments 
                        WHERE student_id = ? 
                        ORDER BY receipt_number DESC LIMIT 1";
                        
        $balanceStmt = $conn->prepare($balanceQuery);
        $balanceStmt->bind_param("i", $studentId);
        $balanceStmt->execute();
        $balanceResult = $balanceStmt->get_result();
        
        if ($balanceResult->num_rows > 0) {
            // STUDENT HAS PREVIOUS PAYMENTS - Use the existing balance
            $balanceRow = $balanceResult->fetch_assoc();
            $currentBalance = $balanceRow['balance'];
            $totalFee = $balanceRow['total_fee'];
            
            // Calculate new balance by subtracting from the EXISTING balance
            $newBalance = $currentBalance - $amountInPesos;
            // Ensure balance is never negative
            if ($newBalance < 0) {
                $newBalance = 0;
            }
            log_message("Existing record found. Current balance: $currentBalance, New balance after payment: $newBalance");
        } else {
            // FIRST PAYMENT - Calculate from total fee
            $totalFee = 5000; // Default total fee
            $currentBalance = $totalFee;
            
            // For first payment, calculate from total fee
            $newBalance = $totalFee - $amountInPesos;
            // Ensure balance is never negative
            if ($newBalance < 0) {
                $newBalance = 0;
            }
            log_message("First payment for student. Total fee: $totalFee, Balance after payment: $newBalance");
        }
        
        $balanceStmt->close();
        
        // Ensure amount doesn't exceed current balance
        if ($amountInPesos > $currentBalance) {
            throw new Exception("Payment amount exceeds current balance");
        }
        
        // Ensure amount doesn't exceed current balance
        if ($amountInPesos > $currentBalance) {
            throw new Exception("Payment amount exceeds current balance");
        }
        
        // Ensure balance is never negative
        if ($newBalance < 0) {
            $newBalance = 0;
        }
        $remarks = $newBalance <= 0 ? "FULLY PAID" : "PARTIAL";
        
        log_message("Payment amount: $amountInPesos, Current balance: $currentBalance, New balance: $newBalance");
        
        // Generate a reference number for this payment
        $receiptQuery = "SELECT MAX(CAST(receipt_number AS UNSIGNED)) AS last_receipt FROM payments";
        $receiptResult = $conn->query($receiptQuery);
        $receiptRow = $receiptResult->fetch_assoc();
        $lastReceipt = $receiptRow['last_receipt'];
        
        if ($lastReceipt) {
            $receiptNumber = str_pad((int)$lastReceipt + 1, 5, "0", STR_PAD_LEFT);
        } else {
            $receiptNumber = "00001";
        }
        
        // Set up the return URL (using Angular router format)
        $callback_base = "https://ncamisshs.com";
        $redirect_url = "{$callback_base}/#/student-payment-records?student_id={$studentId}";
        
        // Create a payment link using Paymongo API
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://api.paymongo.com/v1/links");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, $paymongo_secret_key . ":");
        curl_setopt($ch, CURLOPT_POST, true);
        
        // Construction-related descriptions for Paymongo
        $materialTypes = ["Cement", "Steel Bars", "Lumber", "Paint", "Tiles", "Plumbing Supplies", "Electrical Supplies"];
        $randomMaterial = $materialTypes[array_rand($materialTypes)];
        
        $description = "Construction Materials - $randomMaterial";
        $paymongoRemarks = "Order #$receiptNumber - $randomMaterial";
        
        // *** IMPORTANT *** Include rich metadata for the webhook
        $metadata = [
            "student_id" => $studentId,
            "receipt_number" => $receiptNumber,
            "system" => "NCA Payment System",
            "redirect_url" => $redirect_url,
            "name" => $name,
            "strand" => $strand,
            "grade_level" => $gradeLevel,
            "section" => $section,
            "amount_in_pesos" => $amountInPesos,
            "total_fee" => $totalFee,
            "new_balance" => $newBalance,
            "remarks" => $remarks
        ];
        
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
            "data" => [
                "attributes" => [
                    "amount" => $amount,
                    "description" => $description,
                    "remarks" => $paymongoRemarks,
                    "currency" => "PHP",
                    "success_url" => $redirect_url . "&status=success&reference={checkout.reference_number}",
                    "failure_url" => $redirect_url . "&status=failed&reference={checkout.reference_number}",
                    "cancel_url" => $redirect_url . "&status=cancelled&retry=true&reference={checkout.reference_number}",
                    "metadata" => $metadata
                ]
            ]
        ]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Type: application/json"
        ]);
        
        $response = curl_exec($ch);
        
        if (curl_errno($ch)) {
            throw new Exception("API Error: " . curl_error($ch));
        }
        
        curl_close($ch);
        
        $responseData = json_decode($response, true);
        
        if (isset($responseData['data']['attributes']['checkout_url'])) {
            // Get the Paymongo-generated reference number from the response
            $reference = $responseData['data']['attributes']['reference_number'] ?? 'Unknown';
            
            // Create the temporary table if it doesn't exist
            create_temp_payment_table($conn);
            
            // Store the payment reference in our database for later webhook processing
            try {
                $storeQuery = "INSERT INTO payment_references (reference_number, student_id, amount, receipt_number) VALUES (?, ?, ?, ?)";
                $storeStmt = $conn->prepare($storeQuery);
                $storeStmt->bind_param("sisd", $reference, $studentId, $amountInPesos, $receiptNumber);
                $storeStmt->execute();
                $storeStmt->close();
                
                log_message("Stored payment reference in database: $reference for student ID: $studentId");
            } catch (Exception $e) {
                // Just log the error but continue - this is not critical
                log_message("Failed to store payment reference: " . $e->getMessage());
            }
            
            // Log the payment request for reference with more details
            log_message("Payment link created with Paymongo reference: " . json_encode([
                'student_id' => $studentId,
                'amount' => $amountInPesos,
                'paymongo_reference' => $reference,
                'receipt' => $receiptNumber,
                'payment_mode' => 'Online - Paymongo',
                'payment_status' => 'Processing'
            ]));
            
            // Redirect to Paymongo checkout URL but also include a frontend redirect URL
            $checkout_url = $responseData['data']['attributes']['checkout_url'];
            // Ensure proper redirect URL to payment records page with Angular hash format
            $ui_redirect_url = $redirect_url;
            
            output_success([
                "checkout_url" => $checkout_url,
                "reference" => $reference,
                "redirect_url" => $ui_redirect_url
            ]);
        } else {
            throw new Exception("Failed to create payment link: " . json_encode($responseData));
        }
    } catch (Exception $e) {
        output_error($e->getMessage());
    }
}

// Function to process payment callbacks for direct redirects from Paymongo
function process_payment_callback($conn, $paymongo_secret_key) {
    try {
        // Log the callback data for debugging
        log_message("Payment callback received: " . json_encode($_GET));
        
        // Get parameters from URL
        $status = $_GET['status'] ?? '';
        $reference = $_GET['reference'] ?? '';
        $studentId = $_GET['student_id'] ?? '';
        
        if (empty($studentId) || empty($reference)) {
            throw new Exception("Missing required parameters");
        }
        
        // Angular redirect URL base
        $redirect_url = "https://ncamisshs.com/#/student-payment-records?student_id=$studentId";
        
        // We'll just redirect to the app with the status and reference
        // The frontend will use verify_payment to check the actual status
        if ($status === 'success') {
            redirect_with_html("$redirect_url&status=success&reference=$reference");
        } else if ($status === 'failed') {
            redirect_with_html("$redirect_url&status=failed&reference=$reference");
        } else if ($status === 'cancelled') {
            redirect_with_html("$redirect_url&status=cancelled&reference=$reference&retry=true");
        } else {
            redirect_with_html("$redirect_url&status=unknown&reference=$reference");
        }
    } catch (Exception $e) {
        log_message("Payment callback error: " . $e->getMessage());
        $redirect_url = "https://ncamisshs.com/#/student-payment-records?student_id=" . ($studentId ?? '') . "&status=error&message=" . urlencode($e->getMessage());
        redirect_with_html($redirect_url);
    }
}

// Function to verify payment status manually
function verify_payment($conn, $paymongo_secret_key) {
    try {
        // Get JSON data from request
        $request_body = file_get_contents("php://input");
        if (empty($request_body)) {
            throw new Exception("Empty request body");
        }
        
        $data = json_decode($request_body, true);
        
        if (!$data || json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Invalid JSON data: " . json_last_error_msg());
        }
        
        // Extract data from request
        if (!isset($data['student_id']) || !isset($data['reference'])) {
            throw new Exception("Missing required fields: student_id and reference are required");
        }
        
        $studentId = $data['student_id'];
        $reference = $data['reference'];
        
        log_message("Payment verification requested for reference: $reference, student ID: $studentId");
        
        // Set transaction isolation level BEFORE beginning transaction
        $conn->query("SET TRANSACTION ISOLATION LEVEL SERIALIZABLE");
        
        // Start transaction with SERIALIZABLE isolation to prevent duplicate processing
        $conn->begin_transaction();
        
        try {
            // CRITICAL: Check payment_references FIRST and LOCK the row immediately
            // This is the PRIMARY duplicate prevention mechanism
            $refCheckQuery = "SELECT processed FROM payment_references WHERE reference_number = ? FOR UPDATE";
            $refCheckStmt = $conn->prepare($refCheckQuery);
            
            $referenceAlreadyProcessed = false;
            
            if ($refCheckStmt) {
                $refCheckStmt->bind_param("s", $reference);
                $refCheckStmt->execute();
                $refCheckResult = $refCheckStmt->get_result();
                
                if ($refCheckResult->num_rows > 0) {
                    $refRow = $refCheckResult->fetch_assoc();
                    if ($refRow['processed'] == 1) {
                        $refCheckStmt->close();
                        $conn->rollback();
                        log_message("Payment reference already processed in payment_references table: $reference");
                        output_success([
                            "status" => "already_processed",
                            "message" => "Payment is already recorded in your account."
                        ]);
                        return;
                    }
                    // Row exists but not processed yet - we'll mark it as processed later
                    $referenceAlreadyProcessed = false;
                } else {
                    // Reference doesn't exist - try to INSERT it with processed=0 to CLAIM it
                    // This prevents other concurrent requests from processing the same reference
                    try {
                        $insertRefQuery = "INSERT INTO payment_references (reference_number, student_id, amount, receipt_number, processed) VALUES (?, ?, ?, ?, ?)";
                        $insertRefStmt = $conn->prepare($insertRefQuery);
                        if ($insertRefStmt) {
                            $tempReceipt = "00000";
                            $tempAmount = 0.00;
                            $tempProcessed = 0;
                            $insertRefStmt->bind_param("sidsi", $reference, $studentId, $tempAmount, $tempReceipt, $tempProcessed);
                            $insertRefStmt->execute();
                            $insertRefStmt->close();
                            log_message("Claimed payment reference in payment_references: $reference");
                        }
                    } catch (Exception $e) {
                        // If insert fails due to duplicate key, another request already claimed it
                        if (strpos($e->getMessage(), 'Duplicate') !== false || strpos($e->getMessage(), '1062') !== false) {
                            $refCheckStmt->close();
                            $conn->rollback();
                            log_message("Reference already claimed by another request: $reference");
                            output_success([
                                "status" => "already_processed",
                                "message" => "Payment is already being processed."
                            ]);
                            return;
                        }
                        // Table might not exist - log and continue
                        log_message("Could not claim reference in payment_references: " . $e->getMessage());
                    }
                }
                $refCheckStmt->close();
            }
            
            // SECOND CHECK: Check in payments table for EXACT reference match (more reliable than LIKE)
            // Use multiple patterns to catch the reference in the payment field
            $checkQuery1 = "SELECT payment_id FROM payments WHERE student_id = ? AND (payment LIKE ? OR payment LIKE ? OR payment LIKE ?) FOR UPDATE";
            $checkStmt1 = $conn->prepare($checkQuery1);
            $paymentRef1 = "%$reference%";
            $paymentRef2 = "%Ref: $reference%";
            $paymentRef3 = "%$reference)%";
            $checkStmt1->bind_param("isss", $studentId, $paymentRef1, $paymentRef2, $paymentRef3);
            $checkStmt1->execute();
            $checkResult1 = $checkStmt1->get_result();
            
            if ($checkResult1->num_rows > 0) {
                $checkStmt1->close();
                $conn->rollback();
                log_message("Payment already processed in payments table for reference: $reference");
                output_success([
                    "status" => "already_processed",
                    "message" => "Payment is already recorded in your account."
                ]);
                return;
            }
            
            $checkStmt1->close();
            
            // CRITICAL: Mark reference as processed IMMEDIATELY to prevent other concurrent requests
            // This must happen BEFORE calling Paymongo API to lock the reference
            if (!$referenceAlreadyProcessed) {
                try {
                    $markProcessedQuery = "UPDATE payment_references SET processed = 1 WHERE reference_number = ? AND processed = 0";
                    $markStmt = $conn->prepare($markProcessedQuery);
                    if ($markStmt) {
                        $markStmt->bind_param("s", $reference);
                        $markStmt->execute();
                        $affectedRows = $markStmt->affected_rows;
                        $markStmt->close();
                        
                        if ($affectedRows == 0) {
                            // Another request already marked it as processed
                            $conn->rollback();
                            log_message("Reference already processed by another request (race condition prevented): $reference");
                            output_success([
                                "status" => "already_processed",
                                "message" => "Payment is already being processed."
                            ]);
                            return;
                        }
                        log_message("Marked payment_references as processed (lock acquired): $reference");
                    }
                } catch (Exception $e) {
                    log_message("Could not mark reference as processed: " . $e->getMessage());
                    // Continue anyway - we'll still check after Paymongo verification
                }
            }
            
            // Verify payment status with Paymongo API
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, "https://api.paymongo.com/v1/links?reference_number=" . urlencode($reference));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERPWD, $paymongo_secret_key . ":");
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Accept: application/json"
            ]);
            
            $response = curl_exec($ch);
            log_message("Paymongo verification response: " . $response);
            
            if (curl_errno($ch)) {
                $conn->rollback();
                throw new Exception("Failed to verify payment with Paymongo: " . curl_error($ch));
            }
            
            curl_close($ch);
            
            $responseData = json_decode($response, true);
            
            // Check if we got a valid response
            if (!isset($responseData['data']) || empty($responseData['data'])) {
                $conn->rollback();
                throw new Exception("Payment reference not found in Paymongo");
            }
            
            if (!isset($responseData['data'][0]['attributes']['status'])) {
                $conn->rollback();
                throw new Exception("Invalid response from Paymongo API");
            }
            
            // Check if payment is actually paid
            $paymentStatus = $responseData['data'][0]['attributes']['status'];
            log_message("Payment status from Paymongo: $paymentStatus for reference: $reference");
            
            if ($paymentStatus !== 'paid') {
                $conn->rollback();
                output_success([
                    "status" => "not_paid",
                    "message" => "Payment is not confirmed as paid by Paymongo. Current status: " . $paymentStatus
                ]);
                return;
            }
            
            // Extract the amount paid from Paymongo response
            $paidAmount = $responseData['data'][0]['attributes']['amount'] / 100; // Convert from centavos to pesos
            
            log_message("Payment verified as PAID. Amount: $paidAmount, Student ID: $studentId, Reference: $reference");
            
            // Generate receipt number
            $receiptQuery = "SELECT MAX(CAST(receipt_number AS UNSIGNED)) AS last_receipt FROM payments";
            $receiptResult = $conn->query($receiptQuery);
            $receiptRow = $receiptResult->fetch_assoc();
            $lastReceipt = $receiptRow['last_receipt'];
            
            if ($lastReceipt) {
                $receiptNumber = str_pad((int)$lastReceipt + 1, 5, "0", STR_PAD_LEFT);
            } else {
                $receiptNumber = "00001";
            }
            
            // Get student details from personalinfo and enrollmentdata tables
            $studentName = "Student #$studentId";
            $studentStrand = "";
            $studentGrade = "";
            $studentSection = "";
            
            try {
                $studentQuery = "SELECT CONCAT(p.first_name, ' ', p.last_name) as name, 
                                       e.strand_track as strand, 
                                       e.grade_level, 
                                       e.section 
                                FROM personalinfo p
                                JOIN enrollmentdata e ON p.student_id = e.student_id
                                WHERE p.student_id = ?";
                $studentStmt = $conn->prepare($studentQuery);
                $studentStmt->bind_param("i", $studentId);
                $studentStmt->execute();
                $studentResult = $studentStmt->get_result();
                
                if ($studentData = $studentResult->fetch_assoc()) {
                    $studentName = $studentData['name'];
                    $studentStrand = $studentData['strand'];
                    $studentGrade = $studentData['grade_level'];
                    $studentSection = $studentData['section'];
                }
                
                $studentStmt->close();
            } catch (Exception $e) {
                log_message("Error getting student details: " . $e->getMessage());
                // Continue with default values if there's an error
            }
            
            // Get current balance from latest payment record
            $balanceQuery = "SELECT balance, total_fee, receipt_number FROM payments 
                            WHERE student_id = ? 
                            ORDER BY receipt_number DESC LIMIT 1";
                            
            $balanceStmt = $conn->prepare($balanceQuery);
            $balanceStmt->bind_param("i", $studentId);
            $balanceStmt->execute();
            $balanceResult = $balanceStmt->get_result();
            
            if ($balanceResult->num_rows > 0) {
                // STUDENT HAS PREVIOUS PAYMENTS - Use the existing balance
                $balanceRow = $balanceResult->fetch_assoc();
                $currentBalance = (float)$balanceRow['balance'];
                $totalFee = (float)$balanceRow['total_fee'];
                
                log_message("DEBUG - Latest payment record: Receipt #" . $balanceRow['receipt_number'] . ", Balance: $currentBalance, Total Fee: $totalFee");
                log_message("DEBUG - Payment amount to deduct: $paidAmount");
                
                // Calculate new balance by subtracting from the EXISTING balance
                $newBalance = $currentBalance - $paidAmount;
                // Ensure balance is never negative
                if ($newBalance < 0) {
                    $newBalance = 0;
                }
                log_message("DEBUG - Calculated new balance: $newBalance (Current: $currentBalance - Paid: $paidAmount)");
            } else {
                // FIRST PAYMENT - Calculate from total fee
                $totalFee = 5000; // Default total fee
                $currentBalance = $totalFee;
                
                log_message("DEBUG - First payment. Total fee: $totalFee, Payment amount: $paidAmount");
                
                // For first payment, calculate from total fee
                $newBalance = $totalFee - $paidAmount;
                // Ensure balance is never negative
                if ($newBalance < 0) {
                    $newBalance = 0;
                }
                log_message("DEBUG - Calculated new balance: $newBalance (Total: $totalFee - Paid: $paidAmount)");
            }
            
            $balanceStmt->close();
            
            // Set remarks based on balance
            $remarks = $newBalance <= 0 ? "FULLY PAID" : "PARTIAL";
            if ($reference) {
                $remarks .= " (Ref: $reference)";
            }
        
            // Set payment details
            $mode = "Online - Paymongo";
            $status = "PAYEE";
            $paymentType = "Tuition Fee (Verified, Ref: $reference)";
            
            // FINAL CHECK: Double-check that payment_references is still marked as processed
            // This is a safety check in case the earlier mark failed
            try {
                $finalCheckQuery = "SELECT processed FROM payment_references WHERE reference_number = ? FOR UPDATE";
                $finalCheckStmt = $conn->prepare($finalCheckQuery);
                if ($finalCheckStmt) {
                    $finalCheckStmt->bind_param("s", $reference);
                    $finalCheckStmt->execute();
                    $finalCheckResult = $finalCheckStmt->get_result();
                    
                    if ($finalCheckResult->num_rows > 0) {
                        $finalCheckRow = $finalCheckResult->fetch_assoc();
                        if ($finalCheckRow['processed'] == 0) {
                            // Not marked yet - mark it now (shouldn't happen but safety check)
                            $updateQuery = "UPDATE payment_references SET processed = 1 WHERE reference_number = ? AND processed = 0";
                            $updateStmt = $conn->prepare($updateQuery);
                            if ($updateStmt) {
                                $updateStmt->bind_param("s", $reference);
                                $updateStmt->execute();
                                $affectedRows = $updateStmt->affected_rows;
                                $updateStmt->close();
                                
                                if ($affectedRows == 0) {
                                    // Another request already processed it
                                    $finalCheckStmt->close();
                                    $conn->rollback();
                                    log_message("Reference processed by another request during final check: $reference");
                                    output_success([
                                        "status" => "already_processed",
                                        "message" => "Payment is already being processed."
                                    ]);
                                    return;
                                }
                                log_message("Marked payment_references as processed in final check: $reference");
                            }
                        }
                    }
                    $finalCheckStmt->close();
                }
            } catch (Exception $e) {
                // Table might not exist - log but continue
                log_message("Note: Could not verify payment_references in final check: " . $e->getMessage());
            }
            
            // ULTIMATE SAFETY CHECK: One more check right before insert to catch any race condition
            $ultraSafeCheck = "SELECT payment_id FROM payments WHERE student_id = ? AND payment LIKE ? FOR UPDATE";
            $ultraSafeStmt = $conn->prepare($ultraSafeCheck);
            $ultraSafeRef = "%$reference%";
            $ultraSafeStmt->bind_param("is", $studentId, $ultraSafeRef);
            $ultraSafeStmt->execute();
            $ultraSafeResult = $ultraSafeStmt->get_result();
            
            if ($ultraSafeResult->num_rows > 0) {
                $ultraSafeStmt->close();
                $conn->rollback();
                log_message("CRITICAL: Payment already exists in payments table (race condition caught): $reference");
                output_success([
                    "status" => "already_processed",
                    "message" => "Payment is already recorded in your account."
                ]);
                return;
            }
            $ultraSafeStmt->close();
            
            // Save the payment record to database
            // Get current date in YYYY-MM-DD format
            $date = date('Y-m-d', time()); // Explicitly use current timestamp
            log_message("Setting payment date: $date");
            
            // Format receipt number to ensure it has leading zeros (5 digits)
            $receiptNumber = str_pad((int)$receiptNumber, 5, "0", STR_PAD_LEFT);
            log_message("Formatted receipt number: $receiptNumber");
            
            $insertQuery = "INSERT INTO payments 
                (student_id, name, strand, grade_level, section, 
                 mode_of_payment, status, payment, date, 
                 total_fee, amount_paid, balance, remarks, receipt_number)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $conn->prepare($insertQuery);
            
            if (!$stmt) {
                throw new Exception("Failed to prepare query: " . $conn->error);
            }
            
            // Bind parameters and execute
            $stmt->bind_param(
                "issssssssdddss",  // i=student_id, 8s=(name,strand,grade,section,mode,status,payment,date), 3d=(total,amount,balance), 2s=(remarks,receipt)
                $studentId,
                $studentName,
                $studentStrand,
                $studentGrade,
                $studentSection,
                $mode,
                $status,
                $paymentType,
                $date,           // Date parameter (9th position)
                $totalFee,
                $paidAmount,
                $newBalance,
                $remarks,
                $receiptNumber
            );
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to save payment record: " . $stmt->error);
            }
            
            $stmt->close();
            
            // Commit the transaction - all checks passed and payment is saved
            $conn->commit();
            
            log_message("Payment record saved successfully. Receipt #: $receiptNumber, Student ID: $studentId, Amount: $paidAmount, Reference: $reference");
            
            // Return success response
            output_success([
                "status" => "payment_processed",
                "receipt_number" => $receiptNumber,
                "message" => "Payment verified and recorded successfully",
                "amount" => $paidAmount
            ]);
            
        } catch (Exception $innerException) {
            // Rollback transaction on any error
            $conn->rollback();
            log_message("Transaction rolled back due to error: " . $innerException->getMessage());
            throw $innerException; // Re-throw to be caught by outer catch
        }
        
    } catch (Exception $e) {
        log_message("Payment verification error: " . $e->getMessage());
        output_error($e->getMessage());
    }
}

// Function to handle Paymongo webhooks
function handle_webhook($conn, $paymongo_secret_key) {
    try {
        // Get the webhook payload
        $payload = file_get_contents('php://input');
        $signature = $_SERVER['HTTP_PAYMONGO_SIGNATURE'] ?? '';
        
        // Log the webhook data with clear markers for monitoring
        log_message("===== WEBHOOK RECEIVED =====");
        log_message("Webhook payload: " . $payload);
        log_message("Webhook signature: " . $signature);
        
        // Parse the webhook data
        $data = json_decode($payload, true);
        
        if (!$data || json_last_error() !== JSON_ERROR_NONE) {
            log_message("ERROR: Invalid webhook payload - JSON parse failed");
            throw new Exception("Invalid webhook payload: " . json_last_error_msg());
        }
        
        // Extract payment data
        $type = $data['data']['attributes']['type'] ?? '';
        log_message("Webhook type: " . $type);
        
        // Handle different webhook types
        if ($type === 'payment.paid') {
            // This is a successful payment notification
            $paymentData = $data['data']['attributes']['data'];
            
            // Extract reference number from multiple possible locations in the payload
            $reference = '';
            
            // Try 1: Check payment attributes for external_reference_number (most common)
            if (isset($paymentData['attributes']['external_reference_number'])) {
                $reference = $paymentData['attributes']['external_reference_number'];
                log_message("Found reference in external_reference_number: " . $reference);
            }
            
            // Try 2: Check payment metadata
            if (empty($reference) && isset($paymentData['attributes']['metadata']['pm_reference_number'])) {
                $reference = $paymentData['attributes']['metadata']['pm_reference_number'];
                log_message("Found reference in metadata.pm_reference_number: " . $reference);
            }
            
            // Try 3: Check for reference_number in payment attributes
            if (empty($reference) && isset($paymentData['attributes']['reference_number'])) {
                $reference = $paymentData['attributes']['reference_number'];
                log_message("Found reference in reference_number: " . $reference);
            }
            
            // Try 4: Check if there's a link reference (older webhook format)
            if (empty($reference) && isset($data['data']['attributes']['data']['attributes']['links']['data'][0]['attributes']['reference_number'])) {
                $reference = $data['data']['attributes']['data']['attributes']['links']['data'][0]['attributes']['reference_number'];
                log_message("Found reference in link attributes: " . $reference);
            }
            
            if (empty($reference)) {
                log_message("ERROR: Could not extract reference number from webhook payload");
                http_response_code(200); // Still acknowledge to prevent retries
                echo json_encode(["success" => false, "message" => "Reference number not found in webhook payload"]);
                return;
            }
            
            $amount = $paymentData['attributes']['amount'] ?? 0;
            $amountInPesos = $amount / 100; // Convert from centavos to pesos
            
            log_message("===== PAYMENT WEBHOOK PROCESSING =====");
            log_message("Payment reference: " . $reference);
            log_message("Amount: " . $amountInPesos . " pesos");
            log_message("Status: PAID (from Paymongo webhook)");
            
            // Extract metadata if available to get the student_id
            $metadata = $paymentData['attributes']['metadata'] ?? [];
            $studentIdFromMetadata = $metadata['student_id'] ?? null;
            $receiptNumberFromMetadata = $metadata['receipt_number'] ?? null;
            
            log_message("Student ID from metadata: " . ($studentIdFromMetadata ?? 'Not found'));
            log_message("Receipt number from metadata: " . ($receiptNumberFromMetadata ?? 'Not found'));
            
            // Start transaction for webhook processing to prevent duplicates
            $conn->query("SET TRANSACTION ISOLATION LEVEL SERIALIZABLE");
            $conn->begin_transaction();
            
            try {
                // First check: Check payment_references table with lock
                $refCheckQuery = "SELECT processed FROM payment_references WHERE reference_number = ? FOR UPDATE";
                $refCheckStmt = $conn->prepare($refCheckQuery);
                
                if ($refCheckStmt) {
                    $refCheckStmt->bind_param("s", $reference);
                    $refCheckStmt->execute();
                    $refCheckResult = $refCheckStmt->get_result();
                    
                    if ($refCheckResult->num_rows > 0) {
                        $refRow = $refCheckResult->fetch_assoc();
                        if ($refRow['processed'] == 1) {
                            $refCheckStmt->close();
                            $conn->rollback();
                            log_message("Payment already processed (via payment_references): $reference");
                            http_response_code(200);
                            echo json_encode(["success" => true, "message" => "Payment already processed"]);
                            return;
                        }
                    }
                    $refCheckStmt->close();
                }
                
                // Second check: Check payments table with lock
                $checkQuery = "SELECT payment_id FROM payments WHERE payment LIKE ? FOR UPDATE";
                $checkStmt = $conn->prepare($checkQuery);
                $paymentRef = "%$reference%";
                $checkStmt->bind_param("s", $paymentRef);
                $checkStmt->execute();
                $checkResult = $checkStmt->get_result();
                
                if ($checkResult->num_rows > 0) {
                    $checkStmt->close();
                    $conn->rollback();
                    log_message("Payment already processed (via payments table): $reference");
                    http_response_code(200); // Acknowledge receipt
                    echo json_encode(["success" => true, "message" => "Payment already processed"]);
                    return;
                }
                
                $checkStmt->close();
                log_message("Payment not yet processed, continuing with webhook handler");
                
                // Get student_id and other details
                $studentId = null;
                $receiptNumber = null;
            
                // First try to get student_id from our payment_references table
                try {
                    $refQuery = "SELECT student_id, amount, receipt_number FROM payment_references WHERE reference_number = ? AND processed = 0";
                    $refStmt = $conn->prepare($refQuery);
                    $refStmt->bind_param("s", $reference);
                    $refStmt->execute();
                    $refResult = $refStmt->get_result();
                    
                    if ($refResult->num_rows === 0) {
                        log_message("Reference not found in payment_references table, checking metadata");
                        // If not found in our database, try using the metadata from Paymongo
                        if ($studentIdFromMetadata) {
                            log_message("Using student_id from metadata: $studentIdFromMetadata");
                            $studentId = $studentIdFromMetadata;
                            $receiptNumber = $receiptNumberFromMetadata;
                            
                            // If no receipt number in metadata, generate a new one
                            if (!$receiptNumber) {
                                $receiptQuery = "SELECT MAX(CAST(receipt_number AS UNSIGNED)) AS last_receipt FROM payments";
                                $receiptResult = $conn->query($receiptQuery);
                                $receiptRow = $receiptResult->fetch_assoc();
                                $lastReceipt = $receiptRow['last_receipt'];
                                
                                if ($lastReceipt) {
                                    $receiptNumber = str_pad((int)$lastReceipt + 1, 5, "0", STR_PAD_LEFT);
                                } else {
                                    $receiptNumber = "00001";
                                }
                                log_message("Generated new receipt number: $receiptNumber");
                            } else {
                                // Format receipt number from metadata to ensure leading zeros
                                $receiptNumber = str_pad((int)$receiptNumber, 5, "0", STR_PAD_LEFT);
                            }
                        } else {
                            throw new Exception("Payment reference not found and no student_id in metadata: $reference");
                        }
                    } else {
                        // Get the student data from our database
                        $refData = $refResult->fetch_assoc();
                        $studentId = $refData['student_id'];
                        $receiptNumber = $refData['receipt_number'];
                        // Ensure receipt number has leading zeros (5 digits)
                        $receiptNumber = str_pad((int)$receiptNumber, 5, "0", STR_PAD_LEFT);
                        log_message("Found in payment_references: Student ID=$studentId, Receipt=$receiptNumber");
                    }
                    
                    $refStmt->close();
                } catch (Exception $e) {
                    log_message("Error checking payment_references: " . $e->getMessage());
                    // Continue with metadata if payment_references table doesn't exist
                        if ($studentIdFromMetadata) {
                            log_message("Using student_id from metadata due to error: $studentIdFromMetadata");
                            $studentId = $studentIdFromMetadata;
                            $receiptNumber = $receiptNumberFromMetadata;
                            
                            // Generate receipt number if not in metadata
                            if (!$receiptNumber) {
                                $receiptQuery = "SELECT MAX(CAST(receipt_number AS UNSIGNED)) AS last_receipt FROM payments";
                                $receiptResult = $conn->query($receiptQuery);
                                $receiptRow = $receiptResult->fetch_assoc();
                                $lastReceipt = $receiptRow['last_receipt'];
                                
                                if ($lastReceipt) {
                                    $receiptNumber = str_pad((int)$lastReceipt + 1, 5, "0", STR_PAD_LEFT);
                                } else {
                                    $receiptNumber = "00001";
                                }
                                log_message("Generated new receipt number: $receiptNumber");
                            } else {
                                // Format receipt number from metadata to ensure leading zeros
                                $receiptNumber = str_pad((int)$receiptNumber, 5, "0", STR_PAD_LEFT);
                            }
                        }
                }
                
                if (!$studentId) {
                    throw new Exception("Could not determine student_id for reference: $reference");
                }
            
                log_message("Processing payment for student ID: $studentId, Reference: $reference");
                
                // Get student details from personalinfo and enrollmentdata tables
            $studentName = "Student #$studentId";
            $studentStrand = "";
            $studentGrade = "";
            $studentSection = "";
            
            try {
                $studentQuery = "SELECT CONCAT(p.first_name, ' ', p.last_name) as name, 
                                       e.strand_track as strand, 
                                       e.grade_level, 
                                       e.section 
                                FROM personalinfo p
                                JOIN enrollmentdata e ON p.student_id = e.student_id
                                WHERE p.student_id = ?";
                $studentStmt = $conn->prepare($studentQuery);
                $studentStmt->bind_param("i", $studentId);
                $studentStmt->execute();
                $studentResult = $studentStmt->get_result();
                
                if ($studentData = $studentResult->fetch_assoc()) {
                    $studentName = $studentData['name'];
                    $studentStrand = $studentData['strand'];
                    $studentGrade = $studentData['grade_level'];
                    $studentSection = $studentData['section'];
                    log_message("Found student data: Name=$studentName, Strand=$studentStrand, Grade=$studentGrade, Section=$studentSection");
                } else {
                    log_message("No student data found in personalinfo/enrollmentdata tables for ID: $studentId");
                }
                
                $studentStmt->close();
            } catch (Exception $e) {
                log_message("Error getting student details: " . $e->getMessage());
                // Continue with metadata or default values
            }
            
                // Try to get values from metadata first
                $totalFee = $metadata['total_fee'] ?? null;
                $newBalance = $metadata['new_balance'] ?? null;
                $remarks = $metadata['remarks'] ?? null;
                
                // If not available in metadata, calculate them
                if ($totalFee === null || $newBalance === null) {
                    log_message("Calculating balance from database records");
                    
                    // Get current balance from latest payment record
                    $balanceQuery = "SELECT balance, total_fee, receipt_number FROM payments 
                                    WHERE student_id = ? 
                                    ORDER BY receipt_number DESC LIMIT 1";
                                    
                    $balanceStmt = $conn->prepare($balanceQuery);
                    $balanceStmt->bind_param("i", $studentId);
                    $balanceStmt->execute();
                    $balanceResult = $balanceStmt->get_result();
                    
                    if ($balanceResult->num_rows > 0) {
                        // STUDENT HAS PREVIOUS PAYMENTS - Use the existing balance
                        $balanceRow = $balanceResult->fetch_assoc();
                        $currentBalance = (float)$balanceRow['balance'];
                        $totalFee = (float)$balanceRow['total_fee'];
                        
                        log_message("DEBUG - Webhook - Latest payment record: Receipt #" . $balanceRow['receipt_number'] . ", Balance: $currentBalance, Total Fee: $totalFee");
                        log_message("DEBUG - Webhook - Payment amount to deduct: $amountInPesos");
                        
                        // Calculate new balance by subtracting from the EXISTING balance
                        $newBalance = $currentBalance - $amountInPesos;
                        // Ensure balance is never negative
                        if ($newBalance < 0) {
                            $newBalance = 0;
                        }
                        log_message("DEBUG - Webhook - Calculated new balance: $newBalance (Current: $currentBalance - Paid: $amountInPesos)");
                    } else {
                        // FIRST PAYMENT - Calculate from total fee
                        $totalFee = 5000; // Default total fee
                        $currentBalance = $totalFee;
                        
                        log_message("DEBUG - Webhook - First payment. Total fee: $totalFee, Payment amount: $amountInPesos");
                        
                        // For first payment, calculate from total fee      
                        $newBalance = $totalFee - $amountInPesos;
                        // Ensure balance is never negative
                        if ($newBalance < 0) {
                            $newBalance = 0;
                        }
                        log_message("DEBUG - Webhook - Calculated new balance: $newBalance (Total: $totalFee - Paid: $amountInPesos)");
                    }
                    
                    $balanceStmt->close();
                    
                    // Set remarks based on balance
                    $remarks = $newBalance <= 0 ? "FULLY PAID" : "PARTIAL";
                    if ($reference) {
                        $remarks .= " (Ref: $reference)";
                    }
                } else {
                    log_message("Using balance data from metadata: Balance=$newBalance, Total Fee=$totalFee");
                }
                
                // Use values from metadata if student details weren't found in database
                if ($studentName === "Student #$studentId" && isset($metadata['name'])) {
                    $studentName = $metadata['name'];
                    log_message("Using name from metadata: $studentName");
                }
                
                if (empty($studentStrand) && isset($metadata['strand'])) {
                    $studentStrand = $metadata['strand'];
                    log_message("Using strand from metadata: $studentStrand");
                }
                
                if (empty($studentGrade) && isset($metadata['grade_level'])) {
                    $studentGrade = $metadata['grade_level'];
                    log_message("Using grade level from metadata: $studentGrade");
                }
                
                if (empty($studentSection) && isset($metadata['section'])) {
                    $studentSection = $metadata['section'];
                    log_message("Using section from metadata: $studentSection");
                }
                
                // Set payment details
                $mode = "Online - Paymongo";
                $status = "PAYEE";
                $paymentType = "Tuition Fee (Webhook, Ref: $reference)";
                
                // Set the payment date (current date in YYYY-MM-DD format)
                $date = date('Y-m-d', time()); // Explicitly use current timestamp
                log_message("Setting payment date: $date");
                
                // Ensure receipt number has leading zeros (5 digits) if it exists
                if ($receiptNumber) {
                    $receiptNumber = str_pad((int)$receiptNumber, 5, "0", STR_PAD_LEFT);
                    log_message("Formatted receipt number: $receiptNumber");
                }
                
                log_message("===== SAVING PAYMENT TO DATABASE =====");
                log_message("Student: $studentName ($studentId)");
                log_message("Amount: $amountInPesos");
                log_message("Date: $date");
                log_message("New Balance: $newBalance");
                log_message("Receipt: $receiptNumber");
                
                // Save the payment record to database
                $insertQuery = "INSERT INTO payments 
                    (student_id, name, strand, grade_level, section, 
                     mode_of_payment, status, payment, date, 
                     total_fee, amount_paid, balance, remarks, receipt_number)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                
                $stmt = $conn->prepare($insertQuery);
                
                if (!$stmt) {
                    throw new Exception("Failed to prepare query: " . $conn->error);
                }
                
                // Bind parameters and execute - note: 14 parameters total
                $stmt->bind_param(
                    "issssssssdddss",  // i=student_id, 8s=(name,strand,grade,section,mode,status,payment,date), 3d=(total,amount,balance), 2s=(remarks,receipt)
                    $studentId,
                    $studentName,
                    $studentStrand,
                    $studentGrade,
                    $studentSection,
                    $mode,
                    $status,
                    $paymentType,
                    $date,           // Date parameter (9th position)
                    $totalFee,
                    $amountInPesos,
                    $newBalance,
                    $remarks,
                    $receiptNumber
                );
            
                if (!$stmt->execute()) {
                    throw new Exception("Failed to save payment record: " . $stmt->error);
                }
                
                $stmt->close();
                
                // Mark the reference as processed BEFORE commit
                try {
                    $updateQuery = "UPDATE payment_references SET processed = 1 WHERE reference_number = ?";
                    $updateStmt = $conn->prepare($updateQuery);
                    if ($updateStmt) {
                        $updateStmt->bind_param("s", $reference);
                        $updateStmt->execute();
                        $updateStmt->close();
                        log_message("✓ Marked reference as processed in payment_references table");
                    }
                } catch (Exception $e) {
                    log_message("Note: Could not update payment_references table: " . $e->getMessage());
                    // Continue - not critical
                }
                
                // Commit the transaction
                $conn->commit();
                
                log_message("✓ Payment successfully saved to database!");
                log_message("===== WEBHOOK PROCESSING COMPLETED SUCCESSFULLY =====");
                http_response_code(200);
                echo json_encode([
                    "success" => true, 
                    "message" => "Payment processed successfully",
                    "student_id" => $studentId,
                    "amount" => $amountInPesos,
                    "reference" => $reference
                ]);
                
            } catch (Exception $webhookException) {
                // Rollback on any error
                $conn->rollback();
                log_message("ERROR: Webhook processing failed: " . $webhookException->getMessage());
                http_response_code(500);
                echo json_encode([
                    "success" => false,
                    "message" => "Error processing webhook: " . $webhookException->getMessage()
                ]);
            }
        } else if ($type === 'payment.failed') {
            // Handle failed payment
            $paymentData = $data['data']['attributes']['data'];
            $reference = $paymentData['attributes']['reference_number'] ?? '';
            
            log_message("===== PAYMENT FAILED WEBHOOK =====");
            log_message("Payment failed for reference: $reference");
            
            // Try to mark in our database that this payment failed
            try {
                $updateQuery = "UPDATE payment_references SET processed = 1, status = 'failed' WHERE reference_number = ?";
                $updateStmt = $conn->prepare($updateQuery);
                $updateStmt->bind_param("s", $reference);
                $updateStmt->execute();
                $updateStmt->close();
                log_message("✓ Marked payment as FAILED in payment_references table");
            } catch (Exception $e) {
                log_message("Note: Could not update payment_references: " . $e->getMessage());
                // This is fine - the table might not exist
            }
            
            http_response_code(200);
            echo json_encode(["success" => true, "message" => "Failed payment recorded"]);
        } else {
            // Other webhook types
            log_message("Received webhook of type: $type (not processing)");
            http_response_code(200);
            echo json_encode(["success" => true, "message" => "Webhook acknowledged"]);
        }
    } catch (Exception $e) {
        log_message("===== WEBHOOK ERROR =====");
        log_message("Error processing webhook: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }
}

// Create a temporary table if it doesn't exist
function create_temp_payment_table($conn) {
    try {
        // Check if the table exists
        $tableExists = false;
        $result = $conn->query("SHOW TABLES LIKE 'payment_references'");
        if ($result->num_rows > 0) {
            $tableExists = true;
        }
        
        // Create the table if it doesn't exist
        if (!$tableExists) {
            $query = "CREATE TABLE payment_references (
                id INT(11) NOT NULL AUTO_INCREMENT,
                reference_number VARCHAR(255) NOT NULL,
                student_id INT(11) NOT NULL,
                amount DECIMAL(10,2) NOT NULL,
                receipt_number VARCHAR(50) NOT NULL,
                status VARCHAR(20) DEFAULT 'pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                processed TINYINT(1) DEFAULT 0,
                PRIMARY KEY (id),
                UNIQUE KEY (reference_number)
            )";
            
            if (!$conn->query($query)) {
                throw new Exception("Failed to create payment_references table: " . $conn->error);
            }
            
            log_message("Created payment_references table");
        }
        
        return true;
    } catch (Exception $e) {
        log_message("Error creating payment_references table: " . $e->getMessage());
        return false;
    }
}

// If execution somehow reaches here (it shouldn't due to exit in output functions)
output_error("Unknown error occurred");
?>