<?php
require __DIR__ . '/../includes/init.php';
requiere_rol(R_DOC);
$doc = doc_actual();
$anio = anio_sel();
$rows = filas("SELECT pa.nombre AS periodo, h.*, cu.codigo, cu.nombre, g.codigo_grupo FROM horario h JOIN grupo_curso g ON g.id_grupo=h.id_grupo JOIN curso cu ON cu.id_curso=g.id_curso JOIN periodo_academico pa ON pa.id_periodo=g.id_periodo WHERE g.id_docente=? AND YEAR(pa.fecha_inicio)=? ORDER BY pa.fecha_inicio, FIELD(h.dia_semana,'Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'), h.hora_inicio", [$doc['id_docente'], $anio]);
function url_sesion_segura($enl) {
    if (!is_string($enl) || $enl === '') return null;
    foreach (["\r", "\n", "\t", " ", '"', "'", "<", ">"] as $bad) {
        if (strpos($enl, $bad) !== false) return null;
    }
    $p = parse_url($enl);
    $esq = strtolower($p['scheme'] ?? '');
    if (!in_array($esq, ['http', 'https'], true) || empty($p['host'])) return null;
    return $enl;
}
cabecera('Mi horario', 'Sesiones de ' . $anio);
selector_anio($anio);
?>
<div class="card"><div class="tabla"><table><tr><th>Período</th><th>Día</th><th>Hora</th><th>Asignatura</th><th>Grupo</th><th>Modalidad</th><th>Enlace</th></tr>
<?php foreach ($rows as $r): $safeUrl = url_sesion_segura($r['enlace_sesion'] ?? ''); ?><tr><td><?= e($r['periodo']) ?></td><td><?= e($r['dia_semana']) ?></td><td><?= hora($r['hora_inicio']) ?> – <?= hora($r['hora_fin']) ?></td><td><?= e($r['codigo'] . ' ' . $r['nombre']) ?></td><td><?= e($r['codigo_grupo']) ?></td><td><?= chip($r['modalidad']) ?></td><td><?= $safeUrl ? '<a target="_blank" rel="noopener noreferrer" href="' . e($safeUrl) . '">Abrir sesión</a>' : '—' ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="muted">No tiene sesiones programadas en <?= $anio ?>.</td></tr><?php endif; ?></table></div></div>
<?php pie();
