<?php
/**
 * Role-based Access Control Middleware
 */

class RoleMiddleware {
    public static function admin() {
        AuthMiddleware::check();
        if (!hasRole('admin')) {
            setFlash('error', 'Bu sayfaya erişim yetkiniz yok');
            redirect('dashboard.php');
        }
    }
    
    public static function customer() {
        AuthMiddleware::check();
        if (!hasRole('customer')) {
            setFlash('error', 'Bu sayfaya erişim yetkiniz yok');
            redirect('dashboard.php');
        }
    }
    
    public static function courier() {
        AuthMiddleware::check();
        if (!hasRole('courier')) {
            setFlash('error', 'Bu sayfaya erişim yetkiniz yok');
            redirect('dashboard.php');
        }
    }
    
    public static function accountant() {
        AuthMiddleware::check();
        if (!hasRole('accountant')) {
            setFlash('error', 'Bu sayfaya erişim yetkiniz yok');
            redirect('dashboard.php');
        }
    }
    
    public static function operationManager() {
        AuthMiddleware::check();
        if (!hasRole('operation_manager')) {
            setFlash('error', 'Bu sayfaya erişim yetkiniz yok');
            redirect('dashboard.php');
        }
    }
    
    public static function operationSpecialist() {
        AuthMiddleware::check();
        if (!hasRole('operation_specialist')) {
            setFlash('error', 'Bu sayfaya erişim yetkiniz yok');
            redirect('dashboard.php');
        }
    }
    
    // Admin, Operasyon Yöneticisi ve Operasyon Uzmanı için ortak kontrol
    public static function adminOrOperation() {
        AuthMiddleware::check();
        if (!hasRole('admin') && !hasRole('operation_manager') && !hasRole('operation_specialist')) {
            setFlash('error', 'Bu sayfaya erişim yetkiniz yok');
            redirect('dashboard.php');
        }
    }
}
