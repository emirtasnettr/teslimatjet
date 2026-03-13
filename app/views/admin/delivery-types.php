<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::adminOrOperation();

$db = Database::getInstance();

// AJAX istekleri için JSON response
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'Güvenlik hatası']);
        exit;
    }
    
    if ($_POST['action'] === 'update_fee') {
        $typeId = intval($_POST['type_id']);
        $extraFee = floatval($_POST['extra_fee']);
        
        $db->execute(
            "UPDATE delivery_types SET extra_fee = ? WHERE id = ?",
            [$extraFee, $typeId]
        );
        
        echo json_encode(['success' => true, 'message' => 'Ücret güncellendi']);
        exit;
    } elseif ($_POST['action'] === 'update_estimated_minutes') {
        $typeId = intval($_POST['type_id']);
        $estimatedMinutes = max(1, min(9999, intval($_POST['estimated_minutes'])));
        
        $db->execute(
            "UPDATE delivery_types SET estimated_minutes = ? WHERE id = ?",
            [$estimatedMinutes, $typeId]
        );
        
        echo json_encode(['success' => true, 'message' => 'Tahmini süre güncellendi']);
        exit;
    } elseif ($_POST['action'] === 'toggle_status') {
        $typeId = intval($_POST['type_id']);
        $isActive = intval($_POST['is_active']);
        
        $db->execute(
            "UPDATE delivery_types SET is_active = ? WHERE id = ?",
            [$isActive, $typeId]
        );
        
        echo json_encode(['success' => true, 'message' => 'Durum güncellendi']);
        exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'Geçersiz işlem']);
    exit;
}

$deliveryTypes = $db->fetchAll("SELECT * FROM delivery_types ORDER BY sort_order");

$pageTitle = 'Teslimat Tipleri';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Page Header -->
<div class="delivery-types-header">
    <div class="header-content">
        <div class="header-icon">
            <i class="fas fa-shipping-fast"></i>
        </div>
        <div class="header-text">
            <h2>Teslimat Tipleri</h2>
            <p>Teslimat hızlarını ve ek ücretleri yönetin</p>
        </div>
    </div>
    <div class="header-stats">
        <div class="header-stat">
            <span class="stat-number"><?= count($deliveryTypes) ?></span>
            <span class="stat-text">Toplam Tür</span>
        </div>
        <div class="header-stat active-stat">
            <span class="stat-number"><?= count(array_filter($deliveryTypes, fn($t) => $t['is_active'])) ?></span>
            <span class="stat-text">Aktif</span>
        </div>
    </div>
</div>

<!-- Delivery Types Cards -->
<div class="delivery-types-grid">
    <?php foreach ($deliveryTypes as $type): ?>
        <div class="delivery-type-card <?= $type['is_active'] ? '' : 'inactive' ?>" 
             data-type-id="<?= $type['id'] ?>"
             style="--type-color: <?= $type['color'] ?>">
            
            <!-- Card Header -->
            <div class="type-card-header">
                <div class="type-icon" style="background: <?= $type['color'] ?>20; color: <?= $type['color'] ?>">
                    <i class="<?= $type['icon'] ?>"></i>
                </div>
                <div class="type-status">
                    <span class="status-indicator <?= $type['is_active'] ? 'active' : '' ?>"></span>
                    <span class="status-text" id="status-<?= $type['id'] ?>"><?= $type['is_active'] ? 'Aktif' : 'Pasif' ?></span>
                </div>
            </div>
            
            <!-- Card Body -->
            <div class="type-card-body">
                <h3 class="type-name"><?= e($type['name']) ?></h3>
                <p class="type-description"><?= e($type['description']) ?></p>
                
                <div class="type-details">
                    <div class="detail-item time-item">
                        <div class="detail-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="detail-info">
                            <span class="detail-label">Tahmini Süre</span>
                            <span class="detail-value time-value" id="time-<?= $type['id'] ?>"><?= $type['estimated_minutes'] ?> dakika</span>
                        </div>
                        <button type="button" 
                                class="type-action-btn edit-time-btn"
                                data-type-id="<?= $type['id'] ?>"
                                data-type-name="<?= e($type['name']) ?>"
                                data-current-minutes="<?= (int) $type['estimated_minutes'] ?>"
                                data-bs-toggle="modal" 
                                data-bs-target="#timeModal"
                                title="Tahmini süreyi düzenle">
                            <i class="fas fa-edit"></i>
                        </button>
                    </div>
                    
                    <div class="detail-item fee-item">
                        <div class="detail-icon">
                            <span class="lira-symbol">₺</span>
                        </div>
                        <div class="detail-info">
                            <span class="detail-label">Ek Ücret</span>
                            <span class="detail-value fee-value" id="fee-<?= $type['id'] ?>">
                                <?php if ($type['slug'] === 'standard'): ?>
                                    <span class="no-fee">İlçe ücreti geçerli</span>
                                <?php else: ?>
                                    +<?= formatMoney($type['extra_fee']) ?>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Card Footer -->
            <div class="type-card-footer">
                <?php if ($type['slug'] !== 'standard'): ?>
                    <button type="button" 
                            class="type-action-btn edit-btn"
                            data-type-id="<?= $type['id'] ?>"
                            data-type-name="<?= e($type['name']) ?>"
                            data-current-fee="<?= $type['extra_fee'] ?>"
                            data-bs-toggle="modal" 
                            data-bs-target="#feeModal">
                        <i class="fas fa-edit"></i>
                        <span>Ücret Düzenle</span>
                    </button>
                <?php else: ?>
                    <div class="standard-note">
                        <i class="fas fa-info-circle"></i>
                        <span>Standart teslimat için ilçe bazlı ücret uygulanır</span>
                    </div>
                <?php endif; ?>
                
                <button type="button" 
                        class="type-action-btn toggle-btn <?= $type['is_active'] ? 'pause' : 'play' ?>"
                        data-type-id="<?= $type['id'] ?>"
                        data-current-status="<?= $type['is_active'] ?>"
                        title="<?= $type['is_active'] ? 'Pasif Yap' : 'Aktif Yap' ?>">
                    <i class="fas fa-<?= $type['is_active'] ? 'pause' : 'play' ?>"></i>
                </button>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Info Card -->
