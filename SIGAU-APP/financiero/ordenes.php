<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_FIN);
marcar_vencidas();
$ESTADOS_O = ['Pendiente','Parcial','Pagada','Vencida','Cancelada'];
$err = []; $old = [];
if (es_post()) {
    verificar_csrf();
    $acc = (string)($_POST['accion'] ?? '');
    if ($acc === 'crear') {
        $old = $_POST;
        $ide = (int)($_POST['id_estudiante'] ?? 0); $con = trim((string)($_POST['concepto'] ?? ''));
        $rawMonto = trim((string)($_POST['monto'] ?? '')); $ven = trim((string)($_POST['vencimiento'] ?? ''));
        $est = fila('SELECT e.*, u.id_usuario AS uid FROM estudiante e JOIN usuario u ON u.id_usuario=e.id_usuario WHERE e.id_estudiante=?', [$ide]);
        if (!$est) $err['id_estudiante'] = 'Seleccione un estudiante.';
        if ($con === '' || mb_strlen($con) > 100) $err['concepto'] = 'Obligatorio (máx. 100 caracteres).';
        if (!preg_match('/^\d+(?:[.,]\d{1,2})?$/', $rawMonto)) {
            $err['monto'] = 'Ingrese un monto numérico válido con hasta dos decimales.';
            $monto = 0.0;
        } else {
            $monto = round((float)str_replace(',', '.', $rawMonto), 2);
            if (!is_finite($monto) || $monto <= 0 || $monto > 100000) $err['monto'] = 'El monto debe ser mayor que 0 y menor o igual a 100,000.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ven) || $ven < date('Y-m-d')) $err['vencimiento'] = 'La fecha de vencimiento no puede ser anterior a hoy.';
        if (!$err) {
            $pdo = db(); $pdo->beginTransaction();
            try {
                q("INSERT INTO orden_pago (id_estudiante,id_matricula,concepto,monto,fecha_emision,fecha_vencimiento,estado) VALUES (?,NULL,?,?,CURDATE(),?,'Pendiente')", [$ide, $con, $monto, $ven]);
                $id = id_insertado();
                auditar('GENERAR_ORDEN', 'orden_pago', $id);
                notificar((int)$est['uid'], 'Nueva orden de pago', $con . ' por ' . money($monto) . ', vence el ' . fecha($ven) . '.');
                $pdo->commit();
                flash('ok', 'Orden de pago generada.');
                redirigir('financiero/ordenes.php');
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        }
        flash('error', 'Revise los campos marcados.');
    } elseif ($acc === 'cancelar') {
        $id = (int)($_POST['id_orden'] ?? 0);
        if ($id <= 0) flash('error', 'Orden no válida.');
        else {
            $pdo = db(); $pdo->beginTransaction();
            try {
                $o = fila('SELECT * FROM orden_pago WHERE id_orden=? FOR UPDATE', [$id]);
                if (!$o) { $pdo->rollBack(); flash('error', 'Orden no encontrada.'); }
                elseif ((int)valor('SELECT COUNT(*) FROM pago WHERE id_orden=?', [$id]) > 0) { $pdo->rollBack(); flash('error', 'No se puede cancelar una orden que ya tiene pagos.'); }
                elseif (!in_array($o['estado'], ['Pendiente', 'Vencida'], true)) { $pdo->rollBack(); flash('error', 'Solo se pueden cancelar órdenes pendientes o vencidas.'); }
                else {
                    q("UPDATE orden_pago SET estado='Cancelada' WHERE id_orden=?", [$id]);
                    auditar('CANCELAR_ORDEN', 'orden_pago', $id);
                    $pdo->commit();
                    flash('ok', 'Orden cancelada.');
                }
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        }
        redirigir('financiero/ordenes.php');
    }
}
$f = (string)($_GET['estado'] ?? '');
if (!in_array($f, $ESTADOS_O, true)) $f = '';
$ordenes = filas("SELECT o.*, e.codigo_estudiante, CONCAT(u.nombres,' ',u.apellidos) AS estudiante, COALESCE((SELECT SUM(p.monto) FROM pago p WHERE p.id_orden=o.id_orden AND p.estado_conciliacion='Conciliado'),0) AS pagado FROM orden_pago o JOIN estudiante e ON e.id_estudiante=o.id_estudiante JOIN usuario u ON u.id_usuario=e.id_usuario" . ($f ? ' WHERE o.estado=?' : '') . " ORDER BY o.fecha_emision DESC, o.id_orden DESC", $f ? [$f] : []);
$estudiantes = filas("SELECT e.id_estudiante, e.codigo_estudiante, u.nombres, u.apellidos FROM estudiante e JOIN usuario u ON u.id_usuario=e.id_usuario ORDER BY u.apellidos, u.nombres");
cabecera('Órdenes de pago', 'Genere órdenes de cobro y haga seguimiento a su estado');
?>
<form method="post" class="card"><?= campo_csrf() ?><input type="hidden" name="accion" value="crear"><h2>Generar orden</h2><div class="fila">
 <div><label>Estudiante</label><select name="id_estudiante" class="<?= isset($err['id_estudiante']) ? 'error' : '' ?>"><?php foreach ($estudiantes as $s): ?><option value="<?= (int)$s['id_estudiante'] ?>" <?= (int)($old['id_estudiante'] ?? 0) === (int)$s['id_estudiante'] ? 'selected' : '' ?>><?= e($s['codigo_estudiante'] . ' · ' . $s['nombres'] . ' ' . $s['apellidos']) ?></option><?php endforeach; ?></select></div>
 <div><label>Concepto</label><input type="text" name="concepto" maxlength="100" value="<?= e($old['concepto'] ?? '') ?>" class="<?= isset($err['concepto']) ? 'error' : '' ?>"><?php if (isset($err['concepto'])): ?><div class="err"><?= e($err['concepto']) ?></div><?php endif; ?></div>
 <div><label>Monto (USD)</label><input type="number" step="0.01" min="0.01" name="monto" value="<?= e($old['monto'] ?? '') ?>" class="<?= isset($err['monto']) ? 'error' : '' ?>"><?php if (isset($err['monto'])): ?><div class="err"><?= e($err['monto']) ?></div><?php endif; ?></div>
 <div><label>Vence</label><input type="date" name="vencimiento" value="<?= e($old['vencimiento'] ?? date('Y-m-d', strtotime('+30 days'))) ?>" class="<?= isset($err['vencimiento']) ? 'error' : '' ?>"><?php if (isset($err['vencimiento'])): ?><div class="err"><?= e($err['vencimiento']) ?></div><?php endif; ?></div>
 <div style="flex:0"><button class="btn" type="submit">Generar</button></div></div></form>
<div class="card"><div class="acciones" style="margin-bottom:12px"><a class="btn peq <?= $f ? 'sec' : '' ?>" href="?">Todas</a><?php foreach ($ESTADOS_O as $s): ?><a class="btn peq <?= $f === $s ? '' : 'sec' ?>" href="?estado=<?= urlencode($s) ?>"><?= e($s) ?></a><?php endforeach; ?></div>
<div class="tabla"><table><tr><th>N.º</th><th>Estudiante</th><th>Concepto</th><th>Emisión</th><th>Vence</th><th class="num">Monto</th><th class="num">Conciliado</th><th>Estado</th><th></th></tr>
<?php foreach ($ordenes as $o): ?><tr><td>OP-<?= str_pad((string)$o['id_orden'], 5, '0', STR_PAD_LEFT) ?></td><td><?= e($o['codigo_estudiante'] . ' · ' . $o['estudiante']) ?></td><td><?= e($o['concepto']) ?></td><td><?= fecha($o['fecha_emision']) ?></td><td><?= fecha($o['fecha_vencimiento']) ?></td><td class="num"><?= money($o['monto']) ?></td><td class="num"><?= money($o['pagado']) ?></td><td><?= chip_estado($o['estado']) ?></td>
<td><?php if (in_array($o['estado'], ['Pendiente', 'Vencida'], true)): ?><form class="inline" method="post" onsubmit="return confirm('¿Cancelar esta orden?')"><?= campo_csrf() ?><input type="hidden" name="accion" value="cancelar"><input type="hidden" name="id_orden" value="<?= (int)$o['id_orden'] ?>"><button class="btn peq rojo">Cancelar</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$ordenes): ?><tr><td colspan="9" class="muted">No hay órdenes.</td></tr><?php endif; ?></table></div></div>
<?php pie();
