<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_ACA);
$DIAS = ['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'];
$ESTADOS_P = ['Planificado','Abierto','Cerrado'];
$MODS = ['Videoconferencia','Asincrónica'];

function conflicto_docente(int $idd, int $idp, int $idgExcluir, string $dia, string $ini, string $fin): bool {
    return (int)valor("SELECT COUNT(*) FROM grupo_curso g JOIN horario h ON h.id_grupo=g.id_grupo WHERE g.id_docente=? AND g.id_periodo=? AND g.id_grupo<>? AND h.dia_semana=? AND h.hora_inicio<? AND h.hora_fin>?", [$idd, $idp, $idgExcluir, $dia, $fin, $ini]) > 0;
}
function estado_oferta(array $g): string {
    if (!$g['id_docente']) return 'Sin docente asignado';
    foreach (filas('SELECT * FROM horario WHERE id_grupo=?', [$g['id_grupo']]) as $h)
        if (conflicto_docente((int)$g['id_docente'], (int)$g['id_periodo'], (int)$g['id_grupo'], $h['dia_semana'], $h['hora_inicio'], $h['hora_fin'])) return 'Conflicto de docente';
    return 'Sin conflicto';
}
function enlace_seguro(string $enl) {
    if ($enl === '') return null;
    if (mb_strlen($enl) > 255) return false;
    foreach (["\r", "\n", "\t", " ", '"', "'", "<", ">"] as $bad) {
        if (strpos($enl, $bad) !== false) return false;
    }
    $partes = parse_url($enl);
    $esq = strtolower($partes['scheme'] ?? '');
    if (!in_array($esq, ['http', 'https'], true) || empty($partes['host'])) return false;
    return $enl;
}
function hora_valida(string $h): bool {
    return (bool)preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $h);
}
function fecha_valida(string $f): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) return false;
    [$y, $m, $d] = array_map('intval', explode('-', $f));
    return checkdate($m, $d, $y);
}

$errP = []; $errG = []; $oldP = []; $oldG = [];
$periodos = filas('SELECT * FROM periodo_academico ORDER BY fecha_inicio DESC');
$idp = (int)($_GET['periodo'] ?? 0);
if (!$idp) { $ab = periodo_abierto(); $idp = $ab ? (int)$ab['id_periodo'] : (int)($periodos[0]['id_periodo'] ?? 0); }