<div class="info-card">
    <div class="info-icon">
        <i class="fas fa-lightbulb"></i>
    </div>
    <div class="info-content">
        <h5>Nasıl Çalışır?</h5>
        <ul>
            <li><strong>Standart Teslimat:</strong> Sadece ilçe bazlı teslimat ücreti alınır. Ek ücret yoktur.</li>
            <li><strong>Express Teslimat:</strong> İlçe ücreti + belirlenen ek ücret müşteriden tahsil edilir.</li>
            <li><strong>V.I.P Teslimat:</strong> En hızlı teslimat seçeneği. İlçe ücreti + belirlenen ek ücret uygulanır.</li>
        </ul>
    </div>
</div>

<!-- Ücret Düzenleme Modal -->
<div class="modal fade" id="feeModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-edit me-2"></i>Ek Ücret Düzenle
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Teslimat Tipi</label>
                    <p class="form-control-static fw-bold" id="modal-type-name"></p>
                </div>
                <div class="mb-3">
                    <label for="modal-extra-fee" class="form-label">Ek Ücret (₺)</label>
                    <div class="input-group">
                        <span class="input-group-text">+</span>
                        <input type="number" class="form-control form-control-lg" id="modal-extra-fee" 
                               step="0.01" min="0" required placeholder="0.00">
                        <span class="input-group-text">₺</span>
                    </div>
                    <small class="text-muted">Bu ücret, ilçe bazlı teslimat ücretine ek olarak tahsil edilecektir.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                <button type="button" class="btn btn-primary" id="save-fee-btn">
                    <i class="fas fa-save me-1"></i> Kaydet
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Tahmini Süre Düzenleme Modal -->
<div class="modal fade" id="timeModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-clock me-2"></i>Tahmini Süre Düzenle
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Teslimat Tipi</label>
                    <p class="form-control-static fw-bold" id="modal-time-type-name"></p>
                </div>
                <div class="mb-3">
                    <label for="modal-estimated-minutes" class="form-label">Tahmini Süre (dakika)</label>
                    <input type="number" class="form-control form-control-lg" id="modal-estimated-minutes" 
                           min="1" max="9999" required placeholder="60">
                    <small class="text-muted">Müşteri ve kurye panellerinde bu süre gösterilir (örn. ~180 dk).</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                <button type="button" class="btn btn-primary" id="save-time-btn">
                    <i class="fas fa-save me-1"></i> Kaydet
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let currentFeeTypeId = null;
    let currentTimeTypeId = null;
    
    // Ücret düzenleme modal
    document.querySelectorAll('.edit-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            currentFeeTypeId = this.dataset.typeId;
            document.getElementById('modal-type-name').textContent = this.dataset.typeName;
            document.getElementById('modal-extra-fee').value = parseFloat(this.dataset.currentFee).toFixed(2);
        });
    });
    
    // Tahmini süre düzenleme modal
    document.querySelectorAll('.edit-time-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            currentTimeTypeId = this.dataset.typeId;
            document.getElementById('modal-time-type-name').textContent = this.dataset.typeName;
            document.getElementById('modal-estimated-minutes').value = parseInt(this.dataset.currentMinutes, 10) || 60;
        });
    });
    
    // Tahmini süre kaydet
    document.getElementById('save-time-btn').addEventListener('click', function() {
        const estimatedMinutes = parseInt(document.getElementById('modal-estimated-minutes').value, 10) || 60;
        if (estimatedMinutes < 1 || estimatedMinutes > 9999) {
            alert('Tahmini süre 1–9999 dakika arasında olmalıdır');
            return;
        }
        const typeId = currentTimeTypeId;
        const btn = this;
        btn.disabled = true;
        const formData = new FormData();
        formData.append('ajax', '1');
        formData.append('csrf_token', '<?= csrf_token() ?>');
        formData.append('action', 'update_estimated_minutes');
        formData.append('type_id', typeId);
        formData.append('estimated_minutes', estimatedMinutes);
        fetch('<?= url("admin/delivery-types.php") ?>', { method: 'POST', body: formData })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const timeEl = document.getElementById('time-' + typeId);
                    if (timeEl) timeEl.textContent = estimatedMinutes + ' dakika';
                    const editTimeBtn = document.querySelector('.edit-time-btn[data-type-id="' + typeId + '"]');
                    if (editTimeBtn) editTimeBtn.dataset.currentMinutes = estimatedMinutes;
                    bootstrap.Modal.getInstance(document.getElementById('timeModal')).hide();
                } else {
                    alert(data.message || 'Bir hata oluştu');
                }
                btn.disabled = false;
            })
            .catch(err => { console.error(err); alert('Bir hata oluştu'); btn.disabled = false; });
    });
    
    // Ücret kaydet
    document.getElementById('save-fee-btn').addEventListener('click', function() {
        const extraFee = parseFloat(document.getElementById('modal-extra-fee').value) || 0;
        
        if (extraFee < 0) {
            alert('Ücret 0 veya daha büyük olmalıdır');
            return;
        }
        
        const typeId = currentFeeTypeId;
        const btn = this;
        btn.disabled = true;
        
        const formData = new FormData();
        formData.append('ajax', '1');
        formData.append('csrf_token', '<?= csrf_token() ?>');
        formData.append('action', 'update_fee');
        formData.append('type_id', typeId);
        formData.append('extra_fee', extraFee);
        
        fetch('<?= url("admin/delivery-types.php") ?>', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Fee display güncelle
                const feeEl = document.getElementById('fee-' + typeId);
                if (feeEl) {
                    const parts = extraFee.toFixed(2).split('.');
                    const formattedFee = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + parts[1];
                    feeEl.textContent = '+' + formattedFee + ' ₺';
                }
                
                // Butondaki data attribute güncelle
                const editBtn = document.querySelector(`.edit-btn[data-type-id="${typeId}"]`);
                if (editBtn) {
                    editBtn.dataset.currentFee = extraFee;
                }
                
                // Modal kapat
                const modal = bootstrap.Modal.getInstance(document.getElementById('feeModal'));
                modal.hide();
            } else {
                alert(data.message || 'Bir hata oluştu');
            }
            btn.disabled = false;
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Bir hata oluştu');
            btn.disabled = false;
        });
    });
    
    // Aktif/Pasif toggle
    document.querySelectorAll('.toggle-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const typeId = this.dataset.typeId;
            const currentStatus = parseInt(this.dataset.currentStatus);
            const newStatus = currentStatus ? 0 : 1;
            const btn = this;
            const card = this.closest('.delivery-type-card');
            const statusText = document.getElementById('status-' + typeId);
            const statusIndicator = card.querySelector('.status-indicator');
            
            btn.disabled = true;
            
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('csrf_token', '<?= csrf_token() ?>');
            formData.append('action', 'toggle_status');
            formData.append('type_id', typeId);
            formData.append('is_active', newStatus);
            
            fetch('<?= url("admin/delivery-types.php") ?>', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    btn.dataset.currentStatus = newStatus;
                    
                    if (newStatus) {
                        btn.className = 'type-action-btn toggle-btn pause';
                        btn.innerHTML = '<i class="fas fa-pause"></i>';
                        btn.title = 'Pasif Yap';
                        statusText.textContent = 'Aktif';
                        statusIndicator.classList.add('active');
                        card.classList.remove('inactive');
                    } else {
                        btn.className = 'type-action-btn toggle-btn play';
                        btn.innerHTML = '<i class="fas fa-play"></i>';
                        btn.title = 'Aktif Yap';
                        statusText.textContent = 'Pasif';
                        statusIndicator.classList.remove('active');
                        card.classList.add('inactive');
                    }
                } else {
                    alert(data.message || 'Bir hata oluştu');
                }
                btn.disabled = false;
            })
            .catch(error => {
                console.error('Error:', error);
                btn.disabled = false;
            });
        });
    });
});
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
