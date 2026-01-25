<?php
// Enable error reporting for debugging (consider disabling in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Handle CORS
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// Respond to preflight (OPTIONS) request and exit
if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    http_response_code(200);
    exit();
}

// Updated path for hosted environment
// Using absolute paths to ensure files are found
require_once $_SERVER['DOCUMENT_ROOT'] . '/PHPMailer-master/src/Exception.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/PHPMailer-master/src/PHPMailer.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/PHPMailer-master/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Set content type header
header("Content-Type: application/json");

// Default response
$response = [
    "success" => false,
    "message" => "Unknown error occurred"
];

// Log function for debugging
function logError($message) {
    error_log("[EMAIL ERROR] " . $message);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get and parse JSON data
    $jsonData = file_get_contents("php://input");
    $data = json_decode($jsonData, true);

    // Log received data for debugging
    error_log("Received email request: " . $jsonData);

    // Validate input data
    if (isset($data['email']) && !empty($data['email']) && 
        isset($data['first_name']) && isset($data['last_name'])) {
        
        // Sanitize input
        $userEmail = filter_var($data['email'], FILTER_SANITIZE_EMAIL);
        $firstName = htmlspecialchars($data['first_name']);
        $lastName = htmlspecialchars($data['last_name']);
        $fullName = $firstName . ' ' . $lastName;

        // Create new PHPMailer instance
        $mail = new PHPMailer(true);

        try {
            // Server settings
            $mail->SMTPDebug = 0;                      // Set to 0 for production, 2 for debugging
            $mail->isSMTP();                           // Use SMTP
            $mail->Host       = 'smtp.gmail.com';      // Gmail SMTP server
            $mail->SMTPAuth   = true;                  // Enable SMTP authentication
            $mail->Username   = 'collegeofasianorthills@gmail.com'; // SMTP username
            $mail->Password   = 'avzz uauu rtpq hrrd'; // SMTP password (app password)
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // Enable TLS encryption
            $mail->Port       = 587;                   // TCP port to connect to

            // Recipients
            $mail->setFrom('collegeofasianorthills@gmail.com', 'Northills College of Asia');
            $mail->addAddress($userEmail, $fullName);  // Add recipient with name

            // Email content
            $mail->isHTML(true);
            $mail->Subject = 'Welcome to Northills College of Asia - Account Confirmation';
            $mail->Body = "
                <html>
                <body style='font-family: Arial, sans-serif; line-height: 1.6; color: #333;'>
                    <div style='max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd;'>
                        <div style='background-color: #004d00; padding: 15px; text-align: center;'>
                            <h1 style='color: white; margin: 0;'>Northills College of Asia</h1>
                        </div>
                        <div style='padding: 20px;'>
                            <h2 style='color: #004d00;'>Welcome, <strong>$fullName</strong>!</h2>
                            <p>Your account has been successfully registered in our Online Pre-Admission System.</p>
                            <p>We're excited to have you join our community of learners!</p>
                            <p>You can now log in to your account and complete your application process.</p>
                            
                            <!-- Login Button with Icon -->
                            <div style='text-align: center; margin: 30px 0;'>
                                <a href='https://ncamisshs.com/#/admission-login' 
                                   style='display: inline-block; background-color: #004d00; color: white; padding: 15px 30px; 
                                          text-decoration: none; border-radius: 5px; font-size: 16px; font-weight: bold;
                                          box-shadow: 0 4px 8px rgba(0,0,0,0.2); transition: background-color 0.3s;'>
                                    <!-- Login Icon (SVG) -->
                                    <svg width='20' height='20' viewBox='0 0 24 24' fill='white' style='vertical-align: middle; margin-right: 8px;'>
                                        <path d='M10,17.25V14H3V10H10V6.75L15.25,12L10,17.25M8,2H17A2,2 0 0,1 19,4V20A2,2 0 0,1 17,22H8A2,2 0 0,1 6,20V16H8V20H17V4H8V8H6V4A2,2 0 0,1 8,2Z'/>
                                    </svg>
                                    LOGIN TO YOUR ACCOUNT
                                </a>
                            </div>
                            
                            <p style='font-size: 14px; color: #666; text-align: center;'>
                                Click the button above to access your account and continue with your application.
                            </p>
                            
                            <p style='margin-top: 30px;'>Best regards,<br>Northills College of Asia Admissions Team</p>
                        </div>
                        <div style='background-color: #f5f5f5; padding: 15px; text-align: center; font-size: 12px;'>
                            <p>This is an automated message. Please do not reply to this email.</p>
                            <p>If you're having trouble clicking the button above, copy and paste this URL into your browser:</p>
                            <p style='color: #004d00; word-break: break-all;'>https://ncamisshs.com/#/admission-login</p>
                        </div>
                    </div>
                </body>
                </html>
            ";
            
            // Plain text version for non-HTML mail clients
            $mail->AltBody = "Welcome to Northills College of Asia, $fullName! Your account has been successfully registered. You can now log in at: https://ncamisshs.com/#/admission-login Thank you for joining us!";

            // Send the email
            if ($mail->send()) {
                $response["success"] = true;
                $response["message"] = "A confirmation email has been sent to " . htmlspecialchars($userEmail);
                error_log("Email successfully sent to: " . $userEmail);
            } else {
                throw new Exception("Email not sent: " . $mail->ErrorInfo);
            }
        } catch (Exception $e) {
            logError("Mailer Error: " . $e->getMessage());
            $response["success"] = false;
            $response["message"] = "Failed to send email. Error: " . $mail->ErrorInfo;
        }
    } else {
        logError("Missing required fields in request");
        $response["message"] = "Error: Email address, first name, and last name are required.";
    }
} else {
    logError("Invalid request method: " . $_SERVER["REQUEST_METHOD"]);
    $response["message"] = "Invalid request method. Only POST requests are accepted.";
}

// Return JSON response
echo json_encode($response);
?>