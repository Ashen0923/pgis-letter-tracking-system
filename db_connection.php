<?php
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
