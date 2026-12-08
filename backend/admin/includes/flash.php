<?php
// admin/includes/flash.php

require_once __DIR__ . '/../../config/security.php';
startSecureSession();

function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = [
        'type' => $type, // success, error, warning, info
        'message' => $message
    ];
}

function getFlash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function renderFlash(): void {
    $flash = getFlash();
    if ($flash) {
        $type = $flash['type'];
        $message = htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8');

        $classes = match ($type) {
            'success' => 'bg-[#DCFCE7] border-[#BBF7D0] text-[#15803D]',
            'error'   => 'bg-[#FEE2E2] border-[#FECACA] text-[#B91C1C]',
            'warning' => 'bg-[#FEF3C7] border-[#FDE68A] text-[#92400E]',
            default   => 'bg-slate-50 border-[#E4E7EC] text-slate-700',
        };

        $icon = match ($type) {
            'success' => 'check_circle',
            'error'   => 'error',
            'warning' => 'warning',
            default   => 'info',
        };

        echo "
        <div class='mb-6 px-4 py-3 rounded-lg border $classes text-xs font-semibold flex items-center justify-between shadow-xs animate-fade-in'>
            <div class='flex items-center gap-2.5'>
                <span class='material-symbols-outlined text-base'>$icon</span>
                <span>$message</span>
            </div>
            <button type='button' data-dismiss class='opacity-70 hover:opacity-100 transition-opacity p-0.5'>
                <span class='material-symbols-outlined text-base'>close</span>
            </button>
        </div>";
    }
}
