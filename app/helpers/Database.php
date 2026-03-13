<?php
/**
 * Database Helper Class
 * PDO wrapper with prepared statements
 */

class Database {
    private static $instance = null;
    private $pdo;
    
    private function __construct() {
        // Production ortamını algıla
        $isProduction = isset($_SERVER['HTTP_HOST']) && (
            strpos($_SERVER['HTTP_HOST'], 'pointhub.com.tr') !== false ||
            strpos($_SERVER['HTTP_HOST'], 'qrgastro.com.tr') !== false ||
            strpos($_SERVER['HTTP_HOST'], 'webtasarlat.com') !== false
        );
        
        // Ortama göre doğru config dosyasını yükle
        $configFile = $isProduction && file_exists(CONFIG_PATH . '/database.production.php')
            ? CONFIG_PATH . '/database.production.php'
            : CONFIG_PATH . '/database.php';
        
        $config = require $configFile;
        
        try {
            $dsn = sprintf(
                "mysql:host=%s;port=%s;dbname=%s;charset=%s",
                $config['host'],
                $config['port'],
                $config['dbname'],
                $config['charset']
            );
            
            $this->pdo = new PDO(
                $dsn,
                $config['username'],
                $config['password'],
                $config['options']
            );
        } catch (PDOException $e) {
            die("Veritabanı bağlantı hatası: " . $e->getMessage());
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->pdo;
    }
    
    // Query execution helper
    public function query($sql, $params = []) {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt;
        } catch (PDOException $e) {
            error_log("Database Query Error: " . $e->getMessage());
            throw $e;
        }
    }
    
    // Fetch single row
    public function fetchOne($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? $result : null;
    }
    
    // Fetch all rows
    public function fetchAll($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Insert and return last insert ID
    public function insert($sql, $params = []) {
        try {
            $stmt = $this->query($sql, $params);
            $lastInsertId = $this->pdo->lastInsertId();
            if (!$lastInsertId || $lastInsertId == 0) {
                error_log('Database Insert Warning: lastInsertId is 0 or false. SQL: ' . $sql);
                error_log('Database Insert Params: ' . json_encode($params));
            }
            return $lastInsertId;
        } catch (PDOException $e) {
            error_log('Database Insert Error: ' . $e->getMessage());
            error_log('Database Insert SQL: ' . $sql);
            error_log('Database Insert Params: ' . json_encode($params));
            throw $e;
        }
    }
    
    // Update/Delete
    public function execute($sql, $params = []) {
        return $this->query($sql, $params);
    }
}
