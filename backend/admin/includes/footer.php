<?php
// admin/includes/footer.php
?>
            </main>
        </div>
    </div>

    <!-- Unified Confirmation Modal for Destructive Actions -->
    <div id="confirmModal" class="fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4 hidden">
        <div class="bg-white rounded-lg border border-[#E4E7EC] max-w-sm w-full p-6 shadow-xl space-y-4">
            <div class="flex items-start gap-3">
                <div class="w-9 h-9 rounded bg-[#FEE2E2] text-[#B91C1C] flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-lg">warning</span>
                </div>
                <div>
                    <h3 id="confirmModalTitle" class="text-sm font-semibold text-slate-800">Konfirmasi Tindakan</h3>
                    <p id="confirmModalMessage" class="text-xs text-slate-600 mt-1 leading-relaxed">Apakah Anda yakin ingin melanjutkan tindakan ini?</p>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#E4E7EC]">
                <button type="button" id="confirmModalCancel" class="px-3.5 py-1.5 rounded border border-[#E4E7EC] hover:bg-slate-50 text-slate-700 text-xs font-semibold">
                    Batal
                </button>
                <button type="button" id="confirmModalSubmit" class="px-3.5 py-1.5 rounded bg-[#B91C1C] hover:bg-[#991B1B] text-white text-xs font-semibold">
                    Ya, Lanjutkan
                </button>
            </div>
        </div>
    </div>

</body>
</html>
