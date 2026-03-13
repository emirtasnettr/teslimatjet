<?php
/**
 * Customer Model
 */

class Customer {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function findByUserId($userId) {
        return $this->db->fetchOne(
            "SELECT c.*, u.email, u.full_name, u.phone 
             FROM customers c 
             JOIN users u ON c.user_id = u.id 
             WHERE c.user_id = ?",
            [$userId]
        );
    }
    
    public function findById($id) {
        return $this->db->fetchOne(
            "SELECT c.*, u.email, u.full_name, u.phone 
             FROM customers c 
             JOIN users u ON c.user_id = u.id 
             WHERE c.id = ?",
            [$id]
        );
    }
    
    public function getAll() {
        return $this->db->fetchAll(
            "SELECT c.*, u.email, u.full_name, u.phone 
             FROM customers c 
             JOIN users u ON c.user_id = u.id 
             ORDER BY c.created_at DESC"
        );
    }
    
    public function create($userId, $data) {
        $sql = "INSERT INTO customers 
                (user_id, registration_type, company_name, tax_office, tax_number, 
                 authorized_person, authorized_phone, authorized_email) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        
        return $this->db->insert($sql, [
            $userId,
            $data['registration_type'],
            $data['company_name'] ?? null,
            $data['tax_office'] ?? null,
            $data['tax_number'] ?? null,
            $data['authorized_person'] ?? null,
            $data['authorized_phone'] ?? null,
            $data['authorized_email'] ?? null
        ]);
    }
    
    public function updateCreditStatus($id, $enabled, $balance = null) {
        $sql = "UPDATE customers SET credit_enabled = ?";
        $params = [$enabled];
        
        if ($balance !== null) {
            $sql .= ", credit_balance = ?";
            $params[] = $balance;
        }
        
        $sql .= " WHERE id = ?";
        $params[] = $id;
        
        return $this->db->execute($sql, $params);
    }
    
    public function updateDebtStatus($id, $enabled) {
        return $this->db->execute(
            "UPDATE customers SET debt_enabled = ? WHERE id = ?",
            [$enabled, $id]
        );
    }
    
    public function addCredit($customerId, $amount) {
        $customer = $this->findById($customerId);
        $newBalance = $customer['credit_balance'] + $amount;
        
        $this->db->execute(
            "UPDATE customers SET credit_balance = ? WHERE id = ?",
            [$newBalance, $customerId]
        );
        
        // İşlem geçmişine kaydet
        $this->db->insert(
            "INSERT INTO credit_transactions 
             (customer_id, transaction_type, amount, balance_before, balance_after, created_by) 
             VALUES (?, 'deposit', ?, ?, ?, ?)",
            [$customerId, $amount, $customer['credit_balance'], $newBalance, $_SESSION['user_id']]
        );
        
        return $newBalance;
    }
    
    public function deductCredit($customerId, $amount) {
        $customer = $this->findById($customerId);
        
        if ($customer['credit_balance'] < $amount) {
            return false;
        }
        
        $newBalance = $customer['credit_balance'] - $amount;
        
        $this->db->execute(
            "UPDATE customers SET credit_balance = ? WHERE id = ?",
            [$newBalance, $customerId]
        );
        
        // İşlem geçmişine kaydet
        $this->db->insert(
            "INSERT INTO credit_transactions 
             (customer_id, transaction_type, amount, balance_before, balance_after, created_by) 
             VALUES (?, 'withdrawal', ?, ?, ?, ?)",
            [$customerId, $amount, $customer['credit_balance'], $newBalance, $_SESSION['user_id']]
        );
        
        return $newBalance;
    }
}
