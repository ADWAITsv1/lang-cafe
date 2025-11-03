<?php
// Enhanced cancel.php with better error handling and logging
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');

session_start();

// Database configuration
class DatabaseConfig {
    const HOST = 'localhost';
    const PORT = '5432';
    const DB = 's2322108';
    const USER = 's2322108';
    const PASS = 'Tcfgbl1T';
}

// Response helper class
class ApiResponse {
    public static function success($message, $data = null) {
        return self::send(['status' => 'success', 'message' => $message, 'data' => $data]);
    }
    
    public static function error($message, $code = 400, $details = null) {
        http_response_code($code);
        return self::send([
            'status' => 'error', 
            'message' => $message,
            'details' => $details,
            'timestamp' => date('c')
        ]);
    }
    
    private static function send($data) {
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// Database connection
function getDatabaseConnection() {
    $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s", 
                   DatabaseConfig::HOST, 
                   DatabaseConfig::PORT, 
                   DatabaseConfig::DB);
    
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ];
    
    try {
        $pdo = new PDO($dsn, DatabaseConfig::USER, DatabaseConfig::PASS, $options);
        $pdo->exec("SET timezone='Asia/Tokyo'");
        return $pdo;
    } catch (PDOException $e) {
        error_log("Database connection failed: " . $e->getMessage());
        ApiResponse::error('Database connection failed. Please try again later.', 503);
    }
}

// Validate request method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ApiResponse::error('Method not allowed', 405);
}

$sessionId = session_id();
if (empty($sessionId)) {
    ApiResponse::error('Invalid session', 401);
}

try {
    $pdo = getDatabaseConnection();
    
    // First, get information about the current check-in before deleting
    $getCheckinStmt = $pdo->prepare("
        SELECT 
            ch.nickname,
            c.name as cafe_name,
            ch.checkin_time,
            EXTRACT(EPOCH FROM (NOW() - ch.checkin_time)) / 60 AS minutes_checked_in
        FROM checkins ch
        JOIN cafes c ON ch.cafe_id = c.id
        WHERE ch.session_id = ? 
          AND ch.checkin_time > NOW() - INTERVAL '3 hours'
        ORDER BY ch.checkin_time DESC
        LIMIT 1
    ");
    
    $getCheckinStmt->execute([$sessionId]);
    $currentCheckin = $getCheckinStmt->fetch();
    
    if (!$currentCheckin) {
        ApiResponse::error('No active check-in found to cancel', 404);
    }
    
    // Begin transaction
    $pdo->beginTransaction();
    
    try {
        // Delete the check-in
        $deleteStmt = $pdo->prepare("DELETE FROM checkins WHERE session_id = ?");
        $deleteResult = $deleteStmt->execute([$sessionId]);
        $rowsAffected = $deleteStmt->rowCount();
        
        if ($rowsAffected === 0) {
            $pdo->rollBack();
            ApiResponse::error('No active check-in found to cancel', 404);
        }
        
        // Get updated count for the cafe
        $cafeCountStmt = $pdo->prepare("
            SELECT 
                c.id,
                c.name,
                COUNT(ch.id) as current_count
            FROM cafes c
            LEFT JOIN checkins ch ON c.id = ch.cafe_id 
                AND ch.checkin_time > NOW() - INTERVAL '3 hours'
            WHERE c.name = ?
            GROUP BY c.id, c.name
        ");
        
        $cafeCountStmt->execute([$currentCheckin['cafe_name']]);
        $cafeInfo = $cafeCountStmt->fetch();
        
        // Commit transaction
        $pdo->commit();
        
        // Calculate how long they were checked in
        $minutesCheckedIn = round($currentCheckin['minutes_checked_in']);
        $timeMessage = '';
        
        if ($minutesCheckedIn < 60) {
            $timeMessage = "You were checked in for {$minutesCheckedIn} minutes.";
        } else {
            $hours = floor($minutesCheckedIn / 60);
            $minutes = $minutesCheckedIn % 60;
            $timeMessage = "You were checked in for {$hours} hour(s) and {$minutes} minutes.";
        }
        
        // Log successful cancellation
        error_log("Check-in cancelled: User '{$currentCheckin['nickname']}' from cafe '{$currentCheckin['cafe_name']}' (Session: {$sessionId})");
        
        ApiResponse::success(
            "Check-in cancelled successfully. {$timeMessage}",
            [
                'was_at_cafe' => $currentCheckin['cafe_name'],
                'was_checked_in_for_minutes' => $minutesCheckedIn,
                'cafe_current_count' => (int)($cafeInfo['current_count'] ?? 0),
                'cancelled_at' => date('c')
            ]
        );
        
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
    
} catch (PDOException $e) {
    error_log("Database error in cancel.php: " . $e->getMessage());
    
    // Check for specific database errors
    if (strpos($e->getMessage(), 'connection') !== false) {
        ApiResponse::error('Database connection lost. Please try again.', 503);
    } else {
        ApiResponse::error('Database error occurred. Please try again.', 500);
    }
    
} catch (Exception $e) {
    error_log("General error in cancel.php: " . $e->getMessage());
    ApiResponse::error('Cancellation failed: ' . $e->getMessage(), 500);
}
?>