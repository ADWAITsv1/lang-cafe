<?php
// ~/public_html/Final_assignment/test_db.php
ini_set('display_errors',1);
error_reporting(E_ALL);

$host = 'localhost';
$port = '5432';
$db   = 's2322108';
$user = 's2322108';
$pass = 'Tcfgbl1T';  // ← YOUR EXACT PASSWORD
$dsn  = "pgsql:host=$host;port=$port;dbname=$db";

try {
  $pdo = new PDO($dsn,$user,$pass,[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION
  ]);
  $row = $pdo
    ->query("SELECT COUNT(*) AS cnt FROM cafes")
    ->fetch(PDO::FETCH_ASSOC);
  echo "Connected OK. cafes table has {$row['cnt']} rows.";
} catch(PDOException $e) {
  echo "DB error: ".$e->getMessage();
}
