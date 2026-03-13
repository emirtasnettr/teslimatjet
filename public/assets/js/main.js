// Delivery System Main JavaScript

// CSRF Token için form gönderimleri
document.addEventListener('DOMContentLoaded', function() {
    // Tüm formlara CSRF token ekle
    const forms = document.querySelectorAll('form');
    forms.forEach(form => {
        if (!form.querySelector('input[name="csrf_token"]')) {
            const csrfInput = document.createElement('input');
            csrfInput.type = 'hidden';
            csrfInput.name = 'csrf_token';
            csrfInput.value = document.querySelector('meta[name="csrf-token"]')?.content || '';
            form.appendChild(csrfInput);
        }
    });
    
    // Alert otomatik kapanma
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        }, 5000);
    });
    
    // Confirm dialogs
    const confirmLinks = document.querySelectorAll('[data-confirm]');
    confirmLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            if (!confirm(this.dataset.confirm)) {
                e.preventDefault();
            }
        });
    });
});

// Drag and Drop için yardımcı fonksiyonlar
function initSortable(containerId, options = {}) {
    const container = document.getElementById(containerId);
    if (!container) return null;
    
    return new Sortable(container, {
        group: 'deliveries',
        animation: 150,
        ghostClass: 'dragging',
        ...options
    });
}

// AJAX helper
async function fetchData(url, options = {}) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    
    const defaultOptions = {
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfToken
        }
    };
    
    const response = await fetch(url, { ...defaultOptions, ...options });
    return response.json();
}
