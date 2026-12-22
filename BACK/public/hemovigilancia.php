<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";

requerirRol(['admin', 'medico']);

$pageTitle = "Hemovigilancia";
$pageSub   = "Registro y seguimiento de reacciones adversas (NOM-253)";
$active    = "dashboard"; // Mantiene activo el dashboard o puedes crear un ítem nuevo en el menú

require_once __DIR__ . "/layout/header.php";

// Datos ficticios para visualizar el diseño (En producción saldrían de la base de datos)
$incidentes = [
    ['fecha' => '2026-10-28', 'tipo' => 'Donante', 'afectado' => 'Luis García', 'reaccion' => 'Reacción vasovagal (Desmayo)', 'gravedad' => 'Leve', 'estado' => 'Resuelto'],
    ['fecha' => '2026-10-25', 'tipo' => 'Receptor', 'afectado' => 'Paciente #402', 'reaccion' => 'Fiebre post-transfusional', 'gravedad' => 'Moderada', 'estado' => 'En seguimiento'],
    ['fecha' => '2026-10-20', 'tipo' => 'Donante', 'afectado' => 'Obeth Regalado', 'reaccion' => 'Hematoma extenso en brazo', 'gravedad' => 'Leve', 'estado' => 'Resuelto'],
];
?>

<style>
.panel { background: #fff; border-radius: 16px; padding: 28px; box-shadow: 0 4px 20px rgba(0,0,0,.04); margin-bottom: 24px; }
.panel-head { display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 16px; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid #eef1f5; }
.panel-head h2 { font-size: 20px; font-weight: 600; color: #1e293b; margin-bottom: 4px; }

.metrics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px; }
.metric-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; text-align: center; }
.metric-card.alert { border-left: 4px solid var(--danger); background: #fef2f2; }
.metric-card.warn { border-left: 4px solid var(--warn); background: #fef3c7; }
.metric-num { font-size: 32px; font-weight: 800; color: #0f172a; line-height: 1; margin-bottom: 8px; }
.metric-lbl { font-size: 13px; color: #64748b; font-weight: 600; text-transform: uppercase; }

.btn-primary { background: var(--primary); color: #fff; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 8px;}
.btn-primary:hover { background: var(--primary-dark); }
.btn-outline { background: transparent; color: var(--text); border: 1px solid #cbd5e1; padding: 10px 20px; border-radius: 8px; font-weight: 600; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; gap: 8px;}
.btn-outline:hover { background: #f1f5f9; }

.tbl-wrap { overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 12px; }
.tbl { width: 100%; border-collapse: collapse; text-align: left; font-size: 14px; }
.tbl th { background: #f8fafc; color: #475569; font-weight: 600; padding: 14px 16px; border-bottom: 2px solid #e2e8f0; text-transform: uppercase; font-size: 12px; }
.tbl td { padding: 14px 16px; border-bottom: 1px solid #eef1f5; color: #334155; }
.tbl tbody tr:hover { background: #f1f5f9; }

.badge-grav { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: bold; }
.g-leve { background: #dcfce7; color: #15803d; }
.g-mod { background: #fef3c7; color: #b45309; }
.g-sev { background: #fde8e8; color: #b91c1c; }

.badge-est { padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: bold; border: 1px solid #cbd5e1; }
.e-resuelto { background: #f8fafc; color: #64748b; }
.e-seguimiento { background: #e0f2fe; color: #0369a1; border-color: #7dd3fc; }
</style>

<div class="panel">
    <div class="metrics-grid">
        <div class="metric-card">
            <div class="metric-num">3</div>
            <div class="metric-lbl">Incidentes (Mes)</div>
        </div>
        <div class="metric-card warn">
            <div class="metric-num">2</div>
            <div class="metric-lbl">Reacciones en Donantes</div>
        </div>
        <div class="metric-card alert">
            <div class="metric-num" style="color:var(--danger)">0</div>
            <div class="metric-lbl">Casos Severos</div>
        </div>
    </div>

    <div class="panel-head">
        <div>
            <h2>Bitácora de Reacciones Adversas</h2>
            <p style="color:var(--muted); font-size:14px;">Registro auditable para cumplimiento normativo.</p>
        </div>
        <div style="display:flex; gap:12px;">
            <button class="btn-outline"><?= icono('file-text', 18) ?> Exportar NOM-253</button>
            <button class="btn-primary"><?= icono('activity', 18) ?> Registrar Incidente</button>
        </div>
    </div>

    <div class="tbl-wrap">
        <table class="tbl">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Tipo</th>
                    <th>Afectado</th>
                    <th>Descripción de la Reacción</th>
                    <th>Gravedad</th>
                    <th>Estado Clínico</th>
                    <th>Acción</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($incidentes as $inc): ?>
                <tr>
                    <td><b><?= date('d/m/Y', strtotime($inc['fecha'])) ?></b></td>
                    <td><?= e($inc['tipo']) ?></td>
                    <td><?= e($inc['afectado']) ?></td>
                    <td><?= e($inc['reaccion']) ?></td>
                    <td>
                        <span class="badge-grav <?= $inc['gravedad'] === 'Leve' ? 'g-leve' : ($inc['gravedad'] === 'Moderada' ? 'g-mod' : 'g-sev') ?>">
                            <?= strtoupper(e($inc['gravedad'])) ?>
                        </span>
                    </td>
                    <td>
                        <span class="badge-est <?= $inc['estado'] === 'Resuelto' ? 'e-resuelto' : 'e-seguimiento' ?>">
                            <?= e($inc['estado']) ?>
                        </span>
                    </td>
                    <td><a href="#" style="color:var(--primary); font-weight:600;">Ver expediente</a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . "/layout/footer.php"; ?>