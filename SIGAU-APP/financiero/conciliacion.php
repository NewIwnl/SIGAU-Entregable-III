<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_FIN);

// Concilia un pago: si el monto cabe en el saldo de la orden queda Conciliado y se emite el recibo; si no, Inconsistente.
function conciliar_pago(int $idp): string {
    $pdo = db(); $pdo->beginTransaction();
    try {
        $p = fila("SELECT p.*, o.monto AS monto_orden, o.estado AS estado_orden, e.id_usuario AS uid FROM pago p JOIN orden_pago o ON o.id_orden=p.id_orden JOIN estudiante e ON e.id_estudiante=o.id_estudiante WHERE p.id_pago=? AND p.estado_conciliacion IN ('En proceso','Inconsistente') FOR UPDATE", [$idp]);
        if (!$p) { $pdo->rollBack(); return 'omitido'; }
        $otros = (float)valor("SELECT COALESCE(SUM(monto),0) FROM pago WHERE id_orden=? AND estado_conciliacion='Conciliado' AND id_pago<>? FOR UPDATE", [$p['id_orden'], $idp]);
        if ($p['estado_orden'] !== 'Cancelada' && $otros + (float)$p['monto'] <= (float)$p['monto_orden'] + 0.001) {
            q("UPDATE pago SET estado_conciliacion='Conciliado' WHERE id_pago=?", [$idp]);
            if (!fila('SELECT 1 AS x FROM recibo WHERE id_pago=?', [$idp]))
                q('INSERT INTO recibo (id_pago, numero_recibo, fecha_emision) VALUES (?,?,NOW())', [$idp, 'R-' . date('Y') . '-' . str_pad((string)$idp, 5, '0', STR_PAD_LEFT)]);
            recalcular_orden((int)$p['id_orden']);
            auditar('CONCILIAR_PAGO', 'pago', $idp);
            notificar((int)$p['uid'], 'Recibo conciliado', 'Su pago ' . $p['referencia_pasarela'] . ' fue conciliado y se emitió su recibo.');
            $pdo->commit();
            return 'conciliado';
        }
        q("UPDATE pago SET estado_conciliacion='Inconsistente' WHERE id_pago=?", [$idp]);
        auditar('PAGO_INCONSISTENTE', 'pago', $idp);
        $pdo->commit();
        return 'inconsistente';
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
}

if (es_post()) {
    verificar_csrf();
    $acc = (string)($_POST['accion'] ?? '');
    if ($acc === 'ejecutar') {
        $c = $i = 0;
        foreach (filas("SELECT id_pago FROM pago WHERE estado_conciliacion='En proceso' ORDER BY fecha_pago") as $r) {
            $res = conciliar_pago((int)$r['id_pago']);
            if ($res === 'conciliado') $c++; elseif ($res === 'inconsistente') $i++;
        }
        flash($i ? 'warn' : 'ok', "Conciliación ejecutada: $c pago(s) conciliado(s) con recibo emitido, $i inconsistencia(s) por revisar.");
    } elseif ($acc === 'conciliar') {
        $idp = (int)($_POST['id_pago'] ?? 0);
        if ($idp <= 0) flash('error', 'Pago no válido.');
        else {
            $res = conciliar_pago($idp);
            flash($res === 'conciliado' ? 'ok' : 'warn', $res === 'conciliado' ? 'Pago conciliado y recibo emitido.' : ($res === 'inconsistente' ? 'El monto excede el saldo de la orden: el pago quedó como inconsistente.' : 'El pago no se puede conciliar.'));
        }
    } elseif ($acc === 'inconsistente') {
        $id = (int)($_POST['id_pago'] ?? 0);
        if ($id <= 0) flash('error', 'Pago no válido.');
        else {
            $pdo = db(); $pdo->beginTransaction();
            try {
                $u = q("UPDATE pago SET estado_conciliacion='Inconsistente' WHERE id_pago=? AND estado_conciliacion='En proceso'", [$id]);
                if ($u->rowCount()) { auditar('PAGO_INCONSISTENTE', 'pago', $id); flash('ok', 'Pago marcado como inconsistente.'); }
                else flash('warn', 'El pago ya no está en proceso.');
                $pdo->commit();
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        }
    }
    redirigir('financiero/conciliacion.php');
}
$pagos = filas("SELECT p.*, o.concepto, o.monto AS monto_orden, e.codigo_estudiante, CONCAT(u.nombres,' ',u.apellidos) AS estudiante, r.numero_recibo FROM pago p JOIN orden_pago o ON o.id_orden=p.id_orden JOIN estudiante e ON e.id_estudiante=o.id_estudiante JOIN usuario u ON u.id_usuario=e.id_usuario LEFT JOIN recibo r ON r.id_pago=p.id_pago ORDER BY FIELD(p.estado_conciliacion,'Inconsistente','En proceso','Conciliado'), p.fecha_pago DESC");
$tot = count($pagos); $conc = $inc = $pen = 0; $recaudo = 0.0;
foreach ($pagos as $p) { if ($p['estado_conciliacion'] === 'Conciliado') { $conc++; $recaudo += (float)$p['monto']; } elseif ($p['estado_conciliacion'] === 'Inconsistente') $inc++; else $pen++; }
cabecera('Conciliación de pagos', 'Transacciones de la pasarela contra las órdenes de pago');
?>
<div class="kpis">
 <div class="kpi"><b><?= $tot ?></b><span>Transacciones</span></div>
 <div class="kpi"><b class="verde"><?= $conc ?></b><span>Conciliadas</span></div>
 <div class="kpi"><b class="<?= $inc ? 'rojo' : '' ?>"><?= $inc ?></b><span>Inconsistencias por revisar</span></div>
 <div class="kpi"><b><?= money($recaudo) ?></b><span>Recaudo total</span></div>
</div>
<div class="card"><div class="acciones no-print" style="margin-bottom:12px">
 <form method="post" class="inline"><?= campo_csrf() ?><input type="hidden" name="accion" value="ejecutar"><button class="btn" <?= $pen ? '' : 'disabled' ?>>Ejecutar conciliación (<?= $pen ?> pendientes)</button></form>
 <a class="btn sec" href="<?= url('reportes.php?r=conciliacion&xlsx=1') ?>">Exportar reporte</a></div>
<div class="tabla"><table><tr><th>Referencia</th><th>Orden</th><th>Estudiante</th><th>Método</th><th class="num">Monto pasarela</th><th class="num">Monto orden</th><th>Estado</th><th>Recibo</th><th></th></tr>
<?php foreach ($pagos as $p): $dif = abs((float)$p['monto'] - (float)$p['monto_orden']) > 0.001; ?>
<tr><td><?= e($p['referencia_pasarela']) ?></td><td><?= e($p['concepto']) ?></td><td><?= e($p['codigo_estudiante'] . ' · ' . $p['estudiante']) ?></td><td><?= e($p['metodo_pago']) ?></td><td class="num"><?= money($p['monto']) ?></td><td class="num"><?= money($p['monto_orden']) ?><?= $dif ? ' <span class="muted">(abono)</span>' : '' ?></td>
<td><?= chip_estado($p['estado_conciliacion']) ?></td><td><?= e($p['numero_recibo'] ?: '—') ?></td>
<td class="acciones"><?php if ($p['estado_conciliacion'] !== 'Conciliado'): ?><form class="inline" method="post"><?= campo_csrf() ?><input type="hidden" name="id_pago" value="<?= (int)$p['id_pago'] ?>"><button class="btn peq" name="accion" value="conciliar">Conciliar</button>
<?php if ($p['estado_conciliacion'] === 'En proceso'): ?><button class="btn peq rojo" name="accion" value="inconsistente">Marcar inconsistente</button><?php endif; ?></form><?php endif; ?></td></tr>
<?php endforeach; if (!$pagos): ?><tr><td colspan="9" class="muted">Todavía no hay pagos registrados.</td></tr><?php endif; ?></table></div></div>
<?php pie();
