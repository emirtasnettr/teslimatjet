<?php
/**
 * İlçeler sayfası kaldırıldı - Mesafe Ücretleri sayfasına yönlendiriliyor
 */
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

header('Location: ' . url('admin/route-fees.php'));
exit;

$db = Database::getInstance();

// AJAX istekleri için JSON response
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');
    
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'Güvenlik hatası']);
        exit;
    }
    
    if ($_POST['action'] === 'update_fee') {
        $districtId = intval($_POST['district_id']);
        $feeAmount = floatval($_POST['fee_amount']);
        
        // Mevcut ücret var mı kontrol et
        $existing = $db->fetchOne(
            "SELECT id FROM delivery_fees WHERE district_id = ?",
            [$districtId]
        );
        
        if ($existing) {
            $db->execute(
                "UPDATE delivery_fees SET fee_amount = ? WHERE district_id = ?",
                [$feeAmount, $districtId]
            );
        } else {
            $db->insert(
                "INSERT INTO delivery_fees (district_id, fee_amount) VALUES (?, ?)",
                [$districtId, $feeAmount]
            );
        }
        
        echo json_encode(['success' => true, 'message' => 'Ücret güncellendi']);
        exit;
    } elseif ($_POST['action'] === 'toggle_status') {
        $districtId = intval($_POST['district_id']);
        $isActive = intval($_POST['is_active']);
        
        $db->execute(
            "UPDATE districts SET is_active = ? WHERE id = ?",
            [$isActive, $districtId]
        );
        
        // Güncel durumu al
        $district = $db->fetchOne("SELECT * FROM districts WHERE id = ?", [$districtId]);
        
        echo json_encode([
            'success' => true, 
            'message' => 'İlçe durumu güncellendi',
            'is_active' => $district['is_active']
        ]);
        exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'Geçersiz işlem']);
    exit;
}

// Ücret güncelleme ve aktif/pasif durumu (normal form submit için - geriye dönük uyumluluk)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'update_fee') {
            $districtId = intval($_POST['district_id']);
            $feeAmount = floatval($_POST['fee_amount']);
            
            // Mevcut ücret var mı kontrol et
            $existing = $db->fetchOne(
                "SELECT id FROM delivery_fees WHERE district_id = ?",
                [$districtId]
            );
            
            if ($existing) {
                $db->execute(
                    "UPDATE delivery_fees SET fee_amount = ? WHERE district_id = ?",
                    [$feeAmount, $districtId]
                );
            } else {
                $db->insert(
                    "INSERT INTO delivery_fees (district_id, fee_amount) VALUES (?, ?)",
                    [$districtId, $feeAmount]
                );
            }
            
            setFlash('success', 'Ücret güncellendi');
        } elseif ($_POST['action'] === 'toggle_status') {
            $districtId = intval($_POST['district_id']);
            $isActive = intval($_POST['is_active']);
            
            $db->execute(
                "UPDATE districts SET is_active = ? WHERE id = ?",
                [$isActive, $districtId]
            );
            
            setFlash('success', 'İlçe durumu güncellendi');
        }
    }
    // Scroll pozisyonunu korumak için hash ekle
    redirect('admin/districts.php#district-' . ($_POST['district_id'] ?? ''));
}

$districts = $db->fetchAll("SELECT * FROM districts ORDER BY side, name");
$fees = $db->fetchAll("SELECT * FROM delivery_fees");
$feeMap = [];
foreach ($fees as $fee) {
    $feeMap[$fee['district_id']] = $fee['fee_amount'];
}

// Yakaya göre grupla
$europeDistricts = array_filter($districts, fn($d) => ($d['side'] ?? 'european') !== 'asian' && ($d['side'] ?? 'european') !== 'asia');
$asiaDistricts = array_filter($districts, fn($d) => ($d['side'] ?? '') === 'asian' || ($d['side'] ?? '') === 'asia');

$europeActive = count(array_filter($europeDistricts, fn($d) => $d['is_active']));
$asiaActive = count(array_filter($asiaDistricts, fn($d) => $d['is_active']));

