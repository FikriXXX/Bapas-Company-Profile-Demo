// Perilaku umum panel admin. Tidak memakai atribut on* di HTML agar CSP dapat
// menolak semua skrip inline tanpa nonce.
(function () {
    'use strict';

    var pendingForm = null;
    var byId = function (id) { return document.getElementById(id); };

    // Form dengan data-confirm-message meminta persetujuan sebelum dikirim
    document.addEventListener('submit', function (event) {
        var form = event.target;
        var modal = byId('confirmModal');
        if (!form.hasAttribute('data-confirm-message') || !modal) return;
        event.preventDefault();
        pendingForm = form;
        byId('confirmModalTitle').textContent = form.getAttribute('data-confirm-title') || 'Konfirmasi Tindakan';
        byId('confirmModalMessage').textContent = form.getAttribute('data-confirm-message');
        byId('confirmModalSubmit').className = form.getAttribute('data-confirm-danger') === 'false'
            ? 'px-3.5 py-1.5 rounded bg-[#0A1E42] hover:bg-[#061530] text-white text-xs font-semibold'
            : 'px-3.5 py-1.5 rounded bg-[#B91C1C] hover:bg-[#991B1B] text-white text-xs font-semibold';
        modal.classList.remove('hidden');
    });

    document.addEventListener('click', function (event) {
        var target = event.target.closest ? event.target : event.target.parentElement;
        if (!target) return;
        if (target.closest('#confirmModalCancel')) {
            byId('confirmModal').classList.add('hidden');
            pendingForm = null;
        } else if (target.closest('#confirmModalSubmit')) {
            // submit() tidak memicu event submit lagi
            if (pendingForm) pendingForm.submit();
        } else if (target.closest('[data-dismiss]')) {
            target.closest('[data-dismiss]').parentElement.remove();
        } else if (target.closest('[data-close-window]')) {
            window.close();
        } else if (target.closest('#mobileMenuBtn')) {
            toggleSidebar(true);
        } else if (target.closest('#closeMobileSidebar') || target.closest('#sidebarBackdrop')) {
            toggleSidebar(false);
        }
    });

    // Sidebar mobile/tablet: buka lewat hamburger, tutup lewat X atau backdrop
    function toggleSidebar(open) {
        var sidebar = byId('sidebar');
        var backdrop = byId('sidebarBackdrop');
        if (!sidebar || !backdrop) return;
        sidebar.classList.toggle('-translate-x-full', !open);
        backdrop.classList.toggle('hidden', !open);
    }
})();
