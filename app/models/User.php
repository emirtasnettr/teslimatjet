<?php
/**
 * User Model
 */

class User {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function findByEmail($email) {
        return $this->db->fetchOne(
            "SELECT * FROM users WHERE email = ?",
            [$email]
        );
    }
    
    public function findById($id) {
        return $this->db->fetchOne(
            "SELECT * FROM users WHERE id = ?",
            [$id]
        );
    }
    
    public function create($data) {
        $sql = "INSERT INTO users (email, password, role, full_name, phone) 
                VALUES (?, ?, ?, ?, ?)";
        
        return $this->db->insert($sql, [
            $data['email'],
            hashPassword($data['password']),
            $data['role'] ?? 'customer',
            $data['full_name'],
            $data['phone'] ?? null
        ]);
    }
    
    public function update($id, $data) {
        $sql = "UPDATE users SET full_name = ?, phone = ?, updated_at = NOW() WHERE id = ?";
        return $this->db->execute($sql, [
            $data['full_name'],
            $data['phone'] ?? null,
            $id
        ]);
    }
    
    public function updatePassword($id, $password) {
        $sql = "UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?";
        return $this->db->execute($sql, [
            hashPassword($password),
            $id
        ]);
    }
    
    public function updateRole($id, $role) {
        $sql = "UPDATE users SET role = ?, updated_at = NOW() WHERE id = ?";
        return $this->db->execute($sql, [
            $role,
            $id
        ]);
    }
    
    public function updateStatus($id, $isActive) {
        $sql = "UPDATE users SET is_active = ?, updated_at = NOW() WHERE id = ?";
        return $this->db->execute($sql, [
            $isActive ? 1 : 0,
            $id
        ]);
    }
    
    public function updateEmail($id, $email) {
        // Email'in başka bir kullanıcı tarafından kullanılıp kullanılmadığını kontrol et
        $existing = $this->db->fetchOne(
            "SELECT id FROM users WHERE email = ? AND id != ?",
            [$email, $id]
        );
        
        if ($existing) {
            return false; // Email zaten kullanılıyor
        }
        
        $sql = "UPDATE users SET email = ?, updated_at = NOW() WHERE id = ?";
        return $this->db->execute($sql, [
            $email,
            $id
        ]);
    }
    
    public function login($email, $password) {
        $user = $this->findByEmail($email);
        
        if (!$user || !verifyPassword($password, $user['password'])) {
            return false;
        }
        
        if (!$user['is_active']) {
            return false;
        }
        
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_name'] = $user['full_name'];
        
        return true;
    }
    
    public function logout() {
        session_destroy();
        redirect('login.php');
    }
}
