<?php
declare(strict_types=1);
?>
  </div>
</main>
</div>

<!-- Modal Konfirmasi Hapus Universal -->
<div id="confirm-delete-modal" class="fixed inset-0 z-50 bg-inverse-surface/60 backdrop-blur-sm hidden items-center justify-center p-space-md">
  <div class="bg-surface-container-lowest rounded-xl max-w-md w-full p-space-lg shadow-xl flex flex-col gap-space-md">
    <div class="flex items-start gap-space-md">
      <div class="w-10 h-10 rounded-lg bg-error-container text-on-error-container flex items-center justify-center shrink-0">
        <span class="material-symbols-outlined text-[22px]">delete_forever</span>
      </div>
      <div class="flex flex-col">
        <h4 class="font-headline-sm text-headline-sm font-bold text-on-surface" id="confirm-delete-title">Konfirmasi Hapus Data</h4>
        <p class="font-body-md text-xs text-on-surface-variant mt-1" id="confirm-delete-desc">Apakah Anda yakin ingin menghapus data ini? Tindakan ini tidak dapat dibatalkan.</p>
      </div>
    </div>
    <form id="confirm-delete-form" method="post" action="">
      <?= csrf_field() ?>
      <input type="hidden" name="action" id="confirm-delete-action" value="delete" />
      <input type="hidden" name="id" id="confirm-delete-id" value="" />
      <div class="flex items-center justify-end gap-space-sm pt-space-xs">
        <button type="button" onclick="closeDeleteModal()" class="h-10 px-space-md bg-surface-container hover:bg-surface-container-high text-on-surface rounded-lg font-body-md-medium text-xs transition-colors">
          Batal
        </button>
        <button type="submit" class="h-10 px-space-md bg-error hover:bg-on-error-container text-on-error rounded-lg font-body-md-medium text-xs flex items-center gap-1 shadow-sm transition-colors">
          <span class="material-symbols-outlined text-[16px]">delete</span>
          <span>Ya, Hapus Permanen</span>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Toast Notification Container -->
<div id="toast" class="fixed bottom-6 right-6 z-50 bg-inverse-surface text-inverse-on-surface px-space-lg py-space-md rounded-xl shadow-xl flex items-center gap-space-md transform translate-y-24 opacity-0 transition-all duration-300 pointer-events-none">
  <span class="material-symbols-outlined text-primary-fixed text-[22px]" id="toast-icon">check_circle</span>
  <div class="flex flex-col">
    <span class="font-headline-sm font-bold text-xs" id="toast-title">Berhasil</span>
    <span class="font-body-md text-[11px] text-surface-dim" id="toast-desc">Operasi selesai diproses.</span>
  </div>
</div>

<script src="assets/js/app.js"></script>
</body>
</html>
