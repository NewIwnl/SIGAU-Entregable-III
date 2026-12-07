<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_FIN);
$pdo = db();
$pdo->beginTransaction();
try {
    marcar_vencidas();
    $rec  = (float)valor("SELECT COALESCE(SUM(monto),0) FROM pago WHERE estado_conciliacion='Conciliado'");
    $proc = (float)valor("SELECT COALESCE(SUM(monto),0) FROM pago WHERE estado_conciliacion='En proceso'");
    $fact = (float)valor("SELECT COALESCE(SUM(monto),0) FROM orden_pago WHERE estado<>'Cancelada'");
    $incons = (int)valor("SELECT COUNT(*) FROM pago WHERE estado_conciliacion='Inconsistente'");
    $pendientes = (int)valor("SELECT COUNT(*) FROM pago WHERE estado_conciliacion='En proceso'");
    $venc = filas("SELECT o.*, e.codigo_estudiante, CONCAT(u.nombres,' ',u.apellidos) AS estudiante, GREATEST(0, o.monto-COALESCE((SELECT SUM(p.monto) FROM pago p WHERE p.id_orden=o.id_orden AND p.estado_conciliacion IN ('Conciliado','En proceso')),0)) AS saldo FROM orden_pago o JOIN estudiante e ON e.id_estudiante=o.id_estudiante JOIN usuario u ON u.id_usuario=e.id_usuario WHERE o.estado='Vencida' ORDER BY o.fecha_vencimiento LIMIT 8");
    $ult = filas("SELECT p.*, o.concepto, CONCAT(u.nombres,' ',u.apellidos) AS estudiante FROM pago p JOIN orden_pago o ON o.id_orden=p.id_orden JOIN estudiante e ON e.id_estudiante=o.id_estudiante JOIN usuario u ON u.id_usuario=e.id_usuario ORDER BY p.fecha_pago DESC, p.id_pago DESC LIMIT 8");
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $ex;
}
$cartera = max(0.0, $fact - $rec - $proc);
cabecera('Panel financiero', 'Bienvenido, ' . (usuario()['nombres'] ?? ''));
?>
<div class="kpis">
 <div class="kpi"><b class="verde"><?= money($rec) ?></b><span>Recaudo conciliado</span></div>
 <div class="kpi"><b><?= money($proc) ?></b><span>En conciliación (<?= $pendientes ?> pagos)</span></div>
 <div class="kpi"><b class="rojo"><?= money($cartera) ?></b><span>Cartera pendiente</span></div>
 <div class="kpi"><b class="<?= $incons ? 'rojo' : '' ?>"><?= $incons ?></b><span>Inconsistencias por revisar</span></div>
</div>
<?php if ($pendientes): ?><div class="aviso info">Hay <?= $pendientes ?> pago(s) esperando conciliación. <a href="conciliacion.php">Ir a conciliación</a></div><?php endif; ?>
<div class="grid2b">
<div class="card"><h2>Últimos pagos</h2><div class="tabla"><table><tr><th>Referencia</th><th>Estudiante</th><th class="num">Monto</th><th>Estado</th></tr>
<?php foreach ($ult as $p): ?><tr><td><?= e($p['referencia_pasarela']) ?></td><td><?= e($p['estudiante']) ?></td><td class="num"><?= money($p['monto']) ?></td><td><?= chip_estado($p['estado_conciliacion']) ?></td></tr><?php endforeach; ?>
<?php if (!$ult): ?><tr><td colspan="4" class="muted">No hay pagos registrados.</td></tr><?php endif; ?></table></div></div>
<div class="card"><h2>Órdenes vencidas</h2><div class="tabla"><table><tr><th>Estudiante</th><th>Concepto</th><th>Venció</th><th class="num">Saldo</th></tr>
<?php foreach ($venc as $o): ?><tr><td><?= e($o['estudiante']) ?></td><td><?= e($o['concepto']) ?></td><td><?= fecha($o['fecha_vencimiento']) ?></td><td class="num"><?= money($o['saldo']) ?></td></tr><?php endforeach; ?>
<?php if (!$venc): ?><tr><td colspan="4" class="muted">No hay órdenes vencidas.</td></tr><?php endif; ?></table></div></div>
</div>
<?php pie();
