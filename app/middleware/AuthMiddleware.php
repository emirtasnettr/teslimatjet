<?php
/**
 * Authentication Middleware
 */

class AuthMiddleware {
    public static function check() {
        if (!isLoggedIn()) {
            setFlash('error', 'Lütfen giriş yapın');
            redirect('login.php');
        }
    }
    
    public static function guest() {
        if (isLoggedIn()) {
            redirect('dashboard.php');
        }
    }
}
