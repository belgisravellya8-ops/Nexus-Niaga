// Lokasi file: assets/js/app.js
// Interaksi sidebar, submenu collapsible, dan pop-up konfirmasi logout

document.addEventListener('DOMContentLoaded', function () {
  const sidebar = document.getElementById('mainSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const toggleBtn = document.getElementById('sidebarToggleBtn');
  const closeBtn = document.getElementById('sidebarCloseBtn');

  function openMobileSidebar() {
    if (sidebar) sidebar.classList.add('mobile-open');
    if (backdrop) backdrop.classList.add('show');
  }

  function closeMobileSidebar() {
    if (sidebar) sidebar.classList.remove('mobile-open');
    if (backdrop) backdrop.classList.remove('show');
  }

  if (toggleBtn) {
    toggleBtn.addEventListener('click', function () {
      if (window.innerWidth <= 900) {
        if (sidebar && sidebar.classList.contains('mobile-open')) {
          closeMobileSidebar();
        } else {
          openMobileSidebar();
        }
      } else if (sidebar) {
        sidebar.classList.toggle('collapsed');
      }
    });
  }

  if (closeBtn) {
    closeBtn.addEventListener('click', closeMobileSidebar);
  }

  if (backdrop) {
    backdrop.addEventListener('click', closeMobileSidebar);
  }

  window.addEventListener('resize', function () {
    if (window.innerWidth > 900) {
      closeMobileSidebar();
    }
  });

  // Submenu buka-tutup (collapsible)
  const submenuTriggers = document.querySelectorAll('[data-submenu-toggle]');
  submenuTriggers.forEach(function (btn) {
    btn.addEventListener('click', function () {
      const targetId = btn.getAttribute('data-submenu-toggle');
      const submenu = targetId ? document.getElementById(targetId) : null;
      const parentGroup = btn.closest('.nav-group');
      if (!submenu) return;

      const isOpen = submenu.classList.contains('open');
      submenu.classList.toggle('open', !isOpen);
      if (parentGroup) {
        parentGroup.classList.toggle('open', !isOpen);
      }
      btn.setAttribute('aria-expanded', String(!isOpen));
    });
  });

  // Pop-up konfirmasi sebelum logout
  const logoutTrigger = document.getElementById('btnLogoutConfirm');
  const logoutModal = document.getElementById('logoutModal');
  const cancelLogoutBtn = document.getElementById('cancelLogoutBtn');
  const cancelLogoutCross = document.getElementById('cancelLogoutCross');
  const confirmLogoutLink = document.getElementById('confirmLogoutLink');

  function openLogoutModal() {
    if (!logoutModal) return;
    if (logoutTrigger && confirmLogoutLink) {
      const url = logoutTrigger.getAttribute('data-logout-url');
      if (url) confirmLogoutLink.setAttribute('href', url);
    }
    logoutModal.classList.add('open');
    logoutModal.setAttribute('aria-hidden', 'false');
  }

  function closeLogoutModal() {
    if (!logoutModal) return;
    logoutModal.classList.remove('open');
    logoutModal.setAttribute('aria-hidden', 'true');
  }

  if (logoutTrigger) {
    logoutTrigger.addEventListener('click', openLogoutModal);
  }
  if (cancelLogoutBtn) {
    cancelLogoutBtn.addEventListener('click', closeLogoutModal);
  }
  if (cancelLogoutCross) {
    cancelLogoutCross.addEventListener('click', closeLogoutModal);
  }
  if (logoutModal) {
    logoutModal.addEventListener('click', function (e) {
      if (e.target === logoutModal) {
        closeLogoutModal();
      }
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeLogoutModal();
      closeMobileSidebar();
    }
  });
});