$pageTitle = 'İlçe Ücretleri';
require_once dirname(__DIR__) . '/layouts/header.php';
?>
<style>
.district-fee-grid-wrapper { width: 100%; }
.district-fee-grid-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
.district-filters { display: flex; flex-wrap: wrap; gap: 8px; }
.district-filters .btn-group { flex-wrap: wrap; }
.district-filters .btn { border-radius: 8px !important; }
.district-filters .btn.active { background: #1a1a1a; color: white; border-color: #1a1a1a; }
.district-card-item { transition: opacity 0.3s, transform 0.3s; }
.district-card-item.hidden { display: none !important; }
.district-fee-item { transition: transform 0.2s, box-shadow 0.2s; }
.district-fee-item:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1) !important; }
.district-fee-item.inactive { opacity: 0.6; }
.district-fee-item .district-list-fee { color: #1a1a1a; }
</style>
<!-- Page Header -->
<div class="district-page-header">
    <div class="header-content">
        <div class="header-icon">
            <i class="fas fa-map-marked-alt"></i>
        </div>
        <div class="header-text">
            <h2>İstanbul İlçe Bazlı Teslimat Ücretleri</h2>
            <p>Teslimat ücretlerini ilçe bazında yönetin</p>
        </div>
    </div>
    <div class="header-stats">
        <div class="header-stat europe-stat">
            <span class="stat-number"><?= count($europeDistricts) ?></span>
            <span class="stat-text">Avrupa Yakası</span>
        </div>
        <div class="header-stat asia-stat">
            <span class="stat-number"><?= count($asiaDistricts) ?></span>
            <span class="stat-text">Anadolu Yakası</span>
        </div>
        <div class="header-stat active-stat">
            <span class="stat-number"><?= count(array_filter($districts, fn($d) => $d['is_active'])) ?></span>
            <span class="stat-text">Aktif İlçe</span>
        </div>
    </div>
</div>

<!-- İlçe bazlı teslimat ücretleri - 2 sütunlu grid liste -->
<div class="district-fee-grid-wrapper">
    <div class="district-fee-grid-header mb-3">
        <h5 class="mb-0"><i class="fas fa-list me-2"></i>İlçe Bazlı Teslimat Ücretleri</h5>
        <span class="text-muted small"><span id="filter-count"><?= count($districts) ?></span> ilçe gösteriliyor</span>
    </div>
    
    <!-- Filtreler -->
    <div class="district-filters mb-4">
        <div class="btn-group" role="group">
            <button type="button" class="btn btn-outline-secondary filter-btn active" data-filter="all">
                <i class="fas fa-list"></i> Tümü
            </button>
            <button type="button" class="btn btn-outline-success filter-btn" data-filter="active">
                <i class="fas fa-check-circle"></i> Aktifler
            </button>
            <button type="button" class="btn btn-outline-secondary filter-btn" data-filter="inactive">
                <i class="fas fa-pause-circle"></i> Pasifler
            </button>
            <button type="button" class="btn btn-outline-primary filter-btn" data-filter="europe">
                <i class="fas fa-globe-europe"></i> Avrupa Yakası
            </button>
            <button type="button" class="btn btn-outline-info filter-btn" data-filter="asia">
                <i class="fas fa-globe-asia"></i> Anadolu Yakası
            </button>
        </div>
    </div>
    
    <div class="row g-3" id="districts-grid">
        <?php foreach ($districts as $district): 
            $fee = $feeMap[$district['id']] ?? 0;
            $isActive = $district['is_active'];
            $dbSide = $district['side'] ?? 'european';
            $side = ($dbSide === 'asian' || $dbSide === 'asia') ? 'asia' : 'europe';
            $sideLabel = $side === 'asia' ? 'Anadolu' : 'Avrupa';
        ?>
        <div class="col-md-6 district-card-item" 
             data-status="<?= $isActive ? 'active' : 'inactive' ?>"
             data-side="<?= $side ?>">
            <div class="district-fee-item card h-100 <?= $isActive ? '' : 'inactive' ?>" 
                 id="district-<?= $district['id'] ?>"
                 data-district-id="<?= $district['id'] ?>">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div class="flex-grow-1">
                            <h6 class="mb-1 fw-semibold"><?= e($district['name']) ?></h6>
                            <span class="badge bg-secondary small"><?= e($sideLabel) ?></span>
                        </div>
                        <span class="status-badge badge <?= $isActive ? 'bg-success' : 'bg-secondary' ?>" id="badge-<?= $district['id'] ?>">
                            <?= $isActive ? 'Aktif' : 'Pasif' ?>
                        </span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <small class="text-muted d-block">Teslimat Ücreti</small>
                            <span class="district-list-fee fw-bold fs-5" id="fee-display-<?= $district['id'] ?>"><?= formatMoney($fee) ?></span>
                        </div>
                        <div class="district-list-actions d-flex gap-2">
                            <button type="button" 
                                    class="btn btn-sm btn-outline-primary fee-btn <?= !$isActive ? 'disabled' : '' ?>"
                                    data-district-id="<?= $district['id'] ?>"
                                    data-district-name="<?= e($district['name']) ?>"
                                    data-current-fee="<?= $fee ?>"
                                    <?= !$isActive ? 'disabled' : '' ?>
                                    data-bs-toggle="modal" 
                                    data-bs-target="#feeModal"
                                    title="Ücret Düzenle">
                                <i class="fas fa-edit"></i>
                            </button>
                            <button type="button" 
                                    class="btn btn-sm btn-outline-secondary toggle-status-btn <?= $isActive ? 'pause' : 'play' ?>"
                                    data-district-id="<?= $district['id'] ?>"
                                    data-current-status="<?= $isActive ?>"
                                    title="<?= $isActive ? 'Pasif Yap' : 'Aktif Yap' ?>">
                                <i class="fas fa-<?= $isActive ? 'pause' : 'play' ?>"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Ücret Düzenleme Modal -->
<div class="modal fade" id="feeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Ücret Düzenle</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">İlçe</label>
                    <p class="form-control-plaintext" id="modal-district-name"></p>
                </div>
                <div class="mb-3">
                    <label for="modal-fee-amount" class="form-label">Teslimat Ücreti (₺)</label>
                    <div class="input-group">
                        <input type="number" class="form-control" id="modal-fee-amount" 
                               step="0.01" min="0" required>
                        <span class="input-group-text">₺</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                <button type="button" class="btn btn-primary" id="save-fee-btn">
                    <i class="fas fa-save"></i> Kaydet
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let currentDistrictId = null;
    let currentFeeBtn = null;
    let currentFilter = 'all';
    
    // Filtre butonları
    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            currentFilter = this.dataset.filter;
            applyFilter(currentFilter);
        });
    });
    
    // Filtre uygula
    function applyFilter(filter) {
        const items = document.querySelectorAll('.district-card-item');
        let visibleCount = 0;
        
        items.forEach(item => {
            const status = item.dataset.status;
            const side = item.dataset.side;
            let show = false;
            
            if (filter === 'all') {
                show = true;
            } else if (filter === 'active') {
                show = status === 'active';
            } else if (filter === 'inactive') {
                show = status === 'inactive';
            } else if (filter === 'europe') {
                show = side === 'europe';
            } else if (filter === 'asia') {
                show = side === 'asia';
            }
            
            if (show) {
                item.classList.remove('hidden');
                visibleCount++;
            } else {
                item.classList.add('hidden');
            }
        });
        
        document.getElementById('filter-count').textContent = visibleCount;
    }
    
    // Ücret butonuna tıklama - Modal aç
    document.querySelectorAll('.fee-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
            if (this.disabled) {
                e.preventDefault();
                return;
            }
            currentDistrictId = this.dataset.districtId;
            currentFeeBtn = this;
            document.getElementById('modal-district-name').textContent = this.dataset.districtName;
            const currentFee = parseFloat(this.dataset.currentFee) || 0;
            document.getElementById('modal-fee-amount').value = currentFee.toFixed(2);
            document.getElementById('modal-fee-amount').focus();
        });
    });
    
    // Modal kapandığında temizle
    document.getElementById('feeModal').addEventListener('hidden.bs.modal', function() {
        currentDistrictId = null;
        currentFeeBtn = null;
        document.getElementById('modal-fee-amount').value = '';
    });
    
    // Modal'dan kaydet
    document.getElementById('save-fee-btn').addEventListener('click', function() {
        const feeAmount = parseFloat(document.getElementById('modal-fee-amount').value);
        
        if (!feeAmount || feeAmount < 0) {
            alert('Lütfen geçerli bir ücret girin');
            return;
        }
        
        if (!currentDistrictId) return;
        
        const btn = this;
        btn.disabled = true;
        
        const formData = new FormData();
        formData.append('ajax', '1');
        formData.append('csrf_token', '<?= csrf_token() ?>');
        formData.append('action', 'update_fee');
        formData.append('district_id', currentDistrictId);
        formData.append('fee_amount', feeAmount);
        
        fetch('<?= url("admin/districts.php") ?>', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Buton ve fee display güncelle
                if (currentFeeBtn) {
                    currentFeeBtn.dataset.currentFee = feeAmount;
                }
                
                // Fee display güncelle
                const feeDisplay = document.getElementById('fee-display-' + currentDistrictId);
                if (feeDisplay) {
                    // Türkçe format: 1.234,56 ₺
                    const parts = feeAmount.toFixed(2).split('.');
                    const formattedFee = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + parts[1];
                    feeDisplay.textContent = formattedFee + ' ₺';
                }
                
                // Modal'ı kapat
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
    
    // Aktif/Pasif toggle butonları
    document.querySelectorAll('.toggle-status-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const districtId = this.dataset.districtId;
            const currentStatus = parseInt(this.dataset.currentStatus);
            const newStatus = currentStatus ? 0 : 1;
            const btn = this;
            const card = this.closest('.district-fee-item');
            const badge = document.getElementById('badge-' + districtId);
            
            // Butonu disable et
            btn.disabled = true;
            
            const formData = new FormData();
            formData.append('ajax', '1');
            formData.append('csrf_token', '<?= csrf_token() ?>');
            formData.append('action', 'toggle_status');
            formData.append('district_id', districtId);
            formData.append('is_active', newStatus);
            
            fetch('<?= url("admin/districts.php") ?>', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    btn.dataset.currentStatus = newStatus;
                    const card = btn.closest('.district-fee-item');
                    const feeBtn = card ? card.querySelector('.fee-btn') : null;
                    
                    if (newStatus) {
                        btn.className = 'btn btn-sm btn-outline-secondary toggle-status-btn pause';
                        btn.innerHTML = '<i class="fas fa-pause"></i>';
                        btn.title = 'Pasif Yap';
                        badge.textContent = 'Aktif';
                        badge.className = 'status-badge badge bg-success';
                        if (card) card.classList.remove('inactive');
                        if (feeBtn) {
                            feeBtn.disabled = false;
                            feeBtn.classList.remove('disabled');
                        }
                    } else {
                        btn.className = 'btn btn-sm btn-outline-secondary toggle-status-btn play';
                        btn.innerHTML = '<i class="fas fa-play"></i>';
                        btn.title = 'Aktif Yap';
                        badge.textContent = 'Pasif';
                        badge.className = 'status-badge badge bg-secondary';
                        if (card) card.classList.add('inactive');
                        if (feeBtn) {
                            feeBtn.disabled = true;
                            feeBtn.classList.add('disabled');
                        }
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
    
    
    // Sayfa yüklendiğinde hash varsa scroll yap
    if (window.location.hash) {
        const element = document.querySelector(window.location.hash);
        if (element) {
            setTimeout(() => {
                element.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, 100);
        }
    }
});
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
