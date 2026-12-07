<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_ACA);
$per = periodo_abierto();
$idp = $per ? (int)$per['id_periodo'] : 0;
$est = (int)valor("SELECT COUNT(*) FROM estudiante WHERE estado_academico='Activo'");
$grp = (int)valor('SELECT COUNT(*) FROM grupo_curso WHERE id_periodo=?', [$idp]);
$sinDoc = (int)valor('SELECT COUNT(*) FROM grupo_curso WHERE id_periodo=? AND id_docente IS NULL', [$idp]);
$prom = valor('SELECT ROUND(AVG(n.nota_final),1) FROM v_nota_final n JOIN detalle_matricula d ON d.id_detalle=n.id_detalle JOIN grupo_curso g ON g.id_grupo=d.id_grupo WHERE g.id_periodo=?', [$idp]);
$pend = (int)valor("SELECT COUNT(*) FROM certificado WHERE estado='Solicitado'");
$bloq = (int)valor("SELECT COUNT(*) FROM usuario WHERE estado='Bloqueado'");
$ult = filas('SELECT a.*, u.nombres, u.apellidos FROM auditoria a JOIN usuario u ON u.id_usuario=a.id_usuario ORDER BY a.fecha_hora DESC, a.id_auditoria DESC LIMIT 8');
cabecera('Panel académico', 'Bienvenida, ' . (usuario()['nombres'] ?? '') . ($per ? ' · Período abierto ' . $per['nombre'] : ' · No hay período abierto'));
?>
<div class="kpis">
 <div class="kpi"><b><?= $est ?></b><span>Estudiantes activos</span></div>
 <div class="kpi"><b><?= $grp ?></b><span>Grupos del período</span></div>
 <div class="kpi"><b><?= nota($prom) ?></b><span>Promedio académico</span></div>
 <div class="kpi"><b class="<?= $pend ? 'rojo' : '' ?>"><?= $pend ?></b><span>Certificados por emitir</span></div>
</div>
<?php if ($sinDoc): ?><div class="aviso warn"><?= $sinDoc ?> grupo(s) del período abierto no tienen docente asignado. <a href="periodos.php">Asignar docentes</a></div><?php endif; ?>
<?php if ($bloq): ?><div class="aviso warn"><?= $bloq ?> cuenta(s) bloqueada(s). <a href="usuarios.php">Revisar usuarios</a></div><?php endif; ?>
<div class="card"><h2>Actividad reciente (auditoría)</h2><div class="tabla"><table><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Entidad</th><th>IP</th></tr>
<?php foreach ($ult as $a): ?><tr><td><?= fecha_hora($a['fecha_hora']) ?></td><td><?= e($a['nombres'] . ' ' . $a['apellidos']) ?></td><td><?= e($a['accion']) ?></td><td><?= e($a['entidad']) ?></td><td><?= e($a['ip_origen']) ?></td></tr><?php endforeach; ?></table></div></div>
<?php pie();
