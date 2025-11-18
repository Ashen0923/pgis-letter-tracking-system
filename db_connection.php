<?php
// Set timezone to match your local time (UTC+5:30 for Sri Lanka/India)
// Change this to your actual timezone if different
date_default_timezone_set('Asia/Colombo');  // Sri Lanka time (UTC+5:30)
// Alternative timezones:
// date_default_timezone_set('Asia/Kolkata');  // India time (UTC+5:30)
// date_default_timezone_set('Asia/Dhaka');     // Bangladesh time (UTC+6:00)

// SQL Server connection details
$serverName = "LAPTOP-O57LK3RJ";  // or ".\SQLEXPRESS" if you used a named instance
$connectionOptions = array(
    "Database" => "pgis_tracking", // your DB name
    "Uid" => "sa",                 // your SQL Server username
    "PWD" => "Dineth@12345",// your SQL Server password
    "CharacterSet" => "UTF-8"
);

// Connect to SQL Server
$conn = sqlsrv_connect($serverName, $connectionOptions);

// Check connection
if (!$conn) {
    die("❌ Connection failed: " . print_r(sqlsrv_errors(), true));
}
?>
