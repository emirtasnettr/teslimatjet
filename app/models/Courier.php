<?php
/**
 * Courier Model
 */

class Courier {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function findByUserId($userId) {
        return $this->db->fetchOne(
            "SELECT c.*, u.email, u.full_name, u.phone 
             FROM couriers c 
             JOIN users u ON c.user_id = u.id 
             WHERE c.user_id = ?",
            [$userId]
        );
    }
    
    public function findById($id) {
        return $this->db->fetchOne(
            "SELECT c.*, u.email, u.full_name, u.phone 
             FROM couriers c 
             JOIN users u ON c.user_id = u.id 
             WHERE c.id = ?",
            [$id]
        );
    }
    
    public function getAll() {
        return $this->db->fetchAll(
            "SELECT c.*, u.email, u.full_name, u.phone 
             FROM couriers c 
             JOIN users u ON c.user_id = u.id 
             WHERE c.is_active = 1
             ORDER BY u.full_name"
        );
    }
    
    public function create($userId, $data = []) {
        $sql = "INSERT INTO couriers (user_id, identity_number, vehicle_type, license_plate) 
                VALUES (?, ?, ?, ?)";
        
        return $this->db->insert($sql, [
            $userId,
            $data['identity_number'] ?? null,
            $data['vehicle_type'] ?? null,
            $data['license_plate'] ?? null
        ]);
    }
    
    public function getBankAccounts($courierId) {
        return $this->db->fetchAll(
            "SELECT * FROM courier_bank_accounts WHERE courier_id = ? ORDER BY is_default DESC, created_at DESC",
            [$courierId]
        );
    }
    
    public function addBankAccount($courierId, $data) {
        $sql = "INSERT INTO courier_bank_accounts 
                (courier_id, bank_name, iban, account_holder, is_default) 
                VALUES (?, ?, ?, ?, ?)";
        
        // Eğer default ise diğerlerini default yapma
        if ($data['is_default']) {
            $this->db->execute(
                "UPDATE courier_bank_accounts SET is_default = 0 WHERE courier_id = ?",
                [$courierId]
            );
        }
        
        return $this->db->insert($sql, [
            $courierId,
            $data['bank_name'],
            $data['iban'],
            $data['account_holder'],
            $data['is_default'] ? 1 : 0
        ]);
    }
    
    public function updateEarnings($courierId, $amount) {
        $courier = $this->findById($courierId);
        $newTotal = $courier['total_earnings'] + $amount;
        $newPending = $courier['pending_balance'] + $amount;
        
        $this->db->execute(
            "UPDATE couriers SET total_earnings = ?, pending_balance = ? WHERE id = ?",
            [$newTotal, $newPending, $courierId]
        );
    }
}
