<?php
require __DIR__ . '/includes/init.php';
requiere_login();

$u = usuario();
$rol = (int)$u['rol'];
$panelUrl = url([R_EST => 'estudiante/panel.php', R_DOC => 'docente/panel.php', R_ACA => 'academico/panel.php', R_FIN => 'financiero/panel.php'][$rol] ?? 'estudiante/panel.php');
$ab = periodo_abierto();
$avisos = avisos_usuario((int)$u['id'], 5);
$nombre = trim(($u['nombres'] ?? '') . ' ' . ($u['apellidos'] ?? ''));

$bgHero = '';
if (is_file(__DIR__ . '/assets/img/login_campus.jpg')) {
    $bgUrl = e(url('assets/img/login_campus.jpg'));
    $bgHero = ' style="background-image: linear-gradient(100deg, rgba(15, 41, 66, 0.94) 0%, rgba(27, 67, 107, 0.86) 58%, rgba(15, 41, 66, 0.65) 100%), url(\'' . $bgUrl . '\');"';
}
cabecera('Inicio institucional', 'Portal de bienvenida, avisos oficiales y accesos directos de la Universidad de Panamá');
?>

<section class="home-banner"<?= $bgHero ?>>
  <div class="home-banner-content">
    <span class="home-badge">UNIVERSIDAD DE PANAMÁ · «HACIA LA LUZ» · AÑO ACADÉMICO <?= date('Y') ?></span>
    <h2>Bienvenido/a, <?= e($nombre) ?></h2>
    <p>Te damos la bienvenida a la Secretaría Virtual y Campus en Línea de <b>SIGAU</b>. Desde aquí puedes consultar comunicados oficiales, revisar el calendario académico<?= $ab ? ' (' . e($ab['nombre']) . ')' : '' ?> y acceder directamente a tus gestiones.</p>
    <div class="home-banner-actions">
      <a class="btn home-btn-primary" href="<?= e($panelUrl) ?>">Ir a mi Panel académico →</a>
      <a class="btn home-btn-ghost" href="<?= e(url('perfil.php')) ?>">Ver mi carnet digital</a>
    </div>
  </div>
  <div class="home-banner-side">
    <div class="home-stat-box">
      <div class="home-stat-lbl">PERÍODO ACTUAL</div>
      <div class="home-stat-val"><?= e($ab ? $ab['nombre'] : 'Sin período abierto') ?></div>
      <div class="home-stat-sub"><?= $ab ? 'Del ' . fecha($ab['fecha_inicio']) . ' al ' . fecha($ab['fecha_fin']) : 'Consulte la oferta académica' ?></div>
    </div>
    <div class="home-stat-box">
      <div class="home-stat-lbl">ROL EN PLATAFORMA</div>
      <div class="home-stat-val"><?= e($u['rol_nombre'] ?? 'Usuario') ?></div>
      <div class="home-stat-sub"><?= e($u['correo'] ?? '') ?></div>
    </div>
  </div>
</section>

