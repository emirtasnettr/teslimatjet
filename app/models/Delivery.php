<?php
/**
 * Delivery Model
 */

class Delivery {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance();
    }
    
    public function findById($id) {
        return $this->db->fetchOne(
            "SELECT d.*, 
                    c.company_name as customer_company, u.full_name as customer_name,
                    cou_u.full_name as courier_name
             FROM deliveries d
             LEFT JOIN customers c ON d.customer_id = c.id
             LEFT JOIN users u ON c.user_id = u.id
             LEFT JOIN couriers cou ON d.courier_id = cou.id
             LEFT JOIN users cou_u ON cou.user_id = cou_u.id
             WHERE d.id = ?",
            [$id]
        );
    }
    
    public function getAll($filters = []) {
        $sql = "SELECT d.*, 
                       c.company_name as customer_company, u.full_name as customer_name,
                       cou_u.full_name as courier_name
                FROM deliveries d
                LEFT JOIN customers c ON d.customer_id = c.id
                LEFT JOIN users u ON c.user_id = u.id
                LEFT JOIN couriers cou ON d.courier_id = cou.id
                LEFT JOIN users cou_u ON cou.user_id = cou_u.id
                WHERE 1=1";
        
        $params = [];
        
        if (!empty($filters['status'])) {
            $sql .= " AND d.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['customer_id'])) {
            $sql .= " AND d.customer_id = ?";
            $params[] = $filters['customer_id'];
        }
        
        if (!empty($filters['courier_id'])) {
            $sql .= " AND d.courier_id = ?";
            $params[] = $filters['courier_id'];
        }
        
        if (!empty($filters['unassigned'])) {
            $sql .= " AND d.courier_id IS NULL AND d.status = 'planned'";
        }
        
        if (!empty($filters['pending'])) {
            $sql .= " AND d.status = 'pending'";
        }
        
        $sql .= " ORDER BY d.created_at DESC";
        
        return $this->db->fetchAll($sql, $params);
    }
    
    public function create($data) {
        // delivery_type_id kontrolü - eğer yoksa veya geçersizse, varsayılan olarak ilk aktif teslimat tipini kullan
        $deliveryTypeId = null;
        if (!empty($data['delivery_type_id'])) {
            $deliveryTypeId = intval($data['delivery_type_id']);
            // Geçerliliğini kontrol et
            try {
                $typeExists = $this->db->fetchOne(
                    "SELECT id FROM delivery_types WHERE id = ?",
                    [$deliveryTypeId]
                );
                if (!$typeExists) {
                    $deliveryTypeId = null;
                }
            } catch (Exception $e) {
                $deliveryTypeId = null;
            }
        }
        
        // Eğer hala null ise, varsayılan olarak ilk teslimat tipini al (aktif olmasa bile)
        if ($deliveryTypeId === null) {
            try {
                $defaultType = $this->db->fetchOne(
                    "SELECT id FROM delivery_types ORDER BY sort_order LIMIT 1"
                );
                if ($defaultType) {
                    $deliveryTypeId = $defaultType['id'];
                }
            } catch (Exception $e) {
                // delivery_types tablosu yoksa veya boşsa NULL bırak
                $deliveryTypeId = null;
            }
        }
        
        $sql = "INSERT INTO deliveries 
                (customer_id, pickup_address_id, pickup_address_manual, 
                 pickup_contact_name, pickup_contact_phone, pickup_district,
                 delivery_address_id, delivery_address_manual,
                 delivery_contact_name, delivery_contact_phone, delivery_district,
                 status, delivery_fee, payment_method, delivery_type_id, estimated_delivery_time, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $params = [
            $data['customer_id'],
            $data['pickup_address_id'] ?? null,
            $data['pickup_address_manual'] ?? null,
            $data['pickup_contact_name'],
            $data['pickup_contact_phone'],
            $data['pickup_district'] ?? null,
            $data['delivery_address_id'] ?? null,
            $data['delivery_address_manual'] ?? null,
            $data['delivery_contact_name'],
            $data['delivery_contact_phone'],
            $data['delivery_district'],
            $data['status'] ?? 'pending',
            $data['delivery_fee'],
            $data['payment_method'] ?? 'transfer',
            $deliveryTypeId,
            (!empty($data['estimated_delivery_time']) && $data['estimated_delivery_time'] !== '') ? $data['estimated_delivery_time'] : null,
            $data['created_by']
        ];
        
        error_log('Delivery Model: Inserting delivery with params: ' . json_encode($params));
        
        $deliveryId = $this->db->insert($sql, $params);
        
        if (!$deliveryId || $deliveryId == 0) {
            error_log('Delivery Model: Failed to create delivery. Last insert ID: ' . $this->db->getConnection()->lastInsertId());
            throw new Exception('Teslimat oluşturulamadı. Lütfen tekrar deneyin.');
        }
        
        error_log('Delivery Model: Delivery created successfully with ID: ' . $deliveryId);
        
        // Durum geçmişine kaydet (bildirim gönderme - henüz atanmadı)
        try {
            $initialStatus = $data['status'] ?? 'pending';
            $this->updateStatus($deliveryId, $initialStatus, $data['created_by'], null, false);
        } catch (Exception $e) {
            // Durum geçmişi kaydedilemezse devam et, kritik değil
            error_log('Delivery Status History Error: ' . $e->getMessage());
            error_log('Delivery Status History Error Trace: ' . $e->getTraceAsString());
        }
        
        // Tüm kuryelere bildirim gönder - havuza yeni iş düştü
        try {
            $this->notifyCouriersNewDelivery($deliveryId, $data['delivery_district'], $data['delivery_fee']);
        } catch (Exception $e) {
            // Bildirim gönderilemezse devam et, kritik değil
            error_log('Courier Notification Error: ' . $e->getMessage());
        }
        
        return $deliveryId;
    }
    
    /**
     * Havuza yeni iş düştüğünde tüm kuryelere bildirim gönder
     */
    private function notifyCouriersNewDelivery($deliveryId, $district, $fee) {
        $estimatedEarnings = formatMoney($fee * 0.7);
        
        sendPushToRole(
            'courier',
            'Yeni İş Havuzda!',
            $district . ' bölgesine teslimat. Tahmini kazanç: ' . $estimatedEarnings,
            notificationUrl('courier/pool.php')
        );
    }
    
    public function assignCourier($deliveryId, $courierId, $earnings) {
        // Teslim edilmiş kontrolü
        $delivery = $this->findById($deliveryId);
        if ($delivery['status'] === 'delivered') {
            throw new Exception('Teslim edilmiş siparişlerde kurye değiştirilemez');
        }
        
        $this->db->execute(
            "UPDATE deliveries SET courier_id = ?, status = 'assigned', courier_earnings = ? WHERE id = ?",
            [$courierId, $earnings, $deliveryId]
        );
        
        $this->updateStatus($deliveryId, 'assigned', $_SESSION['user_id'], null, false);
        
        // Kurye kazancını güncelle
        $courierModel = new Courier();
        $courierModel->updateEarnings($courierId, $earnings);
        
        // Kurye kazanç kaydı oluştur
        $this->db->insert(
            "INSERT INTO courier_earnings (courier_id, delivery_id, amount) VALUES (?, ?, ?)",
            [$courierId, $deliveryId, $earnings]
        );
        
        // Kuryeye bildirim gönder
        $courier = $courierModel->findById($courierId);
        if ($courier && $courier['user_id']) {
            sendPushToUser(
                $courier['user_id'],
                'Yeni Teslimat Atandı!',
                'Size yeni bir teslimat atandı. Kazanç: ' . formatMoney($earnings),
                notificationUrl('courier/deliveries.php')
            );
        }
    }
    
    public function unassignCourier($deliveryId) {
        $delivery = $this->findById($deliveryId);
        
        // Teslim edilmiş kontrolü
        if ($delivery['status'] === 'delivered') {
            throw new Exception('Teslim edilmiş siparişlerde kurye geri alınamaz');
        }
        
        if ($delivery['courier_id']) {
            // Kurye kazancını geri al
            $courierModel = new Courier();
            $courier = $courierModel->findById($delivery['courier_id']);
            
            if ($courier && $delivery['courier_earnings']) {
                $newTotal = $courier['total_earnings'] - $delivery['courier_earnings'];
                $newPending = $courier['pending_balance'] - $delivery['courier_earnings'];
                
                $this->db->execute(
                    "UPDATE couriers SET total_earnings = ?, pending_balance = ? WHERE id = ?",
                    [$newTotal, $newPending, $delivery['courier_id']]
                );
                
                // Kazanç kaydını sil
                $this->db->execute(
                    "DELETE FROM courier_earnings WHERE delivery_id = ?",
                    [$deliveryId]
                );
            }
        }
        
        $this->db->execute(
            "UPDATE deliveries SET courier_id = NULL, status = 'planned', courier_earnings = NULL WHERE id = ?",
            [$deliveryId]
        );
        
        $this->updateStatus($deliveryId, 'planned', $_SESSION['user_id'], null, false);
    }
    
    public function updateStatus($deliveryId, $status, $updatedBy, $notes = null, $sendNotification = true) {
        // Teslim edilmiş kontrolü - teslim edilmiş siparişlerin durumu değiştirilemez
        $delivery = $this->findById($deliveryId);
        if (!$delivery) {
            throw new Exception('Teslimat bulunamadı');
        }
        if ($delivery['status'] === 'delivered') {
            throw new Exception('Teslim edilmiş siparişlerin durumu değiştirilemez');
        }
        
        // Eğer durum zaten aynıysa sadece geçmişe kaydet
        if ($delivery['status'] === $status) {
            // Durum geçmişine kaydet
            $this->db->insert(
                "INSERT INTO delivery_status_history (delivery_id, status, updated_by, notes) 
                 VALUES (?, ?, ?, ?)",
                [$deliveryId, $status, $updatedBy, $notes]
            );
            
            // Müşteriye bildirim gönder (durum değişikliği)
            if ($sendNotification && $delivery['customer_id']) {
                $this->sendStatusNotification($delivery, $status);
            }
            return;
        }
        
        $this->db->execute(
            "UPDATE deliveries SET status = ?, updated_at = NOW() WHERE id = ?",
            [$status, $deliveryId]
        );
        
        if ($status === 'delivered') {
            $this->db->execute(
                "UPDATE deliveries SET actual_delivery_time = NOW() WHERE id = ?",
                [$deliveryId]
            );
        }
        
        // Durum geçmişine kaydet
        $this->db->insert(
            "INSERT INTO delivery_status_history (delivery_id, status, updated_by, notes) 
             VALUES (?, ?, ?, ?)",
            [$deliveryId, $status, $updatedBy, $notes]
        );
        
        // Müşteriye bildirim gönder (durum değişikliği)
        if ($sendNotification && $delivery['customer_id']) {
            $this->sendStatusNotification($delivery, $status);
        }
    }
    
    /**
     * Durum değişikliğinde müşteriye bildirim gönder
     */
    private function sendStatusNotification($delivery, $status) {
        // Müşterinin user_id'sini al
        $customer = $this->db->fetchOne(
            "SELECT c.*, u.id as user_id FROM customers c 
             JOIN users u ON c.user_id = u.id 
             WHERE c.id = ?",
            [$delivery['customer_id']]
        );
        
        if (!$customer || !$customer['user_id']) {
            return;
        }
        
        $statusMessages = [
            'assigned' => ['Kurye Atandı', 'Teslimatınız için kurye atandı.'],
            'on_way_pickup' => ['Kurye Yolda', 'Kurye gönderici adresine doğru yola çıktı.'],
            'on_way_delivery' => ['Teslimat Yolda', 'Paketiniz size doğru yola çıktı!'],
            'delivered' => ['Teslim Edildi', 'Paketiniz başarıyla teslim edildi.'],
            'cancelled' => ['İptal Edildi', 'Teslimatınız iptal edildi.'],
        ];
        
        if (isset($statusMessages[$status])) {
            sendPushToUser(
                $customer['user_id'],
                $statusMessages[$status][0],
                $statusMessages[$status][1] . ' (Teslimat #' . $delivery['id'] . ')',
                notificationUrl('customer/delivery-detail.php?id=' . $delivery['id'])
            );
        }
    }
    
    public function getStatusHistory($deliveryId) {
        return $this->db->fetchAll(
            "SELECT h.*, u.full_name as updated_by_name 
             FROM delivery_status_history h
             LEFT JOIN users u ON h.updated_by = u.id
             WHERE h.delivery_id = ? 
             ORDER BY h.created_at DESC",
            [$deliveryId]
        );
    }
}
