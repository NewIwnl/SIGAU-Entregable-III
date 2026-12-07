<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_EST);
$est = est_actual(); $ide = (int)$est['id_estudiante'];
$anio = anio_sel();
$per = periodo_abierto();
$inscritas = (int)valor("SELECT COUNT(*) FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo WHERE m.id_estudiante=? AND YEAR(pa.fecha_inicio)=? AND m.estado='Confirmada' AND d.estado='Inscrito'", [$ide, $anio]);
$prom = valor("SELECT AVG(n.nota_final) FROM v_nota_final n JOIN detalle_matricula d ON d.id_detalle=n.id_detalle JOIN matricula m ON m.id_matricula=d.id_matricula JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo WHERE m.id_estudiante=? AND YEAR(pa.fecha_inicio)=? AND d.estado='Inscrito' AND n.nota_final IS NOT NULL", [$ide, $anio]);
$apr = creditos_aprobados($ide);
$tot = max(1, (int)$est['creditos_totales']);
$saldo = saldo_estudiante($ide, $anio);
$horario = filas("SELECT pa.nombre AS periodo, h.dia_semana, h.hora_inicio, h.hora_fin, h.modalidad, cu.nombre FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN curso cu ON cu.id_curso=g.id_curso JOIN horario h ON h.id_grupo=g.id_grupo WHERE m.id_estudiante=? AND YEAR(pa.fecha_inicio)=? AND m.estado='Confirmada' AND d.estado='Inscrito' ORDER BY pa.fecha_inicio, FIELD(h.dia_semana,'Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'), h.hora_inicio", [$ide, $anio]);
$avisos = avisos_usuario(usuario()['id']);
cabecera('Panel del estudiante', 'Bienvenido, ' . usuario()['nombres'] . ' · Año ' . $anio);
selector_anio($anio);
?>
<div class="kpis">
 <div class="kpi"><b><?= $inscritas ?></b><span>Asignaturas matriculadas en <?= $anio ?></span></div>
 <div class="kpi"><b><?= nota($prom === null ? null : round((float)$prom, 1)) ?></b><span>Promedio de <?= $anio ?></span></div>
 <div class="kpi"><b><?= round(100 * $apr / $tot) ?>%</b><span>Avance de la carrera (<?= $apr ?>/<?= (int)$est['creditos_totales'] ?> créditos)</span></div>
 <div class="kpi"><b class="<?= $saldo > 0 ? 'rojo' : 'verde' ?>"><?= money($saldo) ?></b><span>Saldo pendiente de <?= $anio ?></span></div>
</div>
<div class="grid2">
 <div class="card"><h2>Horario de clases <?= $anio ?></h2><div class="tabla"><table>
  <tr><th>Período</th><th>Día</th><th>Hora</th><th>Asignatura</th><th>Modalidad</th></tr>
  <?php foreach ($horario as $h): ?><tr><td><?= e($h['periodo']) ?></td><td><?= e($h['dia_semana']) ?></td><td><?= hora($h['hora_inicio']) ?> – <?= hora($h['hora_fin']) ?></td><td><?= e($h['nombre']) ?></td><td><?= chip($h['modalidad']) ?></td></tr><?php endforeach; ?>
  <?php if (!$horario): ?><tr><td colspan="5" class="muted">No tiene asignaturas matriculadas en <?= $anio ?>.</td></tr><?php endif; ?>
 </table></div></div>
 <div>
  <div class="card"><h2>Avisos</h2><ul class="lista">
   <?php foreach ($avisos as $a): ?><li><?= chip($a['canal'] === 'Correo' ? 'Correo' : 'Portal') ?> <b><?= e($a['asunto']) ?></b><br><span class="muted"><?= e($a['mensaje']) ?></span></li><?php endforeach; ?>
   <?php if ($per): ?><li><?= chip('Info') ?> La matrícula del período <?= e($per['nombre']) ?> cierra el <?= fecha($per['fin_matricula']) ?></li><?php endif; ?>
  </ul></div>
  <div class="card"><h2>Accesos rápidos</h2><div class="acciones" style="flex-direction:column;align-items:stretch">
   <a class="btn" href="matricula.php">Matricular asignaturas</a><a class="btn sec" href="certificados.php">Solicitar certificado</a><a class="btn sec" href="pagos.php">Ver estado de cuenta</a>
  </div></div>
 </div>
</div>
<?php pie();
