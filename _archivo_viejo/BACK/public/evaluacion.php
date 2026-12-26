<?php
$pageTitle = 'Evaluación Médica (Triaje)';
$pageSub   = 'Registro de constantes vitales y dictamen del donante';
$active    = 'evaluaciones';

require_once 'layout/header.php';

// Solo médicos o administradores pueden acceder
if ($userRol !== 'medico') {
    echo "<div class='crumbs' style='color:var(--danger); border-left:4px solid var(--danger); padding:15px;'>Acceso denegado. Se requiere perfil médico.</div>";
    require_once 'layout/footer.php';
    exit;
}
?>

<div style="background:var(--card); border-radius:14px; padding:25px; box-shadow:0 4px 18px rgba(0,0,0,.05);">
    
    <?php if(isset($_GET['status']) && $_GET['status'] == 'success'): ?>
        <div style="background:#d4edda; color:#155724; padding:15px; border-radius:8px; margin-bottom:20px;">
            <?= icono('heart', 18) ?> Evaluación guardada y cifrada correctamente bajo lineamientos HIPAA.
        </div>
    <?php endif; ?>

    <h2 class="section-title">Captura de Signos Vitales</h2>
    <hr style="border:0; border-top:1px solid #eef1f5; margin-bottom:20px;">

    <form action="../controllers/EvaluacionController.php" method="POST" style="display:grid; gap:20px;">
        
        <!-- En producción, cita_id y user_id vendrían por $_GET al seleccionar a un paciente -->
        <input type="hidden" name="cita_id" value="1"> 
        <input type="hidden" name="user_id" value="1">

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:15px;">
            <div>
                <label style="font-weight:600; font-size:14px; color:var(--text); display:block; margin-bottom:6px;">Presión Arterial (mmHg):</label>
                <input type="text" name="presion_arterial" placeholder="Ej. 120/80" required style="width:100%; padding:10px; border:1px solid #c3cad6; border-radius:8px; outline:none;">
            </div>
            <div>
                <label style="font-weight:600; font-size:14px; color:var(--text); display:block; margin-bottom:6px;">Pulso / F.C. (LPM):</label>
                <input type="number" name="pulso_fc" placeholder="Ej. 75" required style="width:100%; padding:10px; border:1px solid #c3cad6; border-radius:8px; outline:none;">
            </div>
            <div>
                <label style="font-weight:600; font-size:14px; color:var(--text); display:block; margin-bottom:6px;">Temperatura (°C):</label>
                <input type="number" step="0.1" name="temperatura" placeholder="Ej. 36.5" required style="width:100%; padding:10px; border:1px solid #c3cad6; border-radius:8px; outline:none;">
            </div>
            <div>
                <label style="font-weight:600; font-size:14px; color:var(--text); display:block; margin-bottom:6px;">Hemoglobina (g/dL):</label>
                <input type="number" step="0.1" name="hemoglobina" placeholder="Ej. 14.2" required style="width:100%; padding:10px; border:1px solid #c3cad6; border-radius:8px; outline:none;">
            </div>
            <div>
                <label style="font-weight:600; font-size:14px; color:var(--text); display:block; margin-bottom:6px;">Peso (Kg):</label>
                <input type="number" step="0.1" name="peso_kg" placeholder="Ej. 70.5" required style="width:100%; padding:10px; border:1px solid #c3cad6; border-radius:8px; outline:none;">
            </div>
            <div>
                <label style="font-weight:600; font-size:14px; color:var(--text); display:block; margin-bottom:6px;">Horas de sueño:</label>
                <input type="number" name="horas_sueno" placeholder="Ej. 8" required style="width:100%; padding:10px; border:1px solid #c3cad6; border-radius:8px; outline:none;">
            </div>
        </div>

        <h2 class="section-title" style="margin-top:10px;">Dictamen Médico</h2>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(300px, 1fr)); gap:15px;">
            <div>
                <label style="font-weight:600; font-size:14px; color:var(--text); display:block; margin-bottom:6px;">Resolución:</label>
                <select name="dictamen" required style="width:100%; padding:10px; border:1px solid #c3cad6; border-radius:8px; outline:none; background:#fff;">
                    <option value="" disabled selected>Seleccione...</option>
                    <option value="apto">Apto para donar</option>
                    <option value="diferido_temporal">Diferido Temporalmente</option>
                    <option value="rechazado_definitivo">Rechazado Definitivo</option>
                </select>
            </div>
            <div>
                <label style="font-weight:600; font-size:14px; color:var(--text); display:block; margin-bottom:6px;">Categoría de Rechazo (Opcional):</label>
                <select name="motivo_categoria" style="width:100%; padding:10px; border:1px solid #c3cad6; border-radius:8px; outline:none; background:#fff;">
                    <option value="">N/A (Apto)</option>
                    <option value="Signos Vitales Alterados">Signos Vitales Alterados</option>
                    <option value="Hemoglobina Baja">Hemoglobina Baja</option>
                    <option value="Infección Reciente">Infección Reciente</option>
                    <option value="Medicamentos">Uso de Medicamentos</option>
                </select>
            </div>
        </div>

        <div>
            <label style="font-weight:600; font-size:14px; color:var(--text); display:block; margin-bottom:6px;">Observaciones Médicas Privadas (PHI):</label>
            <textarea name="observaciones" rows="4" placeholder="Notas clínicas. Este campo se guardará cifrado AES-256." style="width:100%; padding:10px; border:1px solid #c3cad6; border-radius:8px; outline:none; resize:vertical;"></textarea>
        </div>

        <div style="text-align:right;">
            <button type="submit" style="background:var(--primary); color:#fff; border:none; padding:12px 24px; border-radius:8px; font-size:15px; font-weight:600; cursor:pointer; display:inline-flex; align-items:center; gap:8px;">
                <?= icono('check', 18) ?> Registrar Evaluación
            </button>
        </div>
    </form>
</div>

<?php 
// Si tienes footer, se incluye. Si no, se cierran las etiquetas manualmente.
// require_once 'layout/footer.php'; 
?>
    </main>
</div>
</div>
</body>
</html>