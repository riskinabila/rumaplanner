<script>
// Tombol menu di layar kecil, untuk halaman yang belum punya tombolnya sendiri
document.addEventListener('DOMContentLoaded', function () {
    if (document.getElementById('sidebarToggle')) return;
    var sidebar = document.getElementById('adminSidebar');
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'd-lg-none';
    btn.setAttribute('aria-label', 'Buka menu');
    btn.innerHTML = '&#9776;';
    btn.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:1000;width:52px;height:52px;border:0;border-radius:50%;background:var(--maroon);color:#fff;font-size:1.4rem;box-shadow:0 4px 12px rgba(0,0,0,.3);';
    btn.addEventListener('click', function (e) { e.stopPropagation(); sidebar.classList.toggle('show'); });
    document.addEventListener('click', function (e) { if (!sidebar.contains(e.target)) sidebar.classList.remove('show'); });
    document.body.appendChild(btn);
});
</script>
