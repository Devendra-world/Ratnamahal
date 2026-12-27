    </main>
  </div>
</div>
<script>
(function () {
  var sidebar = document.getElementById('adminSidebar');
  var backdrop = document.getElementById('adminSidebarBackdrop');
  var openBtn = document.getElementById('adminMenuToggleBtn');
  var closeBtn = document.getElementById('adminSidebarCloseBtn');
  if (!sidebar || !backdrop || !openBtn) return;

  function setDrawer(open) {
    sidebar.classList.toggle('is-open', open);
    backdrop.classList.toggle('is-open', open);
    document.body.classList.toggle('admin-drawer-open', open);
    openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    backdrop.setAttribute('aria-hidden', open ? 'false' : 'true');
  }

  openBtn.addEventListener('click', function () {
    setDrawer(!sidebar.classList.contains('is-open'));
  });
  if (closeBtn) {
    closeBtn.addEventListener('click', function () { setDrawer(false); });
  }
  backdrop.addEventListener('click', function () { setDrawer(false); });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && sidebar.classList.contains('is-open')) {
      setDrawer(false);
    }
  });
  window.addEventListener('resize', function () {
    if (window.innerWidth > 1024 && sidebar.classList.contains('is-open')) {
      setDrawer(false);
    }
  });
})();
</script>
</body>
</html>
