<?php
// Config dosyasını yükle (eğer yüklenmemişse)
if (!defined('ROOT_PATH')) {
    require_once dirname(__DIR__) . '/../../config/config.php';
}

RoleMiddleware::customer();

$customerModel = new Customer();
$customer = $customerModel->findByUserId($_SESSION['user_id']);
$db = Database::getInstance();

// Adres ekleme/güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        setFlash('error', 'Güvenlik hatası');
    } else {
        if ($_POST['action'] === 'add_address') {
            // Varsayılan adres varsa diğerlerini kaldır
            if (!empty($_POST['is_default'])) {
                $db->execute(
                    "UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?",
                    [$customer['id']]
                );
            }
            
            $db->insert(
                "INSERT INTO customer_addresses 
                 (customer_id, title, address_line1, address_line2, district, city, postal_code, 
                  contact_name, contact_phone, is_default) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $customer['id'],
                    $_POST['title'],
                    $_POST['address_line1'],
                    $_POST['address_line2'] ?? null,
                    $_POST['district'],
                    'İstanbul',
                    $_POST['postal_code'] ?? null,
                    $_POST['contact_name'],
                    $_POST['contact_phone'],
                    !empty($_POST['is_default']) ? 1 : 0
                ]
            );
            
            setFlash('success', 'Adres eklendi');
        } elseif ($_POST['action'] === 'delete_address') {
            $addressId = intval($_POST['address_id']);
            $db->execute(
                "DELETE FROM customer_addresses WHERE id = ? AND customer_id = ?",
                [$addressId, $customer['id']]
            );
            setFlash('success', 'Adres silindi');
        } elseif ($_POST['action'] === 'set_default') {
            $addressId = intval($_POST['address_id']);
            $db->execute("UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?", [$customer['id']]);
            $db->execute("UPDATE customer_addresses SET is_default = 1 WHERE id = ? AND customer_id = ?", [$addressId, $customer['id']]);
            setFlash('success', 'Varsayılan adres güncellendi');
        }
    }
    redirect('customer/addresses.php');
}

$addresses = $db->fetchAll(
    "SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, created_at DESC",
    [$customer['id']]
);

$districts = $db->fetchAll("SELECT * FROM districts ORDER BY name");

$pageTitle = 'Adreslerim';
require_once dirname(__DIR__) . '/layouts/header.php';
?>

<!-- Page Header -->
<div class="customer-dashboard-header">
    <div class="dashboard-welcome">
        <div class="welcome-icon">
            <i class="fas fa-map-marker-alt"></i>
        </div>
        <div class="welcome-text">
            <h1>Adreslerim</h1>
            <p>Kayıtlı adreslerinizi yönetin ve yeni adres ekleyin</p>
        </div>
    </div>
    <div class="dashboard-actions">
        <button class="btn-new-delivery" data-bs-toggle="modal" data-bs-target="#addAddressModal">
            <i class="fas fa-plus"></i>
            <span>Yeni Adres</span>
        </button>
    </div>
</div>

