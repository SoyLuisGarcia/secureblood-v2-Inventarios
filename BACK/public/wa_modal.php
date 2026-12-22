<?php
/* =====================================================================
   public/wa_modal.php  -  Modal "¿Quieres recibir tu cita por WhatsApp?"
   Inclúyelo en la página donde se agenda la cita (antes de </body>):

       <?php include "wa_modal.php"; ?>

   Y llámalo cuando la cita ya se guardó y el paciente aceptó el aviso de privacidad:

       waOfrecer(ID_DE_LA_CITA, function () { window.location.href = 'mis_citas.php'; });
   ===================================================================== */
if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
?>
<style>
.wa-ov{position:fixed;inset:0;background:rgba(15,23,42,.65);backdrop-filter:blur(5px);z-index:10000;display:none;align-items:center;justify-content:center;padding:20px;font-family:"Segoe UI",Roboto,Arial,sans-serif}
.wa-card{background:#fff;border-radius:26px;max-width:440px;width:100%;padding:32px 28px;text-align:center;box-shadow:0 25px 50px rgba(0,0,0,.25);animation:waIn .3s ease}
@keyframes waIn{from{opacity:0;transform:translateY(16px) scale(.97)}to{opacity:1;transform:none}}
.wa-ico{width:68px;height:68px;border-radius:50%;background:#e8f8ee;color:#1da851;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;font-size:32px}
.wa-card h3{font-size:22px;font-weight:800;color:#0f172a;margin:0 0 10px}
.wa-card p{font-size:14.5px;color:#475569;line-height:1.5;margin:0 0 8px}
.wa-card ul{list-style:none;text-align:left;margin:14px 0 20px;padding:14px 16px;background:#f8fafc;border-radius:14px;border:1px solid #e2e8f0}
.wa-card li{font-size:13.5px;color:#334155;margin-bottom:6px}
.wa-card li:last-child{margin-bottom:0}
.wa-btns{display:flex;flex-direction:column;gap:10px}
.wa-btns button{width:100%;padding:14px;border:none;border-radius:30px;font-size:15.5px;font-weight:700;font-family:inherit;cursor:pointer;transition:.2s}
.wa-si{background:#25D366;color:#fff;box-shadow:0 8px 20px rgba(37,211,102,.3)}
.wa-si:hover{background:#1da851}
.wa-no{background:#f1f5f9;color:#475569}
.wa-no:hover{background:#e2e8f0}
.wa-btns button:disabled{opacity:.6;cursor:not-allowed}
.wa-msg{margin-top:14px;font-size:14px;font-weight:600;min-height:20px}
.wa-msg.ok{color:#17835a}.wa-msg.err{color:#b01e32}
</style>

<div class="wa-ov" id="waMod" role="dialog" aria-modal="true" aria-labelledby="waTit">
    <div class="wa-card">
        <div class="wa-ico">💬</div>
        <h3 id="waTit">¿Quieres recibir tu cita por WhatsApp?</h3>
        <p>Es opcional. Si aceptas, te enviaremos automáticamente al número registrado en tu perfil:</p>
        <ul>
            <li>📅 Los datos de tu cita (fecha, hora y sede)</li>
            <li>🔳 Tu pase digital con código QR</li>
            <li>🩸 Alertas cuando el banco de sangre necesite tu tipo de sangre</li>
        </ul>
        <div class="wa-btns">
            <button type="button" class="wa-si" id="waSi" onclick="waResponder(true)">Sí, activar notificaciones</button>
            <button type="button" class="wa-no" id="waNo" onclick="waResponder(false)">No, gracias</button>
        </div>
        <div class="wa-msg" id="waMsg"></div>
    </div>
</div>

<script>
var WA_CSRF = <?= json_encode($_SESSION['csrf']) ?>;
var _waCita = 0, _waFin = function () {};

function waOfrecer(citaId, alTerminar) {
    _waCita = citaId || 0;
    _waFin  = (typeof alTerminar === 'function') ? alTerminar : function () {};
    document.getElementById('waMsg').textContent = '';
    document.getElementById('waMsg').className = 'wa-msg';
    document.getElementById('waSi').disabled = false;
    document.getElementById('waNo').disabled = false;
    document.getElementById('waMod').style.display = 'flex';
}

function waCerrar() {
    document.getElementById('waMod').style.display = 'none';
    _waFin();
}

function waResponder(acepta) {
    var si = document.getElementById('waSi'), no = document.getElementById('waNo'), msg = document.getElementById('waMsg');
    si.disabled = true; no.disabled = true;
    msg.className = 'wa-msg'; msg.textContent = acepta ? 'Activando...' : 'Guardando tu decisión...';

    var fd = new FormData();
    fd.append('token', WA_CSRF);
    fd.append('acepta', acepta ? '1' : '0');
    fd.append('cita_id', _waCita);

    fetch('activar_whatsapp.php', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (!d.success) {
                msg.className = 'wa-msg err';
                msg.textContent = d.error || 'No se pudo guardar tu preferencia.';
                no.disabled = false; no.textContent = 'Continuar sin WhatsApp';
                no.onclick = waCerrar;
                return;
            }
            if (!acepta) { waCerrar(); return; }

            msg.className = 'wa-msg ok';
            if (d.enviado === false) {
                msg.className = 'wa-msg err';
                msg.textContent = 'Activamos tus notificaciones, pero no pudimos enviar el mensaje ahora. Podrás reenviarlo desde Mis Citas.';
                setTimeout(waCerrar, 4500);
            } else {
                msg.textContent = '¡Listo! En unos segundos recibirás tu cita y tu pase QR por WhatsApp.';
                setTimeout(waCerrar, 2800);
            }
        })
        .catch(function () {
            msg.className = 'wa-msg err';
            msg.textContent = 'Error de conexión. Intenta de nuevo.';
            si.disabled = false; no.disabled = false;
        });
}
</script>