if (es_post()) {
    verificar_csrf();
    $acc = (string)($_POST['accion'] ?? '');
    if ($acc === 'periodo') {
        $oldP = $_POST;
        $id = (int)($_POST['id_periodo'] ?? 0);
        $nom = trim((string)($_POST['nombre'] ?? '')); $fi = (string)($_POST['fecha_inicio'] ?? ''); $ff = (string)($_POST['fecha_fin'] ?? '');
        $mi = (string)($_POST['inicio_matricula'] ?? ''); $mf = (string)($_POST['fin_matricula'] ?? ''); $est = (string)($_POST['estado'] ?? 'Planificado');
        if ($nom === '' || mb_strlen($nom) > 50) $errP['nombre'] = 'Obligatorio (máx. 50 caracteres).';
        elseif ((int)valor('SELECT COUNT(*) FROM periodo_academico WHERE nombre=? AND id_periodo<>?', [$nom, $id]) > 0) $errP['nombre'] = 'Ya existe un período con ese nombre.';
        if (!fecha_valida($fi) || !fecha_valida($ff) || $ff <= $fi) $errP['fecha_fin'] = 'La fecha de fin debe ser posterior al inicio.';
        if (!fecha_valida($mi) || !fecha_valida($mf) || $mf < $mi) $errP['fin_matricula'] = 'El cierre de matrícula no puede ser anterior a su apertura.';
        if (!in_array($est, $ESTADOS_P, true)) $errP['estado'] = 'Estado no válido.';
        if (!$errP) {
            $pdo = db(); $pdo->beginTransaction();
            try {
                if ($est === 'Abierto') {
                    q("UPDATE periodo_academico SET estado='Cerrado' WHERE estado='Abierto' AND id_periodo<>?", [$id]);
                }
                if ($id) {
                    $existeP = (int)valor('SELECT COUNT(*) FROM periodo_academico WHERE id_periodo=?', [$id]);
                    if ($existeP === 0) { $pdo->rollBack(); flash('error', 'Período no encontrado.'); redirigir('academico/periodos.php?periodo=' . $idp); }
                    q('UPDATE periodo_academico SET nombre=?, fecha_inicio=?, fecha_fin=?, inicio_matricula=?, fin_matricula=?, estado=? WHERE id_periodo=?', [$nom, $fi, $ff, $mi, $mf, $est, $id]);
                    auditar('EDITAR_PERIODO', 'periodo_academico', $id);
                } else {
                    q('INSERT INTO periodo_academico (nombre,fecha_inicio,fecha_fin,inicio_matricula,fin_matricula,estado) VALUES (?,?,?,?,?,?)', [$nom, $fi, $ff, $mi, $mf, $est]);
                    $id = id_insertado();
                    auditar('CREAR_PERIODO', 'periodo_academico', $id);
                }
                $pdo->commit();
                flash('ok', 'Período guardado.');
                redirigir('academico/periodos.php?periodo=' . $id);
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        }
        flash('error', 'Revise los campos del período.');
    } elseif ($acc === 'grupo') {
        $oldG = $_POST;
        $idc = (int)($_POST['id_curso'] ?? 0); $cod = trim((string)($_POST['codigo_grupo'] ?? '')); $idd = (int)($_POST['id_docente'] ?? 0) ?: null;
        $cupo = (int)($_POST['cupo_maximo'] ?? 0);
        $dia = (string)($_POST['dia_semana'] ?? ''); $hi = trim((string)($_POST['hora_inicio'] ?? '')); $hf = trim((string)($_POST['hora_fin'] ?? ''));
        $mod = (string)($_POST['modalidad'] ?? 'Videoconferencia'); $enlRaw = trim((string)($_POST['enlace_sesion'] ?? ''));
        $enl = enlace_seguro($enlRaw);
        if ($idp <= 0 || !(int)valor('SELECT COUNT(*) FROM periodo_academico WHERE id_periodo=?', [$idp])) $errG['id_curso'] = 'Seleccione un período válido.';
        if (!(int)valor('SELECT COUNT(*) FROM curso WHERE id_curso=?', [$idc])) $errG['id_curso'] = 'Seleccione un curso.';
        if ($cod === '' || mb_strlen($cod) > 10) $errG['codigo_grupo'] = 'Obligatorio (máx. 10 caracteres).';
        elseif ((int)valor('SELECT COUNT(*) FROM grupo_curso WHERE id_curso=? AND id_periodo=? AND codigo_grupo=?', [$idc, $idp, $cod]) > 0) $errG['codigo_grupo'] = 'Ese grupo ya existe para el curso en este período.';
        if ($idd && !(int)valor("SELECT COUNT(*) FROM docente d JOIN usuario u ON u.id_usuario=d.id_usuario WHERE d.id_docente=? AND u.estado='Activo'", [$idd])) $errG['id_docente'] = 'Docente no válido.';
        if ($cupo < 1 || $cupo > 500) $errG['cupo_maximo'] = 'Cupo entre 1 y 500.';
        if (!in_array($dia, $DIAS, true)) $errG['dia_semana'] = 'Seleccione el día.';
        if (!hora_valida($hi) || !hora_valida($hf) || strtotime('1970-01-01 ' . $hf) <= strtotime('1970-01-01 ' . $hi)) $errG['hora_fin'] = 'La hora de fin debe ser posterior al inicio.';
        if (!in_array($mod, $MODS, true)) $errG['modalidad'] = 'Modalidad no válida.';
        if ($enl === false) $errG['enlace_sesion'] = 'El enlace debe ser una URL http o https válida.';
        if (!$errG && $idd && conflicto_docente($idd, $idp, 0, $dia, $hi, $hf)) $errG['id_docente'] = 'Conflicto de docente: ya tiene otro grupo a esa hora.';
        if (!$errG) {
            $pdo = db(); $pdo->beginTransaction();
            try {
                q('INSERT INTO grupo_curso (id_curso,id_periodo,id_docente,codigo_grupo,cupo_maximo,cupo_disponible) VALUES (?,?,?,?,?,?)', [$idc, $idp, $idd, $cod, $cupo, $cupo]);
                $idg = id_insertado();
                q('INSERT INTO horario (id_grupo,dia_semana,hora_inicio,hora_fin,modalidad,enlace_sesion) VALUES (?,?,?,?,?,?)', [$idg, $dia, $hi, $hf, $mod, $enl]);
                auditar('CREAR_GRUPO', 'grupo_curso', $idg);
                $pdo->commit();
            } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
            flash('ok', 'Grupo creado.');
            redirigir('academico/periodos.php?periodo=' . $idp);
        }
        flash('error', 'Revise los campos del grupo.');
    } elseif ($acc === 'editar_grupo') {
        $idg = (int)($_POST['id_grupo'] ?? 0);
        $idd = (int)($_POST['id_docente'] ?? 0) ?: null; $cupo = (int)($_POST['cupo_maximo'] ?? 0);
        $pdo = db(); $pdo->beginTransaction();
        try {
            $g = fila('SELECT * FROM grupo_curso WHERE id_grupo=? FOR UPDATE', [$idg]);
            $insc = (int)valor("SELECT COUNT(*) FROM detalle_matricula WHERE id_grupo=? AND estado='Inscrito'", [$idg]);
            if (!$g) { $pdo->rollBack(); flash('error', 'Grupo no encontrado.'); }
            elseif ($cupo < max(1, $insc) || $cupo > 500) { $pdo->rollBack(); flash('error', 'El cupo debe estar entre ' . max(1, $insc) . ' y 500.'); }
            elseif ($idd && !(int)valor("SELECT COUNT(*) FROM docente d JOIN usuario u ON u.id_usuario=d.id_usuario WHERE d.id_docente=? AND u.estado='Activo'", [$idd])) { $pdo->rollBack(); flash('error', 'Docente no válido.'); }
            else {
                $conf = false;
                if ($idd) foreach (filas('SELECT * FROM horario WHERE id_grupo=?', [$idg]) as $h) if (conflicto_docente($idd, (int)$g['id_periodo'], $idg, $h['dia_semana'], $h['hora_inicio'], $h['hora_fin'])) $conf = true;
                if ($conf) { $pdo->rollBack(); flash('error', 'Conflicto de docente: ya tiene otro grupo a la misma hora.'); }
                else {
                    q('UPDATE grupo_curso SET id_docente=?, cupo_maximo=?, cupo_disponible=? WHERE id_grupo=?', [$idd, $cupo, max(0, $cupo - $insc), $idg]);
                    auditar('EDITAR_GRUPO', 'grupo_curso', $idg);
                    $pdo->commit();
                    flash('ok', 'Grupo actualizado.');
                }
            }
            $redirP = (int)($g['id_periodo'] ?? $idp);
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        redirigir('academico/periodos.php?periodo=' . $redirP);
    } elseif ($acc === 'borrar_grupo') {
        $idg = (int)($_POST['id_grupo'] ?? 0);
        $pdo = db(); $pdo->beginTransaction();
        try {
            if (!(int)valor('SELECT COUNT(*) FROM grupo_curso WHERE id_grupo=? FOR UPDATE', [$idg])) { $pdo->rollBack(); flash('error', 'Grupo no encontrado.'); }
            elseif ((int)valor('SELECT COUNT(*) FROM detalle_matricula WHERE id_grupo=?', [$idg]) > 0) { $pdo->rollBack(); flash('error', 'No se puede eliminar: el grupo tiene inscripciones (conservan su historial).'); }
            else {
                q('DELETE FROM anuncio WHERE id_grupo=?', [$idg]); q('DELETE FROM horario WHERE id_grupo=?', [$idg]); q('DELETE FROM grupo_curso WHERE id_grupo=?', [$idg]);
                auditar('ELIMINAR_GRUPO', 'grupo_curso', $idg);
                $pdo->commit();
                flash('ok', 'Grupo eliminado.');
            }
        } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $ex; }
        redirigir('academico/periodos.php?periodo=' . $idp);
    }
}
$editar = null;
if (isset($_GET['editar'])) $editar = fila('SELECT * FROM periodo_academico WHERE id_periodo=?', [(int)$_GET['editar']]);
$fp = $oldP ?: ($editar ?: []);
$grupos = $idp ? filas("SELECT g.*, cu.codigo, cu.nombre, CONCAT(u.nombres,' ',u.apellidos) AS docente, (SELECT COUNT(*) FROM detalle_matricula d WHERE d.id_grupo=g.id_grupo AND d.estado='Inscrito') AS inscritos, (SELECT GROUP_CONCAT(CONCAT(h.dia_semana,' ',TIME_FORMAT(h.hora_inicio,'%H:%i'),'-',TIME_FORMAT(h.hora_fin,'%H:%i')) SEPARATOR ', ') FROM horario h WHERE h.id_grupo=g.id_grupo) AS horario FROM grupo_curso g JOIN curso cu ON cu.id_curso=g.id_curso LEFT JOIN docente d ON d.id_docente=g.id_docente LEFT JOIN usuario u ON u.id_usuario=d.id_usuario WHERE g.id_periodo=? ORDER BY cu.codigo, g.codigo_grupo", [$idp]) : [];
$cursos = filas('SELECT id_curso, codigo, nombre FROM curso ORDER BY codigo');
$docentes = filas("SELECT d.id_docente, CONCAT(u.nombres,' ',u.apellidos) AS nombre, d.especialidad FROM docente d JOIN usuario u ON u.id_usuario=d.id_usuario WHERE u.estado='Activo' ORDER BY u.apellidos");
function ce(array $e, string $k): string { return isset($e[$k]) ? '<div class="err">' . e($e[$k]) . '</div>' : ''; }
function cl(array $e, string $k): string { return isset($e[$k]) ? 'error' : ''; }
cabecera('Períodos y oferta', 'Cree períodos, configure grupos, docentes, horarios y cupos');
?>
<div class="grid2">
<div class="card"><h2>Períodos académicos</h2><div class="tabla"><table><tr><th>Período</th><th>Clases</th><th>Matrícula</th><th>Estado</th><th></th></tr>
<?php foreach ($periodos as $p): ?><tr><td><b><?= e($p['nombre']) ?></b></td><td><?= fecha($p['fecha_inicio']) ?> – <?= fecha($p['fecha_fin']) ?></td><td><?= fecha($p['inicio_matricula']) ?> – <?= fecha($p['fin_matricula']) ?></td><td><?= chip_estado($p['estado']) ?></td>
<td class="acciones"><a class="btn peq sec" href="?periodo=<?= (int)$p['id_periodo'] ?>">Ver oferta</a><a class="btn peq sec" href="?editar=<?= (int)$p['id_periodo'] ?>&periodo=<?= $idp ?>">Editar</a></td></tr><?php endforeach; ?></table></div></div>
<form method="post" class="card"><?= campo_csrf() ?><input type="hidden" name="accion" value="periodo"><input type="hidden" name="id_periodo" value="<?= (int)($fp['id_periodo'] ?? 0) ?>">
 <h2><?= !empty($fp['id_periodo']) ? 'Editar período' : 'Nuevo período' ?></h2>
 <label>Nombre (ej. 2027-II)</label><input type="text" name="nombre" value="<?= e($fp['nombre'] ?? '') ?>" class="<?= cl($errP, 'nombre') ?>"><?= ce($errP, 'nombre') ?>
 <div class="fila"><div><label>Inicio de clases</label><input type="date" name="fecha_inicio" value="<?= e($fp['fecha_inicio'] ?? '') ?>"></div><div><label>Fin de clases</label><input type="date" name="fecha_fin" value="<?= e($fp['fecha_fin'] ?? '') ?>" class="<?= cl($errP, 'fecha_fin') ?>"></div></div><?= ce($errP, 'fecha_fin') ?>
 <div class="fila"><div><label>Abre matrícula</label><input type="date" name="inicio_matricula" value="<?= e($fp['inicio_matricula'] ?? '') ?>"></div><div><label>Cierra matrícula</label><input type="date" name="fin_matricula" value="<?= e($fp['fin_matricula'] ?? '') ?>" class="<?= cl($errP, 'fin_matricula') ?>"></div></div><?= ce($errP, 'fin_matricula') ?>
 <label>Estado</label><select name="estado"><?php foreach ($ESTADOS_P as $s): ?><option <?= ($fp['estado'] ?? 'Planificado') === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select>
 <p><button class="btn" type="submit">Guardar período</button> <?php if (!empty($fp['id_periodo'])): ?><a class="btn sec" href="periodos.php?periodo=<?= $idp ?>">Cancelar</a><?php endif; ?></p></form>
</div>

<?php if ($idp): $pn = ''; foreach ($periodos as $p) if ((int)$p['id_periodo'] === $idp) $pn = $p['nombre']; ?>
<div class="card"><h2>Oferta del período <?= e($pn) ?></h2><div class="tabla"><table>
<tr><th>Código</th><th>Asignatura</th><th>Grupo</th><th>Horario</th><th>Docente</th><th>Cupo máx.</th><th class="num">Inscritos</th><th>Estado de la oferta</th><th></th></tr>
<?php foreach ($grupos as $g): ?><tr><td><?= e($g['codigo']) ?></td><td><?= e($g['nombre']) ?></td><td><?= e($g['codigo_grupo']) ?></td><td><?= e($g['horario'] ?: '—') ?></td>
<td><select name="id_docente" form="f<?= (int)$g['id_grupo'] ?>" style="height:32px"><option value="0">— Sin docente —</option><?php foreach ($docentes as $d): ?><option value="<?= (int)$d['id_docente'] ?>" <?= (int)$g['id_docente'] === (int)$d['id_docente'] ? 'selected' : '' ?>><?= e($d['nombre']) ?></option><?php endforeach; ?></select></td>
<td><input type="number" name="cupo_maximo" form="f<?= (int)$g['id_grupo'] ?>" value="<?= (int)$g['cupo_maximo'] ?>" min="1" max="500" style="width:80px;height:32px"></td>
<td class="num"><?= (int)$g['inscritos'] ?></td><td><?= chip_estado(estado_oferta($g)) ?></td>
<td class="acciones"><button class="btn peq" form="f<?= (int)$g['id_grupo'] ?>">Guardar</button>
<?php if ((int)$g['inscritos'] === 0): ?><form class="inline" method="post" onsubmit="return confirm('¿Eliminar este grupo?')"><?= campo_csrf() ?><input type="hidden" name="accion" value="borrar_grupo"><input type="hidden" name="id_grupo" value="<?= (int)$g['id_grupo'] ?>"><button class="btn peq rojo">Eliminar</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$grupos): ?><tr><td colspan="9" class="muted">Este período aún no tiene grupos.</td></tr><?php endif; ?></table></div>
<?php foreach ($grupos as $g): ?><form method="post" id="f<?= (int)$g['id_grupo'] ?>"><?= campo_csrf() ?><input type="hidden" name="accion" value="editar_grupo"><input type="hidden" name="id_grupo" value="<?= (int)$g['id_grupo'] ?>"></form><?php endforeach; ?></div>

