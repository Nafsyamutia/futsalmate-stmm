// Utilitas global UI FutsalMate STMM

function toggleSidebar(open) {
  const sidebar = document.getElementById('app-sidebar');
  const backdrop = document.getElementById('sidebar-backdrop');
  if (!sidebar || !backdrop) return;
  if (open) {
    sidebar.classList.remove('-translate-x-full');
    backdrop.classList.remove('hidden');
  } else {
    sidebar.classList.add('-translate-x-full');
    backdrop.classList.add('hidden');
  }
}

function showToast(title, desc, icon = 'check_circle') {
  const toast = document.getElementById('toast');
  const toastTitle = document.getElementById('toast-title');
  const toastDesc = document.getElementById('toast-desc');
  const toastIcon = document.getElementById('toast-icon');
  if (!toast) return;

  if (toastTitle) toastTitle.textContent = title;
  if (toastDesc) toastDesc.textContent = desc;
  if (toastIcon) toastIcon.textContent = icon;

  toast.classList.remove('translate-y-24', 'opacity-0');
  toast.classList.add('translate-y-0', 'opacity-100');

  clearTimeout(window.__toastTimer);
  window.__toastTimer = setTimeout(() => {
    toast.classList.add('translate-y-24', 'opacity-0');
    toast.classList.remove('translate-y-0', 'opacity-100');
  }, 3500);
}

function openModalById(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.remove('hidden');
  el.classList.add('flex');
}

function closeModalById(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.add('hidden');
  el.classList.remove('flex');
}

function openDeleteModal({ actionUrl, id, actionName = 'delete', title = 'Konfirmasi Hapus Data', desc = 'Apakah Anda yakin ingin menghapus data ini?' }) {
  const form = document.getElementById('confirm-delete-form');
  const idInput = document.getElementById('confirm-delete-id');
  const actionInput = document.getElementById('confirm-delete-action');
  const titleEl = document.getElementById('confirm-delete-title');
  const descEl = document.getElementById('confirm-delete-desc');

  if (!form || !idInput) return;
  form.action = actionUrl;
  idInput.value = id;
  if (actionInput) actionInput.value = actionName;
  if (titleEl) titleEl.textContent = title;
  if (descEl) descEl.textContent = desc;

  openModalById('confirm-delete-modal');
}

function closeDeleteModal() {
  closeModalById('confirm-delete-modal');
}
