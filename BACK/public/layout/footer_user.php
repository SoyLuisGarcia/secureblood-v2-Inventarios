</div>
</main>

<footer class="u-foot">
    <div class="u-foot-wrap">
        <div class="u-foot-brand">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>
            </svg>
            <span>Banco de Sangre</span>
        </div>
        <p class="u-foot-desc">Cada donación puede ayudar hasta a 3 personas. Gracias por ser parte de esta red de vida.</p>
        <div class="u-foot-copy">&copy; <?= date('Y') ?> SecureBlood · Todos los derechos reservados.</div>
    </div>
</footer>

<style>
.u-foot {
    background: #ffffff;
    border-top: 1px solid #f0e6e6;
    padding: 28px 20px;
    margin-top: 40px;
    width: 100%;
}
.u-foot-wrap {
    max-width: 1180px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 8px;
}
.u-foot-brand {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #c1121f;
    font-weight: 800;
    font-size: 15px;
}
.u-foot-desc {
    margin: 0;
    font-size: 13px;
    color: #475569;
    font-weight: 500;
    max-width: 520px;
    line-height: 1.5;
}
.u-foot-copy {
    font-size: 11.5px;
    color: #94a3b8;
    font-weight: 600;
    margin-top: 2px;
}
</style>

<script>
(function(){
    var b = document.getElementById('uBurger'), l = document.getElementById('uLinks');
    if (b && l) b.addEventListener('click', function(){ l.classList.toggle('open'); });
})();
</script>
<?php require_once __DIR__ . "/chat_widget.php"; ?>
</body>
</html>