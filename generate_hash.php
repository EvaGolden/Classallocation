<?php
// This script generates a new password hash for the string 'admin'.
// Use this hash to update the 'users' table in your database schema.

$password = 'admin';
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

echo "The new password hash for 'admin' is:<br>";
echo $hashed_password;
?>
