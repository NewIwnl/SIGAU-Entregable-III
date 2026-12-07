<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_EST);
$est = est_actual(); $ide = (int)$est['id_estudiante'];
$per = periodo_abierto();
$anio = anio_sel();

function ventana_matricula_abierta(array $per): bool {
    $hoy = date('Y-m-d');
    if (!empty($per['inicio_matricula']) && $hoy < $per['inicio_matricula']) return false;
    if (!empty($per['fin_matricula']) && $hoy > $per['fin_matricula']) return false;
    return true;
}
function prereq_pendientes(int $ide, int $idc): array {
    return array_column(filas("SELECT cu.codigo FROM prerrequisito p JOIN curso cu ON cu.id_curso=p.id_curso_requisito WHERE p.id_curso=? AND p.id_curso_requisito NOT IN (SELECT g.id_curso FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN v_nota_final n ON n.id_detalle=d.id_detalle WHERE m.id_estudiante=? AND d.estado='Inscrito' AND n.nota_final>=?)", [$idc, $ide, NOTA_APROBACION]), 'codigo');
}
function curso_aprobado(int $ide, int $idc): bool {
    return (int)valor("SELECT COUNT(*) FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN v_nota_final n ON n.id_detalle=d.id_detalle WHERE m.id_estudiante=? AND g.id_curso=? AND d.estado='Inscrito' AND n.nota_final>=?", [$ide, $idc, NOTA_APROBACION]) > 0;
}
function choque_horario(int $ide, int $idg, int $idp): bool {
    return (int)valor("SELECT COUNT(*) FROM horario h1 JOIN horario h2 ON h2.dia_semana=h1.dia_semana AND h1.hora_inicio<h2.hora_fin AND h1.hora_fin>h2.hora_inicio JOIN detalle_matricula d ON d.id_grupo=h2.id_grupo AND d.estado='Inscrito' JOIN matricula m ON m.id_matricula=d.id_matricula WHERE h1.id_grupo=? AND m.id_estudiante=? AND m.id_periodo=? AND m.estado='Confirmada' AND h2.id_grupo<>h1.id_grupo", [$idg, $ide, $idp]) > 0;
}
function inscribir(array $est, array $per, int $idg): array {
    if ($idg <= 0) return [false, 'Grupo no válido.'];
    if (($est['estado_academico'] ?? 'Activo') !== 'Activo') return [false, 'Su estado académico no permite matricular asignaturas.'];
    if (!ventana_matricula_abierta($per)) return [false, 'La ventana de matrícula para este período está cerrada.'];
    $ide = (int)$est['id_estudiante'];
    $g = fila('SELECT g.*, cu.creditos, cu.id_carrera, cu.codigo, cu.nombre FROM grupo_curso g JOIN curso cu ON cu.id_curso=g.id_curso WHERE g.id_grupo=?', [$idg]);
    if (!$g || (int)$g['id_periodo'] !== (int)$per['id_periodo']) return [false, 'El grupo no pertenece al período con matrícula abierta.'];
    if ((int)$g['id_carrera'] !== (int)$est['id_carrera']) return [false, 'La asignatura no pertenece a su carrera.'];
    if (!$g['id_docente']) return [false, 'El grupo aún no tiene docente asignado.'];
    if (curso_aprobado($ide, (int)$g['id_curso'])) return [false, 'Ya aprobó esta asignatura.'];
    $pend = prereq_pendientes($ide, (int)$g['id_curso']);
    if ($pend) return [false, 'No cumple los prerrequisitos: ' . implode(', ', $pend) . '.'];
    if (choque_horario($ide, $idg, (int)$per['id_periodo'])) return [false, 'El horario de este grupo se cruza con otra asignatura inscrita.'];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ((int)valor("SELECT COUNT(*) FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN grupo_curso g2 ON g2.id_grupo=d.id_grupo WHERE m.id_estudiante=? AND m.id_periodo=? AND m.estado='Confirmada' AND d.estado='Inscrito' AND g2.id_curso=? FOR UPDATE", [$ide, $per['id_periodo'], $g['id_curso']]) > 0) {
            $pdo->rollBack();
            return [false, 'Ya está inscrito en esta asignatura.'];
        }
        $m = fila("SELECT * FROM matricula WHERE id_estudiante=? AND id_periodo=? AND estado='Confirmada' LIMIT 1 FOR UPDATE", [$ide, $per['id_periodo']]);
        if (!$m) {
            q("INSERT INTO matricula (id_estudiante,id_periodo,fecha_matricula,estado,total_creditos) VALUES (?,?,NOW(),'Confirmada',0)", [$ide, $per['id_periodo']]);
            $idm = id_insertado();
            $venc = ($per['fin_matricula'] && $per['fin_matricula'] >= date('Y-m-d')) ? $per['fin_matricula'] : date('Y-m-d', strtotime('+15 days'));
            q("INSERT INTO orden_pago (id_estudiante,id_matricula,concepto,monto,fecha_emision,fecha_vencimiento,estado) VALUES (?,?,?,0,CURDATE(),?,'Pendiente')", [$ide, $idm, 'Matrícula ' . $per['nombre'], $venc]);
        } else { $idm = (int)$m['id_matricula']; }
        $u = q('UPDATE grupo_curso SET cupo_disponible=cupo_disponible-1 WHERE id_grupo=? AND cupo_disponible>0', [$idg]);
        if ($u->rowCount() === 0) { $pdo->rollBack(); return [false, 'Sin cupo disponible en este grupo.']; }
        q("INSERT INTO detalle_matricula (id_matricula,id_grupo,estado) VALUES (?,?,'Inscrito')", [$idm, $idg]);
        $iddet = id_insertado();
        q('UPDATE matricula SET total_creditos=COALESCE(total_creditos,0)+? WHERE id_matricula=?', [$g['creditos'], $idm]);
        q('UPDATE orden_pago SET monto=monto+? WHERE id_matricula=?', [$g['creditos'] * PRECIO_CREDITO, $idm]);
        $ido = (int)valor('SELECT id_orden FROM orden_pago WHERE id_matricula=? LIMIT 1', [$idm]);
        recalcular_orden($ido);
        auditar('MATRICULA', 'detalle_matricula', $iddet);
        $pdo->commit();
        return [true, 'Se inscribió en ' . $g['codigo'] . ' · ' . $g['nombre'] . '.'];
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
}
function retirar(array $est, array $per, int $iddet): array {
    if ($iddet <= 0) return [false, 'Inscripción no válida.'];
    if (!ventana_matricula_abierta($per)) return [false, 'La ventana de matrícula y retiro para este período está cerrada.'];
    $pdo = db(); $pdo->beginTransaction();
    try {
        $d = fila("SELECT d.*, m.id_estudiante, m.id_periodo, cu.creditos, cu.codigo FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN curso cu ON cu.id_curso=g.id_curso WHERE d.id_detalle=? FOR UPDATE", [$iddet]);
        if (!$d || (int)$d['id_estudiante'] !== (int)$est['id_estudiante'] || $d['estado'] !== 'Inscrito') { $pdo->rollBack(); return [false, 'Inscripción no válida.']; }
        if ((int)$d['id_periodo'] !== (int)$per['id_periodo']) { $pdo->rollBack(); return [false, 'Solo puede retirar asignaturas del período abierto.']; }
        if ((int)valor('SELECT COUNT(*) FROM calificacion WHERE id_detalle=?', [$iddet]) > 0) { $pdo->rollBack(); return [false, 'No puede retirar ' . $d['codigo'] . ': ya tiene calificaciones registradas.']; }
        q("UPDATE detalle_matricula SET estado='Retirado' WHERE id_detalle=?", [$iddet]);
        q('UPDATE grupo_curso SET cupo_disponible=LEAST(cupo_maximo,cupo_disponible+1) WHERE id_grupo=?', [$d['id_grupo']]);
        q('UPDATE matricula SET total_creditos=GREATEST(0,COALESCE(total_creditos,0)-?) WHERE id_matricula=?', [$d['creditos'], $d['id_matricula']]);
        q('UPDATE orden_pago SET monto=GREATEST(0,monto-?) WHERE id_matricula=?', [$d['creditos'] * PRECIO_CREDITO, $d['id_matricula']]);
        $ido = (int)valor('SELECT id_orden FROM orden_pago WHERE id_matricula=? LIMIT 1', [$d['id_matricula']]);
        if ($ido) recalcular_orden($ido);
        auditar('RETIRO', 'detalle_matricula', $iddet);
        $pdo->commit();
        return [true, 'Se retiró la asignatura ' . $d['codigo'] . '.'];
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
}

if (es_post()) {
    verificar_csrf();
    if (!$per) {
        flash('error', 'No hay un período con matrícula abierta en este momento.');
        redirigir('estudiante/matricula.php');
    }
    $accion = $_POST['accion'] ?? '';
    if ($accion === 'inscribir') [$ok, $msg] = inscribir($est, $per, (int)($_POST['id_grupo'] ?? 0));
    elseif ($accion === 'retirar') [$ok, $msg] = retirar($est, $per, (int)($_POST['id_detalle'] ?? 0));
    else { $ok = false; $msg = 'Acción no válida.'; }
    flash($ok ? 'ok' : 'error', $msg);
    redirigir('estudiante/matricula.php');
}

cabecera('Matrícula en línea', 'Año ' . $anio . ($per ? ' · Matrícula abierta: ' . $per['nombre'] . ' (' . fecha($per['inicio_matricula']) . ' al ' . fecha($per['fin_matricula']) . ')' : ''));
selector_anio($anio);
$anioAbierto = $per ? (int)date('Y', strtotime($per['fecha_inicio'])) : 0;
$mats = filas("SELECT m.*, pa.nombre AS periodo, pa.estado AS estado_periodo FROM matricula m JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo WHERE m.id_estudiante=? AND m.estado='Confirmada' AND YEAR(pa.fecha_inicio)=? ORDER BY pa.fecha_inicio", [$ide, $anio]);
$inscritosG = [];
foreach ($mats as $mat):
    $mias = filas("SELECT d.id_detalle, d.id_grupo, cu.codigo, cu.nombre, cu.creditos, g.codigo_grupo, n.nota_final FROM detalle_matricula d JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN curso cu ON cu.id_curso=g.id_curso LEFT JOIN v_nota_final n ON n.id_detalle=d.id_detalle WHERE d.id_matricula=? AND d.estado='Inscrito' ORDER BY cu.codigo", [$mat['id_matricula']]);
    $abierta = $mat['estado_periodo'] === 'Abierto' && $per && ventana_matricula_abierta($per);
    if ($abierta) foreach ($mias as $x) $inscritosG[$x['id_grupo']] = $x['id_detalle']; ?>
<div class="card"><h2>Matrícula <?= e($mat['periodo']) ?> · MAT-<?= date('Y', strtotime($mat['fecha_matricula'])) ?>-<?= str_pad((string)$mat['id_matricula'], 6, '0', STR_PAD_LEFT) ?> <?= chip_estado($mat['estado_periodo']) ?></h2>
 <div class="tabla"><table><tr><th>Código</th><th>Asignatura</th><th>Grupo</th><th class="num">Créditos</th><th class="num">Nota final</th><th></th></tr>
 <?php foreach ($mias as $m): ?><tr><td><?= e($m['codigo']) ?></td><td><?= e($m['nombre']) ?></td><td><?= e($m['codigo_grupo']) ?></td><td class="num"><?= (int)$m['creditos'] ?></td><td class="num"><?= nota($m['nota_final']) ?></td>
  <td><?php if ($abierta): ?><form class="inline" method="post" onsubmit="return confirm('¿Retirar esta asignatura?')"><?= campo_csrf() ?><input type="hidden" name="accion" value="retirar"><input type="hidden" name="id_detalle" value="<?= (int)$m['id_detalle'] ?>"><button class="btn peq rojo">Retirar</button></form><?php endif; ?></td></tr><?php endforeach; ?>
 <tr><td colspan="3"><b>Total de créditos</b></td><td class="num"><b><?= (int)$mat['total_creditos'] ?></b></td><td></td><td></td></tr></table></div>
 <p class="acciones"><a class="btn" href="comprobante.php?m=<?= (int)$mat['id_matricula'] ?>">Ver comprobante</a><a class="btn sec" href="pagos.php">Ir a pagos</a></p>
</div>
<?php endforeach; if (!$mats): ?><div class="aviso info">No tiene matrículas registradas en <?= $anio ?>.</div><?php endif; ?>
<?php
if (!$per): echo '<div class="aviso warn">No hay un período con matrícula abierta en este momento.</div>'; pie(); exit; endif;
if ($anioAbierto !== $anio): ?>
<div class="aviso info">La matrícula abierta es la del período <b><?= e($per['nombre']) ?></b> (año <?= $anioAbierto ?>). <a href="?anio=<?= $anioAbierto ?>">Ver la oferta de <?= $anioAbierto ?></a></div>
<?php pie(); exit; endif;
$idp = (int)$per['id_periodo'];
$oferta = filas("SELECT g.id_grupo, g.codigo_grupo, g.cupo_disponible, g.id_docente, cu.id_curso, cu.codigo, cu.nombre, cu.creditos, cu.ciclo, CONCAT(u.nombres,' ',u.apellidos) AS docente, (SELECT GROUP_CONCAT(CONCAT(h.dia_semana,' ',TIME_FORMAT(h.hora_inicio,'%H:%i'),'-',TIME_FORMAT(h.hora_fin,'%H:%i')) SEPARATOR ', ') FROM horario h WHERE h.id_grupo=g.id_grupo) AS horario FROM grupo_curso g JOIN curso cu ON cu.id_curso=g.id_curso LEFT JOIN docente d ON d.id_docente=g.id_docente LEFT JOIN usuario u ON u.id_usuario=d.id_usuario WHERE g.id_periodo=? AND cu.id_carrera=? ORDER BY cu.ciclo, cu.codigo", [$idp, $est['id_carrera']]);
?>
<div class="card"><h2>Oferta y selección de asignaturas · <?= e($per['nombre']) ?></h2><div class="tabla"><table>
<tr><th>Código</th><th>Asignatura</th><th>Grupo</th><th>Docente</th><th>Horario</th><th class="num">Cr.</th><th class="num">Cupos</th><th>Estado</th></tr>
<?php foreach ($oferta as $o):
    $ya = isset($inscritosG[$o['id_grupo']]);
    $pend = $ya ? [] : prereq_pendientes($ide, (int)$o['id_curso']);
    $apro = !$ya && curso_aprobado($ide, (int)$o['id_curso']);
    if ($ya) $estado = chip('Inscrito', 'ok');
    elseif ($apro) $estado = chip('Aprobada', 'ok');
    elseif (!$o['id_docente']) $estado = chip('Sin docente', 'gris');
    elseif ((int)$o['cupo_disponible'] <= 0) $estado = chip('Sin cupo', 'mal');
    elseif ($pend) $estado = chip('Prerreq.: ' . implode(', ', $pend), 'mal');
    else $estado = null; ?>
 <tr><td><?= e($o['codigo']) ?></td><td><?= e($o['nombre']) ?></td><td><?= e($o['codigo_grupo']) ?></td><td><?= e($o['docente'] ?: 'Por asignar') ?></td><td><?= e($o['horario'] ?: '—') ?></td><td class="num"><?= (int)$o['creditos'] ?></td><td class="num"><?= (int)$o['cupo_disponible'] ?></td>
 <td><?php if ($estado): echo $estado; else: ?>
  <form class="inline" method="post"><?= campo_csrf() ?><input type="hidden" name="accion" value="inscribir"><input type="hidden" name="id_grupo" value="<?= (int)$o['id_grupo'] ?>"><button class="btn peq">Inscribir</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></table></div>
<p class="muted">El sistema valida prerrequisitos, cupo y choques de horario al inscribir. Cada crédito cuesta <?= money(PRECIO_CREDITO) ?> y se agrega a su orden de pago.</p></div>
<?php pie();
