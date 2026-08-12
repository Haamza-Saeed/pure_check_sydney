<?php
$host = "localhost";
$username = "root";
$password = "";
$database = "pure_check_sydney";

$conn = new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}
?>