<div class="home-section-title">NUESTRA INSTITUCIÓN · ACCESOS RÁPIDOS</div>
<div class="home-quick-grid">
  <?php if ($rol === R_EST): ?>
    <a class="home-quick-card" href="<?= e(url('estudiante/matricula.php')) ?>">
      <div class="home-quick-top" style="background:#1b436b;">Matrícula en línea</div>
      <div class="home-quick-body">
        <div class="home-quick-ico" style="background:#dbeafe;color:#1b436b;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
        </div>
        <div>
          <strong>Inscripción de asignaturas</strong>
          <p>Consulta cupos disponibles, horarios y formaliza tu matrícula del semestre.</p>
        </div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('estudiante/notas.php')) ?>">
      <div class="home-quick-top" style="background:#0f4c81;">Campus Virtual · Notas</div>
      <div class="home-quick-body">
        <div class="home-quick-ico" style="background:#e0f2fe;color:#0369a1;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>
        </div>
        <div>
          <strong>Historial y avance académico</strong>
          <p>Revisa tus calificaciones parciales, promedio acumulado y créditos aprobados.</p>
        </div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('estudiante/pagos.php')) ?>">
      <div class="home-quick-top" style="background:#1e3a8a;">UP Pagos en línea</div>
      <div class="home-quick-body">
        <div class="home-quick-ico" style="background:#eef2ff;color:#3730a3;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
        </div>
        <div>
          <strong>Estado de cuenta y aranceles</strong>
          <p>Consulta órdenes de pago pendientes, registra comprobantes y descarga recibos.</p>
        </div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('estudiante/certificados.php')) ?>">
      <div class="home-quick-top" style="background:#0f766e;">Secretaría Virtual</div>
      <div class="home-quick-body">
        <div class="home-quick-ico" style="background:#ccfbf1;color:#0f766e;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        </div>
        <div>
          <strong>Certificados y constancias</strong>
          <p>Solicita y descarga constancias oficiales con código QR de verificación.</p>
        </div>
      </div>
    </a>
  <?php elseif ($rol === R_DOC): ?>
    <a class="home-quick-card" href="<?= e(url('docente/calificaciones.php')) ?>">
      <div class="home-quick-top" style="background:#1b436b;">Gestión Docente</div>
      <div class="home-quick-body">
        <div><strong>Registro de calificaciones</strong><p>Captura notas parciales, exámenes finales y cierra actas por grupo.</p></div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('docente/asistencia.php')) ?>">
      <div class="home-quick-top" style="background:#0f4c81;">Seguimiento de Aula</div>
      <div class="home-quick-body">
        <div><strong>Asistencia y anuncios</strong><p>Registra la asistencia diaria y publica avisos a tus estudiantes.</p></div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('docente/horario.php')) ?>">
      <div class="home-quick-top" style="background:#1e3a8a;">Carga Horaria</div>
      <div class="home-quick-body">
        <div><strong>Mi horario asignado</strong><p>Consulta aulas, días y bloques horarios de tus cursos activos.</p></div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('docente/panel.php')) ?>">
      <div class="home-quick-top" style="background:#0f766e;">Panel Docente</div>
      <div class="home-quick-body">
        <div><strong>Resumen de grupos</strong><p>Vista consolidada de tus asignaturas y estadísticas del período.</p></div>
      </div>
    </a>
  <?php elseif ($rol === R_ACA): ?>
    <a class="home-quick-card" href="<?= e(url('academico/periodos.php')) ?>">
      <div class="home-quick-top" style="background:#1b436b;">Oferta Académica</div>
      <div class="home-quick-body">
        <div><strong>Períodos y grupos</strong><p>Configura períodos lectivos, apertura de matrícula y cupos por grupo.</p></div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('academico/usuarios.php')) ?>">
      <div class="home-quick-top" style="background:#0f4c81;">Control de Acceso</div>
      <div class="home-quick-body">
        <div><strong>Usuarios y roles</strong><p>Administra cuentas estudiantiles, docentes y desbloqueos de seguridad.</p></div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('academico/certificados.php')) ?>">
      <div class="home-quick-top" style="background:#0f766e;">Secretaría Académica</div>
      <div class="home-quick-body">
        <div><strong>Emisión de certificados</strong><p>Valida y emite constancias oficiales solicitadas por los estudiantes.</p></div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('reportes.php')) ?>">
      <div class="home-quick-top" style="background:#1e3a8a;">Analítica Institucional</div>
      <div class="home-quick-body">
        <div><strong>Reportes gerenciales</strong><p>Indicadores de matrícula, rendimiento y exportación ejecutiva.</p></div>
      </div>
    </a>
  <?php else: ?>
    <a class="home-quick-card" href="<?= e(url('financiero/ordenes.php')) ?>">
      <div class="home-quick-top" style="background:#1b436b;">Facturación Estudiantil</div>
      <div class="home-quick-body">
        <div><strong>Órdenes de pago</strong><p>Emite y supervisa cargos de matrícula y servicios universitarios.</p></div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('financiero/conciliacion.php')) ?>">
      <div class="home-quick-top" style="background:#0f766e;">Tesorería</div>
      <div class="home-quick-body">
        <div><strong>Conciliación de pagos</strong><p>Valida comprobantes bancarios y actualiza estados de cuenta.</p></div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('reportes.php')) ?>">
      <div class="home-quick-top" style="background:#1e3a8a;">Finanzas</div>
      <div class="home-quick-body">
        <div><strong>Reportes de recaudación</strong><p>Consulta ingresos por período y saldos pendientes.</p></div>
      </div>
    </a>
    <a class="home-quick-card" href="<?= e(url('financiero/panel.php')) ?>">
      <div class="home-quick-top" style="background:#0f4c81;">Panel Financiero</div>
      <div class="home-quick-body">
        <div><strong>Indicadores de caja</strong><p>Resumen ejecutivo de pagos conciliados y cuentas por cobrar.</p></div>
      </div>
    </a>
  <?php endif; ?>
