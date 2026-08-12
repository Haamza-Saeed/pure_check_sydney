<?php
session_start();

/*
|------------------------------
| Keep a message before logout
|------------------------------
*/
$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

session_destroy();

/*
|------------------------------
| Start a fresh session only for logout message
|------------------------------
*/
session_start();
$_SESSION['logout_success_swal'] = 'You have been logged out successfully.';

header("Location: user_dashboard.php");
exit();
?>