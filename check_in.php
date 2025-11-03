<?php
// Enhanced check_in.php with improved validation and security
ini_set('display_errors', 0); // Keep this off for production
error_reporting(E_ALL);
header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');

session_start();

// FIX: Including the full class definition to prevent fatal errors.
class ApiResponse {
    public static function success($message, $data = null) {
        self::send(['status' => 'success', 'message' => $message, 'data' => $data]);
    }
    
    public static function error($message, $code = 400) {
        http_response_code($code);
        self::send(['status' => 'error', 'message' => $message]);
    }
    
    private static function send($data) {
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

class DatabaseConfig {
    const HOST = 'localhost';
    const PORT = '5432';
    const DB = 's2322108';
    const USER = 's2322108';
    const PASS = 'Tcfgbl1T';
}

class InputValidator {
    public static function validateNickname($nickname) {
        $nickname = trim($nickname);
        if (empty($nickname)) return ['valid' => false, 'message' => 'Nickname is required.'];
        if (mb_strlen($nickname) < 2) return ['valid' => false, 'message' => 'Nickname must be at least 2 characters.'];
        if (mb_strlen($nickname) > 50) return ['valid' => false, 'message' => 'Nickname is too long.'];
        if (!preg_match('/^[\p{L}\p{N}\s\-_\.]+$/u', $nickname)) return ['valid' => false, 'message' => 'Nickname contains invalid characters.'];
        return ['valid' => true, 'value' => $nickname];
    }
    
    public static function validateLanguages($languages, $fieldName) {
        $languages = trim($languages);
        if (empty($languages)) return ['valid' => false, 'message' => "{$fieldName} is required."];
        if (mb_strlen($languages) > 200) return ['valid' => false, 'message' => "{$fieldName} is too long."];
        if (!preg_match('/^[\p{L}\p{N}\s,\-\(\)\/]+$/u', $languages)) return ['valid' => false, 'message' => "{$fieldName} contains invalid characters."];
        return ['valid' => true, 'value' => $languages];
    }
    
    public static function validateCafeId($cafeId) {
        if (empty($cafeId) || !is_numeric($cafeId) || $cafeId <= 0) {
            return ['valid' => false, 'message' => 'A valid café selection is required.'];
        }
        return ['valid' => true, 'value' => (int)$cafeId];
    }
}

function getDatabaseConnection() {
    $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s", 
                   DatabaseConfig::HOST, DatabaseConfig::PORT, DatabaseConfig::DB);
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    try {
        return new PDO($dsn, DatabaseConfig::USER, DatabaseConfig::PASS, $options);
    } catch (PDOException $e) {
        error_log("DB Connection Failed: " . $e->getMessage());
        ApiResponse::error('Cannot connect to the service.', 503);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ApiResponse::error('Method not allowed.', 405);
}

$data = json_decode(file_get_contents('php://input'), true);
if (json_last_error() !== JSON_ERROR_NONE) {
    ApiResponse::error('Invalid request data.');
}

// FIX: Re-instating the validation logic before attempting database operations.
$validations = [
    'nickname' => InputValidator::validateNickname($data['nickname'] ?? ''),
    'speaks'   => InputValidator::validateLanguages($data['speaks'] ?? '', 'Languages you speak'),
    'learns'   => InputValidator::validateLanguages($data['learns'] ?? '', 'Languages you want to learn'),
    'cafeId'   => InputValidator::validateCafeId($data['cafeId'] ?? '')
];

foreach ($validations as $field => $validation) {
    if (!$validation['valid']) {
        ApiResponse::error($validation['message']);
    }
}

$nickname = $validations['nickname']['value'];
$speaks = $validations['speaks']['value'];
$learns = $validations['learns']['value'];
$cafeId = $validations['cafeId']['value'];
$sessionId = session_id();

if (empty($sessionId)) {
    ApiResponse::error('Your session is invalid. Please refresh the page.', 401);
}

try {
    $pdo = getDatabaseConnection();
    
    $cafeCheckStmt = $pdo->prepare("SELECT name FROM cafes WHERE id = ?");
    $cafeCheckStmt->execute([$cafeId]);
    if (!$cafe = $cafeCheckStmt->fetch()) {
        ApiResponse::error('The selected café could not be found.', 404);
    }
    
    $pdo->beginTransaction();
    
    $deleteStmt = $pdo->prepare("DELETE FROM checkins WHERE session_id = ?");
    $deleteStmt->execute([$sessionId]);
    
    $insertStmt = $pdo->prepare(
        "INSERT INTO checkins (cafe_id, session_id, nickname, languages_spoken, languages_learning, checkin_time)
         VALUES (?, ?, ?, ?, ?, NOW()) RETURNING id"
    );
    $insertStmt->execute([$cafeId, $sessionId, $nickname, $speaks, $learns]);
    
    if (!$result = $insertStmt->fetch()) {
        throw new Exception('Failed to create new check-in.');
    }
    
    $pdo->commit();
    
    ApiResponse::success("Successfully checked in to {$cafe['name']}!", ['checkin_id' => $result['id']]);
    
} catch (PDOException | Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Check-in script error: " . $e->getMessage());
    ApiResponse::error('An error occurred during check-in. Please try again.', 500);
}

?>