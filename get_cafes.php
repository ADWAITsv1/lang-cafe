<?php
// Final, corrected version of get_cafes.php
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');
session_start();

// --- Database Configuration ---
define('DB_HOST', 'localhost');
define('DB_PORT', '5432');
define('DB_NAME', 's2322108');
define('DB_USER', 's2322108');
define('DB_PASS', 'Tcfgbl1T');

try {
    // --- Database Connection ---
    $dsn = sprintf("pgsql:host=%s;port=%s;dbname=%s", DB_HOST, DB_PORT, DB_NAME);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
    $pdo->exec("SET timezone='Asia/Tokyo'");

    // --- Fetch All Cafes with User Counts (Simplified for efficiency) ---
    $cafesQuery = "
        SELECT 
            c.id, 
            c.name, 
            ST_Y(c.geom) AS lat, 
            ST_X(c.geom) AS lon,
            COALESCE(ch.count, 0) AS count
        FROM cafes c
        LEFT JOIN (
            SELECT cafe_id, COUNT(*) as count
            FROM checkins
            WHERE checkin_time > NOW() - INTERVAL '3 hours'
            GROUP BY cafe_id
        ) ch ON c.id = ch.cafe_id
        ORDER BY c.name
    ";
    $cafes = $pdo->query($cafesQuery)->fetchAll();
    
    // --- Fetch Current User's Check-in Details ---
    $userCheckin = null;
    if ($sessionId = session_id()) {
        // FIX: Added 'ch.checkin_time' to the SELECT statement.
        // This is required by the script.js to display the user's check-in time.
        $userQuery = "
            SELECT 
                ch.cafe_id, 
                c.name AS cafename, 
                ch.nickname, 
                ch.checkin_time
            FROM checkins ch
            JOIN cafes c ON ch.cafe_id = c.id
            WHERE ch.session_id = ? AND ch.checkin_time > NOW() - INTERVAL '3 hours'
            LIMIT 1
        ";
        $stmt = $pdo->prepare($userQuery);
        $stmt->execute([$sessionId]);
        $userCheckin = $stmt->fetch();
    }
    
    // --- Send Success Response ---
    echo json_encode([
        'status' => 'success',
        'cafes' => $cafes,
        'user_check_in' => $userCheckin // This will be null if user is not checked in
    ]);

} catch (Exception $e) {
    http_response_code(500);
    // Log the actual error to the server's error log for debugging
    error_log("get_cafes.php Error: " . $e->getMessage());
    // Send a generic error message to the client
    echo json_encode([
        'status' => 'error',
        'message' => 'A server error occurred while fetching cafe data.'
    ]);
}
?>