</div>

<div class="home-two-col">
  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
      <h3 style="margin:0;font-size:1rem;color:#0f2942;">Calendario académico</h3>
      <span class="chip info" id="cal-mes-lbl"></span>
    </div>
    <div id="home-calendario"></div>
    <div class="home-cal-legend">
      <span><i style="background:#1b436b;"></i> Hoy</span>
      <span><i style="background:#dbeafe;border:1px solid #93c5fd;"></i> Actividad académica</span>
    </div>
  </div>

  <div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
      <h3 style="margin:0;font-size:1rem;color:#0f2942;">Avisos importantes</h3>
      <span class="chip ok">Comunicados oficiales</span>
    </div>

    <div class="home-news-list">
      <?php if ($ab): ?>
      <article class="home-news-item">
        <div class="home-news-ico" style="background:#dbeafe;color:#1b436b;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        </div>
        <div class="home-news-body">
          <div class="home-news-head">
            <strong>Período académico activo: <?= e($ab['nombre']) ?></strong>
            <span class="muted"><?= fecha($ab['fecha_inicio']) ?></span>
          </div>
          <p>El proceso de gestión académica y matrícula en línea se encuentra habilitado hasta el <?= fecha($ab['fecha_fin']) ?>.</p>
        </div>
      </article>
      <?php endif; ?>

      <article class="home-news-item">
        <div class="home-news-ico" style="background:#fef3c7;color:#92400e;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        </div>
        <div class="home-news-body">
          <div class="home-news-head">
            <strong>Prevención del robo de credenciales institucionales</strong>
            <span class="muted">Dirección de Tecnología</span>
          </div>
          <p>SIGAU y la Dirección de Tecnología de la Información nunca solicitarán tu contraseña por correo ni mensajería. Verifica siempre que ingresas desde el portal oficial.</p>
        </div>
      </article>

      <article class="home-news-item">
        <div class="home-news-ico" style="background:#dcfce7;color:#166534;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/></svg>
        </div>
        <div class="home-news-body">
          <div class="home-news-head">
            <strong>Acceso a la Red Inalámbrica Universitaria (SmartUP)</strong>
            <span class="muted">Servicios TIC</span>
          </div>
          <p>Conéctate en el campus utilizando la red <b>SmartUP-Estudiantes</b> con tu correo institucional <code>@sigau.edu.pa</code> y tu contraseña vigente.</p>
        </div>
      </article>

      <?php foreach ($avisos as $av): ?>
      <article class="home-news-item">
        <div class="home-news-ico" style="background:#f1f5f9;color:#334155;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
        </div>
        <div class="home-news-body">
          <div class="home-news-head">
            <strong><?= e($av['asunto']) ?></strong>
            <span class="muted"><?= fecha_hora($av['fecha_envio']) ?></span>
          </div>
          <p><?= e($av['mensaje']) ?></p>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<script>
(function(){
  const meses = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
  const dias = ['Lu','Ma','Mi','Ju','Vi','Sá','Do'];
  const hoy = new Date();
  const y = hoy.getFullYear(), m = hoy.getMonth(), dHoy = hoy.getDate();
  document.getElementById('cal-mes-lbl').textContent = meses[m] + ' ' + y;
  const primer = new Date(y, m, 1);
  const offset = (primer.getDay() + 6) % 7;
  const totalDias = new Date(y, m + 1, 0).getDate();
  let html = '<table class="home-cal-tbl"><thead><tr>' + dias.map(d => '<th>' + d + '</th>').join('') + '</tr></thead><tbody><tr>';
  for (let i = 0; i < offset; i++) html += '<td class="vacio"></td>';
  for (let d = 1; d <= totalDias; d++) {
    const col = (offset + d - 1) % 7;
    if (d > 1 && col === 0) html += '</tr><tr>';
    const cls = d === dHoy ? ' class="hoy"' : ((d === 10 || d === 15 || d === 20) ? ' class="evento"' : '');
    html += '<td' + cls + '>' + d + '</td>';
  }
  const resto = (7 - ((offset + totalDias) % 7)) % 7;
  for (let i = 0; i < resto; i++) html += '<td class="vacio"></td>';
  html += '</tr></tbody></table>';
  document.getElementById('home-calendario').innerHTML = html;
})();
</script>

<?php pie(); ?>