<form method="post" class="card"><?= campo_csrf() ?><input type="hidden" name="accion" value="grupo"><h2>Agregar grupo a <?= e($pn) ?></h2>
<div class="fila">
 <div><label>Curso</label><select name="id_curso" class="<?= cl($errG, 'id_curso') ?>"><?php foreach ($cursos as $c): ?><option value="<?= (int)$c['id_curso'] ?>" <?= (int)($oldG['id_curso'] ?? 0) === (int)$c['id_curso'] ? 'selected' : '' ?>><?= e($c['codigo'] . ' · ' . $c['nombre']) ?></option><?php endforeach; ?></select><?= ce($errG, 'id_curso') ?></div>
 <div><label>Grupo (ej. A1)</label><input type="text" name="codigo_grupo" maxlength="10" value="<?= e($oldG['codigo_grupo'] ?? '') ?>" class="<?= cl($errG, 'codigo_grupo') ?>"><?= ce($errG, 'codigo_grupo') ?></div>
 <div><label>Docente</label><select name="id_docente" class="<?= cl($errG, 'id_docente') ?>"><option value="0">— Por asignar —</option><?php foreach ($docentes as $d): ?><option value="<?= (int)$d['id_docente'] ?>" <?= (int)($oldG['id_docente'] ?? 0) === (int)$d['id_docente'] ? 'selected' : '' ?>><?= e($d['nombre'] . ' (' . $d['especialidad'] . ')') ?></option><?php endforeach; ?></select><?= ce($errG, 'id_docente') ?></div>
 <div><label>Cupo máximo</label><input type="number" name="cupo_maximo" min="1" max="500" value="<?= e($oldG['cupo_maximo'] ?? 40) ?>" class="<?= cl($errG, 'cupo_maximo') ?>"><?= ce($errG, 'cupo_maximo') ?></div>
</div><div class="fila">
 <div><label>Día</label><select name="dia_semana" class="<?= cl($errG, 'dia_semana') ?>"><?php foreach ($DIAS as $d): ?><option <?= ($oldG['dia_semana'] ?? '') === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></select></div>
 <div><label>Hora inicio</label><input type="time" name="hora_inicio" value="<?= e($oldG['hora_inicio'] ?? '19:00') ?>"></div>
 <div><label>Hora fin</label><input type="time" name="hora_fin" value="<?= e($oldG['hora_fin'] ?? '21:00') ?>" class="<?= cl($errG, 'hora_fin') ?>"><?= ce($errG, 'hora_fin') ?></div>
 <div><label>Modalidad</label><select name="modalidad"><?php foreach ($MODS as $m): ?><option <?= ($oldG['modalidad'] ?? '') === $m ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?></select></div>
 <div><label>Enlace de la sesión</label><input type="text" name="enlace_sesion" value="<?= e($oldG['enlace_sesion'] ?? '') ?>" placeholder="https://meet..." class="<?= cl($errG, 'enlace_sesion') ?>"><?= ce($errG, 'enlace_sesion') ?></div>
</div><p><button class="btn" type="submit">Agregar grupo</button></p></form>
<?php endif; pie();
