<footer class="admin-foot">
        <div class="admin-foot-wrap">
            <div class="admin-foot-brand">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>
                </svg>
                <span>ATR: Diagnostic Center · Panel Administrativo</span>
            </div>
            <div class="admin-foot-copy">&copy; <?= date('Y') ?> ATR · Todos los derechos reservados.</div>
        </div>
    </footer>
</main>
</div>
</div>

<style>
.admin-foot {
    background: #ffffff;
    border-top: 1px solid #e2e8f0;
    padding: 18px 24px;
    margin-top: 40px;
    border-radius: 14px;
}
.admin-foot-wrap {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}
.admin-foot-brand {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #0284c7;
    font-weight: 800;
    font-size: 13.5px;
}
.admin-foot-copy {
    font-size: 12px;
    color: #64748b;
    font-weight: 600;
}
@media (max-width: 640px) {
    .admin-foot-wrap { flex-direction: column; text-align: center; }
}
</style>

<script>
(function(){
    var app = document.getElementById('app');
    var btn = document.getElementById('toggleSidebar');
    // try { if (localStorage.getItem('sidebarCollapsed') === '1') app.classList.add('collapsed'); } catch(e){}
    // if (btn) {
    //     btn.addEventListener('click', function(){
    //         app.classList.toggle('collapsed');
    //         try { localStorage.setItem('sidebarCollapsed', app.classList.contains('collapsed') ? '1' : '0'); } catch(e){}
    //     });
    // }

    // Buscador de tablas: <input id="buscar"> filtra las filas de la tabla .tbl
    var s = document.getElementById('buscar');
    if (s) {
        s.addEventListener('input', function(){
            var q = s.value.toLowerCase();
            document.querySelectorAll('.tbl tbody tr').forEach(function(tr){
                tr.style.display = tr.textContent.toLowerCase().indexOf(q) > -1 ? '' : 'none';
            });
        });
    }

    // Confirmación para botones de eliminar
    document.querySelectorAll('[data-confirm]').forEach(function(a){
        a.addEventListener('click', function(ev){
            if (!confirm(a.getAttribute('data-confirm'))) ev.preventDefault();
        });
    });
})();
</script>
<script>
// Auto-actualización global cada 15s (solo si el usuario no está escribiendo ni tiene un input/modal en foco)
setInterval(() => {
    const tag = (document.activeElement?.tagName || '').toLowerCase();
    const modalAbierto = document.querySelector('.modal.show, .modal[style*="block"], .modal[style*="flex"]');
    if (tag !== 'input' && tag !== 'textarea' && tag !== 'select' && !modalAbierto) {
        window.location.reload();
    }
}, 15000);
</script>
</body>
</html>