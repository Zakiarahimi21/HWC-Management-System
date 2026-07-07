<?php
// Fix: Check if session is already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

class Auth {
    public static function isLoggedIn() {
        return isset($_SESSION['user_id']);
    }
    
    public static function requireLogin() {
        if (!self::isLoggedIn()) {
            header("Location: login.php");
            exit();
        }
    }
    
    public static function requireRole($role) {
        self::requireLogin();
        $userRole = $_SESSION['user_type'];
        
        // If role is an array, check if user role is in the array
        if (is_array($role)) {
            if (!in_array($userRole, $role) && $userRole !== 'admin' && $userRole !== 'director') {
                header("Location: " . $userRole . "_dashboard.php");
                exit();
            }
        } else {
            // Single role check
            if ($userRole !== $role && $userRole !== 'admin' && $userRole !== 'director') {
                header("Location: " . $userRole . "_dashboard.php");
                exit();
            }
        }
    }
    
    public static function getUserInfo() {
        if (self::isLoggedIn()) {
            return [
                'id' => $_SESSION['user_id'],
                'username' => $_SESSION['username'],
                'name' => $_SESSION['full_name'],
                'type' => $_SESSION['user_type'],
                'email' => $_SESSION['email']
            ];
        }
        return null;
    }
}
?>