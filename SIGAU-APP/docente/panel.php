<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_DOC);
$doc = doc_actual(); $idd = (int)$doc['id_docente'];
$anio = anio_sel();
$grupos = filas("SELECT g.id_grupo, g.codigo_grupo, cu.codigo, cu.nombre, pa.nombre AS periodo, pa.estado AS estado_periodo, (SELECT COUNT(*) FROM detalle_matricula d WHERE d.id_grupo=g.id_grupo AND d.estado='Inscrito') AS inscritos, (SELECT GROUP_CONCAT(CONCAT(h.dia_semana,' ',TIME_FORMAT(h.hora_inicio,'%H:%i'),'-',TIME_FORMAT(h.hora_fin,'%H:%i')) SEPARATOR ', ') FROM horario h WHERE h.id_grupo=g.id_grupo) AS horario FROM grupo_curso g JOIN curso cu ON cu.id_curso=g.id_curso JOIN periodo_academico pa ON pa.id_periodo=g.id_periodo WHERE g.id_docente=? AND YEAR(pa.fecha_inicio)=? ORDER BY pa.fecha_inicio DESC, cu.codigo", [$idd, $anio]);
$estudiantes = array_sum(array_column($grupos, 'inscritos'));
$notas = (int)valor("SELECT COUNT(*) FROM calificacion c JOIN detalle_matricula d ON d.id_detalle=c.id_detalle JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN periodo_academico pa ON pa.id_periodo=g.id_periodo WHERE g.id_docente=? AND YEAR(pa.fecha_inicio)=?", [$idd, $anio]);
$anuncios = (int)valor("SELECT COUNT(*) FROM anuncio a JOIN grupo_curso g ON g.id_grupo=a.id_grupo JOIN periodo_academico pa ON pa.id_periodo=g.id_periodo WHERE g.id_docente=? AND YEAR(pa.fecha_inicio)=?", [$idd, $anio]);
cabecera('Panel del docente', 'Bienvenido, ' . (usuario()['nombres'] ?? '') . ' · ' . ($doc['codigo_docente'] ?? '') . ' · ' . ($doc['especialidad'] ?? '') . ' · Año ' . $anio);
selector_anio($anio);
?>
<div class="kpis">
 <div class="kpi"><b><?= count($grupos) ?></b><span>Grupos en <?= $anio ?></span></div>
 <div class="kpi"><b><?= (int)$estudiantes ?></b><span>Estudiantes inscritos en <?= $anio ?></span></div>
 <div class="kpi"><b><?= $notas ?></b><span>Calificaciones registradas</span></div>
 <div class="kpi"><b><?= $anuncios ?></b><span>Anuncios publicados</span></div>
</div>
<div class="card"><h2>Mis cursos</h2><div class="tabla"><table>
<tr><th>Período</th><th>Código</th><th>Asignatura</th><th>Grupo</th><th>Horario</th><th class="num">Inscritos</th><th></th></tr>
<?php foreach ($grupos as $g): ?><tr><td><?= e($g['periodo']) ?> <?= chip_estado($g['estado_periodo']) ?></td><td><?= e($g['codigo']) ?></td><td><?= e($g['nombre']) ?></td><td><?= e($g['codigo_grupo']) ?></td><td><?= e($g['horario'] ?: '—') ?></td><td class="num"><?= (int)$g['inscritos'] ?></td>
<td class="acciones"><a class="btn peq" href="calificaciones.php?grupo=<?= (int)$g['id_grupo'] ?>">Calificaciones</a><a class="btn peq sec" href="asistencia.php?grupo=<?= (int)$g['id_grupo'] ?>">Asistencia</a></td></tr><?php endforeach; ?>
<?php if (!$grupos): ?><tr><td colspan="7" class="muted">No tiene grupos asignados en <?= $anio ?>.</td></tr><?php endif; ?></table></div></div>
<?php pie();