<!-- Addresses Section -->
<div class="addresses-section">
    <?php if (empty($addresses)): ?>
        <div class="empty-addresses">
            <div class="empty-icon">
                <i class="fas fa-map-marked-alt"></i>
            </div>
            <h3>Henüz adresiniz yok</h3>
            <p>Teslimat için adres ekleyerek başlayın</p>
            <button class="btn-create-first" data-bs-toggle="modal" data-bs-target="#addAddressModal">
                <i class="fas fa-plus"></i> İlk Adresi Ekle
            </button>
        </div>
    <?php else: ?>
        <div class="addresses-grid">
            <?php foreach ($addresses as $address): ?>
                <div class="address-card-item <?= $address['is_default'] ? 'is-default' : '' ?>">
                    <div class="address-card-header">
                        <div class="address-title-icon <?= $address['is_default'] ? 'default-icon' : '' ?>">
                            <i class="fas fa-<?= $address['is_default'] ? 'star' : 'map-marker-alt' ?>"></i>
                        </div>
                        <div class="address-title-wrap">
                            <h3><?= e($address['title']) ?></h3>
                            <?php if ($address['is_default']): ?>
                                <span class="default-badge"><i class="fas fa-check-circle"></i> Varsayılan Adres</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="address-card-body">
                        <div class="address-info-row">
                            <i class="fas fa-home"></i>
                            <span><?= e($address['address_line1']) ?></span>
                        </div>
                        <?php if ($address['address_line2']): ?>
                        <div class="address-info-row">
                            <i class="fas fa-building"></i>
                            <span><?= e($address['address_line2']) ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="address-info-row">
                            <i class="fas fa-city"></i>
                            <span><?= e($address['district']) ?> / <?= e($address['city']) ?></span>
                        </div>
                        <?php if ($address['postal_code']): ?>
                        <div class="address-info-row">
                            <i class="fas fa-mail-bulk"></i>
                            <span><?= e($address['postal_code']) ?></span>
                        </div>
                        <?php endif; ?>
                        
                        <div class="address-contact">
                            <div class="contact-row">
                                <i class="fas fa-user"></i>
                                <span><?= e($address['contact_name']) ?></span>
                            </div>
                            <div class="contact-row">
                                <i class="fas fa-phone"></i>
                                <span><?= e($address['contact_phone']) ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="address-card-actions">
                        <?php if (!$address['is_default']): ?>
                        <button class="action-btn-address default-btn" onclick="setDefault(<?= $address['id'] ?>)">
                            <i class="fas fa-star"></i> Varsayılan Yap
                        </button>
                        <?php endif; ?>
                        <button class="action-btn-address delete-btn" onclick="deleteAddress(<?= $address['id'] ?>)">
                            <i class="fas fa-trash"></i> Sil
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Adres Ekleme Modal -->
<div class="modal fade" id="addAddressModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content address-modal-content">
            <div class="modal-header address-modal-header">
                <div class="modal-header-icon">
                    <i class="fas fa-map-marker-alt"></i>
                </div>
                <h5 class="modal-title">Yeni Adres Ekle</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="add_address">
                <div class="modal-body address-modal-body">
                    <div class="form-floating-group">
                        <div class="mb-4">
                            <label class="form-label-custom">
                                <i class="fas fa-tag"></i> Adres Başlığı
                            </label>
                            <input type="text" class="form-control form-control-lg" name="title" 
                                   placeholder="Örn: Ev, İş, Şube" required>
                        </div>
                        
                        <div class="mb-4">
                            <label class="form-label-custom">
                                <i class="fas fa-home"></i> Adres
                            </label>
                            <input type="text" class="form-control form-control-lg" name="address_line1" 
                                   placeholder="Mahalle, sokak, bina no" required>
                        </div>
                        
                        <div class="mb-4">
                            <label class="form-label-custom">
                                <i class="fas fa-building"></i> Adres Detay (Opsiyonel)
                            </label>
                            <input type="text" class="form-control" name="address_line2" 
                                   placeholder="Kat, daire no, vb.">
                        </div>
                        
                        <div class="row mb-4">
                            <div class="col-8">
                                <label class="form-label-custom">
                                    <i class="fas fa-city"></i> İlçe
                                </label>
                                <div class="district-search-wrapper">
                                    <div class="district-search-input-wrapper">
                                        <i class="fas fa-search district-search-icon"></i>
                                        <input type="text" class="form-control form-control-lg district-search-input" 
                                               id="district_search" placeholder="İlçe ara..." autocomplete="off">
                                        <input type="hidden" name="district" id="district_hidden" required>
                                    </div>
                                    <div class="district-dropdown" id="district_dropdown" style="display: none;">
                                        <div class="district-dropdown-list" id="district_dropdown_list"></div>
                                    </div>
                                    <select class="form-select form-select-lg district-select" id="district_select" style="display: none;">
                                        <option value="">İlçe seçiniz...</option>
                                        <?php foreach ($districts as $district): ?>
                                            <option value="<?= e($district['name']) ?>" data-search="<?= mb_strtolower(e($district['name'])) ?>"><?= e($district['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-4">
                                <label class="form-label-custom">
                                    <i class="fas fa-mail-bulk"></i> Posta Kodu
                                </label>
                                <input type="text" class="form-control form-control-lg" name="postal_code" 
                                       placeholder="34000">
                            </div>
                        </div>
                        
                        <div class="row mb-4">
                            <div class="col-6">
                                <label class="form-label-custom">
                                    <i class="fas fa-user"></i> İletişim Kişisi
                                </label>
                                <input type="text" class="form-control form-control-lg" name="contact_name" 
                                       placeholder="Ad Soyad" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label-custom">
                                    <i class="fas fa-phone"></i> Telefon
                                </label>
                                <input type="text" class="form-control form-control-lg" name="contact_phone" 
                                       placeholder="05XX XXX XX XX" required>
                            </div>
                        </div>
                        
                        <div class="default-checkbox">
                            <label class="custom-checkbox">
                                <input type="checkbox" name="is_default" value="1">
                                <span class="checkmark"></span>
                                <span class="checkbox-text">
                                    <i class="fas fa-star"></i> Varsayılan adres olarak ayarla
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer address-modal-footer">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn-modal-save">
                        <i class="fas fa-check"></i> Adresi Kaydet
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function deleteAddress(addressId) {
    if (!confirm('Bu adresi silmek istediğinize emin misiniz?')) {
        return;
    }
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="delete_address">
        <input type="hidden" name="address_id" value="${addressId}">
    `;
    document.body.appendChild(form);
    form.submit();
}

function setDefault(addressId) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="set_default">
        <input type="hidden" name="address_id" value="${addressId}">
    `;
    document.body.appendChild(form);
    form.submit();
}

// İlçe arama özelliği
document.addEventListener('DOMContentLoaded', function() {
    const districtSearch = document.getElementById('district_search');
    const districtSelect = document.getElementById('district_select');
    const districtHidden = document.getElementById('district_hidden');
    const districtDropdown = document.getElementById('district_dropdown');
    const districtDropdownList = document.getElementById('district_dropdown_list');
    
    if (districtSearch && districtSelect && districtHidden && districtDropdown && districtDropdownList) {
        let selectedDistrict = '';
        
        // Dropdown listesini oluştur
        function buildDropdownList(searchTerm = '') {
            const options = districtSelect.querySelectorAll('option');
            const filteredOptions = [];
            
            options.forEach(option => {
                if (option.value === '') return;
                
                const searchText = option.getAttribute('data-search') || option.textContent.toLowerCase();
                if (!searchTerm || searchText.includes(searchTerm.toLowerCase())) {
                    filteredOptions.push({
                        value: option.value,
                        text: option.textContent
                    });
                }
            });
            
            if (filteredOptions.length === 0) {
                districtDropdownList.innerHTML = '<div class="district-dropdown-item no-results">Sonuç bulunamadı</div>';
            } else {
                districtDropdownList.innerHTML = filteredOptions.map(opt => 
                    `<div class="district-dropdown-item ${selectedDistrict === opt.value ? 'selected' : ''}" 
                          data-value="${opt.value}">${opt.text}</div>`
                ).join('');
            }
            
            // Dropdown item'lara tıklama eventi ekle
            districtDropdownList.querySelectorAll('.district-dropdown-item').forEach(item => {
                if (!item.classList.contains('no-results')) {
                    item.addEventListener('click', function() {
                        const value = this.getAttribute('data-value');
                        selectedDistrict = value;
                        districtHidden.value = value;
                        districtSearch.value = this.textContent;
                        districtDropdown.style.display = 'none';
                        
                        // Seçili item'ı işaretle
                        districtDropdownList.querySelectorAll('.district-dropdown-item').forEach(i => {
                            i.classList.remove('selected');
                        });
                        this.classList.add('selected');
                    });
                }
            });
        }
        
        // İlk dropdown listesini oluştur
        buildDropdownList();
        
        // Arama input'una yazıldığında filtrele
        districtSearch.addEventListener('input', function() {
            const searchTerm = this.value.trim();
            buildDropdownList(searchTerm);
            
            if (searchTerm) {
                districtDropdown.style.display = 'block';
            } else {
                districtDropdown.style.display = 'none';
                // Eğer arama temizlendiyse seçimi de temizle
                if (!selectedDistrict) {
                    districtHidden.value = '';
                }
            }
        });
        
        // Arama input'una odaklanınca dropdown'ı göster
        districtSearch.addEventListener('focus', function() {
            const searchTerm = this.value.trim();
            if (searchTerm) {
                buildDropdownList(searchTerm);
            } else {
                buildDropdownList();
            }
            districtDropdown.style.display = 'block';
        });
        
        // Arama input'una tıklandığında dropdown'ı göster
        districtSearch.addEventListener('click', function(e) {
            e.stopPropagation();
            const searchTerm = this.value.trim();
            if (searchTerm) {
                buildDropdownList(searchTerm);
            } else {
                buildDropdownList();
            }
            districtDropdown.style.display = 'block';
        });
        
        // Dışarı tıklandığında dropdown'ı kapat
        document.addEventListener('click', function(e) {
            const wrapper = document.querySelector('.district-search-wrapper');
            if (wrapper && !wrapper.contains(e.target)) {
                districtDropdown.style.display = 'none';
            }
        });
        
        // Arama input'una seçili değeri göster
        if (selectedDistrict) {
            const selectedOption = districtSelect.querySelector(`option[value="${selectedDistrict}"]`);
            if (selectedOption) {
                districtSearch.value = selectedOption.textContent;
            }
        }
    }
});
</script>

<style>
.district-search-wrapper {
    position: relative;
}

.district-search-input-wrapper {
    position: relative;
}

.district-search-icon {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #6c757d;
    pointer-events: none;
    z-index: 1;
}

.district-search-input {
    padding-left: 40px !important;
    border-radius: 8px;
}

.district-dropdown {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    background: #fff;
    border: 1px solid #dee2e6;
    border-radius: 8px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    z-index: 1000;
    margin-top: 4px;
    max-height: 300px;
    overflow-y: auto;
}

.district-dropdown-list {
    padding: 4px 0;
}

.district-dropdown-item {
    padding: 10px 15px;
    cursor: pointer;
    transition: background-color 0.2s;
    border-bottom: 1px solid #f0f0f0;
}

.district-dropdown-item:last-child {
    border-bottom: none;
}

.district-dropdown-item:hover {
    background-color: #f8f9fa;
}

.district-dropdown-item.selected {
    background-color: #e7f3ff;
    color: #0066cc;
    font-weight: 500;
}

.district-dropdown-item.no-results {
    color: #6c757d;
    font-style: italic;
    cursor: default;
}

.district-dropdown-item.no-results:hover {
    background-color: transparent;
}

/* Scrollbar styling */
.district-dropdown::-webkit-scrollbar {
    width: 8px;
}

.district-dropdown::-webkit-scrollbar-track {
    background: #f1f1f1;
    border-radius: 4px;
}

.district-dropdown::-webkit-scrollbar-thumb {
    background: #888;
    border-radius: 4px;
}

.district-dropdown::-webkit-scrollbar-thumb:hover {
    background: #555;
}
</style>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
