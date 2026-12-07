<?php
require_once __DIR__ . '/config.php';
date_default_timezone_set('America/Panama');
ini_set('session.use_strict_mode', '1');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('SIGAUSESS');
    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $esHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
const R_EST = 1; const R_DOC = 2; const R_ACA = 3; const R_FIN = 4;

$__raiz = str_replace('\\', '/', dirname(__DIR__));
$__doc  = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
define('BASE', ($__doc !== '' && stripos($__raiz, $__doc) === 0) ? rtrim(substr($__raiz, strlen($__doc)), '/') : '/sigau');

set_exception_handler(function ($e) {
    error_log('[SIGAU] ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    $msg = ($e instanceof PDOException)
        ? 'No se pudo completar la operación con la base de datos. Verifique que MySQL esté iniciado en XAMPP.'
        : 'Ocurrió un error inesperado.';
    echo '<!doctype html><meta charset="utf-8"><body style="font-family:Arial,sans-serif;max-width:680px;margin:60px auto">'
       . '<h2 style="color:#1F4E79">SIGAU</h2><p>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p></body>';
});

function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function url(string $ruta = ''): string { return BASE . '/' . ltrim($ruta, '/'); }
function redirigir(string $ruta): void { header('Location: ' . url($ruta)); exit; }
function money($n): string { return '$ ' . number_format((float)$n, 2); }
function fecha($f): string { return $f ? date('d/m/Y', strtotime((string)$f)) : '—'; }
function fecha_hora($f): string { return $f ? date('d/m/Y H:i', strtotime((string)$f)) : '—'; }
function hora($t): string { return $t ? substr((string)$t, 0, 5) : ''; }
function nota($n): string { return ($n === null || $n === '') ? '—' : rtrim(rtrim(number_format((float)$n, 1), '0'), '.'); }

function flash(string $tipo, string $msg): void { $_SESSION['flash'][] = [$tipo, $msg]; }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function campo_csrf(): string { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">'; }
function verificar_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(400); exit('Solicitud no válida (token de seguridad). Recargue la página e inténtelo de nuevo.'); }
}
function es_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function fila(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }
function filas(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function valor(string $sql, array $p = []) { return q($sql, $p)->fetchColumn(); }
function id_insertado(): int { return (int)db()->lastInsertId(); }

function auditar(string $accion, string $entidad, ?int $id = null, ?int $uid = null): void {
    $uid = $uid ?? (usuario()['id'] ?? null);
    if (!$uid) return;
    q('INSERT INTO auditoria (id_usuario, accion, entidad, id_registro, ip_origen) VALUES (?,?,?,?,?)',
      [$uid, $accion, $entidad, $id, substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45)]);
}
function notificar(int $uid, string $asunto, string $mensaje, string $canal = 'Portal'): void {
    q('INSERT INTO notificacion (id_usuario, asunto, mensaje, canal) VALUES (?,?,?,?)', [$uid, $asunto, $mensaje, $canal]);
}

function usuario(): ?array { return $_SESSION['u'] ?? null; }
function inicio_rol(int $rol): string {
    return in_array($rol, [R_EST, R_DOC, R_ACA, R_FIN], true) ? 'home.php' : 'login.php';
}
function requiere_login(): void { if (!usuario()) redirigir('login.php'); }
function requiere_rol(int ...$roles): void {
    requiere_login();
    if (!in_array(usuario()['rol'], $roles, true)) { http_response_code(403); exit('Acceso denegado: su rol no tiene permiso para esta página.'); }
}
function chip(string $texto, string $tipo = 'info'): string { return '<span class="chip ' . $tipo . '">' . e($texto) . '</span>'; }
function chip_estado(?string $s): string {
    $s = (string)$s;
    $ok  = ['Conciliado','Pagada','Activo','Activa','Confirmada','Emitido','Presente','Aprobada','Abierto','Inscrito','Completo','Sin conflicto'];
    $pen = ['Pendiente','Parcial','Solicitado','En proceso','Tardanza','Planificado','En curso'];
    $mal = ['Vencida','Inconsistente','Bloqueado','Reprobada','Ausente','Rechazado','Cancelada','Sin docente asignado','Conflicto de docente'];
    $gri = ['Cerrado','Inactivo','Inactiva','Retirado'];
    $t = in_array($s, $ok, true) ? 'ok' : (in_array($s, $pen, true) ? 'pen' : (in_array($s, $mal, true) ? 'mal' : (in_array($s, $gri, true) ? 'gris' : 'info')));
    return chip($s, $t);
}

function periodo_abierto(): ?array { return fila("SELECT * FROM periodo_academico WHERE estado='Abierto' ORDER BY fecha_inicio DESC LIMIT 1"); }
function est_actual(): array {
    static $e = null;
    if ($e === null) {
        $e = fila('SELECT e.*, c.nombre AS carrera, c.creditos_totales FROM estudiante e LEFT JOIN carrera c ON c.id_carrera=e.id_carrera WHERE e.id_usuario=?', [usuario()['id']]);
        if (!$e) exit('Su cuenta no tiene un perfil de estudiante asociado.');
    }
    return $e;
}
function doc_actual(): array {
    static $d = null;
    if ($d === null) {
        $d = fila('SELECT * FROM docente WHERE id_usuario=?', [usuario()['id']]);
        if (!$d) exit('Su cuenta no tiene un perfil de docente asociado.');
    }
    return $d;
}
function promedio_general(int $ide): ?float {
    $v = valor("SELECT AVG(n.nota_final) FROM v_nota_final n JOIN detalle_matricula d ON d.id_detalle=n.id_detalle JOIN matricula m ON m.id_matricula=d.id_matricula WHERE m.id_estudiante=? AND d.estado='Inscrito' AND n.nota_final IS NOT NULL", [$ide]);
    return $v === null ? null : (float)$v;
}
function creditos_aprobados(int $ide): int {
    return (int)valor("SELECT COALESCE(SUM(t.creditos),0) FROM (SELECT cu.id_curso, cu.creditos FROM detalle_matricula d JOIN matricula m ON m.id_matricula=d.id_matricula JOIN grupo_curso g ON g.id_grupo=d.id_grupo JOIN curso cu ON cu.id_curso=g.id_curso JOIN v_nota_final n ON n.id_detalle=d.id_detalle WHERE m.id_estudiante=? AND d.estado='Inscrito' AND n.nota_final>=? GROUP BY cu.id_curso, cu.creditos) t", [$ide, NOTA_APROBACION]);
}
function saldo_estudiante(int $ide, ?int $anio = null): float {
    $f = $anio ? ' AND YEAR(o.fecha_emision)=' . (int)$anio : '';
    $fact = (float)valor("SELECT COALESCE(SUM(o.monto),0) FROM orden_pago o WHERE o.id_estudiante=? AND o.estado<>'Cancelada'" . $f, [$ide]);
    $pag  = (float)valor("SELECT COALESCE(SUM(p.monto),0) FROM pago p JOIN orden_pago o ON o.id_orden=p.id_orden WHERE o.id_estudiante=? AND o.estado<>'Cancelada' AND p.estado_conciliacion IN ('Conciliado','En proceso')" . $f, [$ide]);
    return max(0, $fact - $pag);
}
function recalcular_orden(int $ido): void {
    $o = fila('SELECT * FROM orden_pago WHERE id_orden=?', [$ido]);
    if (!$o || $o['estado'] === 'Cancelada') return;
    $pag = (float)valor("SELECT COALESCE(SUM(monto),0) FROM pago WHERE id_orden=? AND estado_conciliacion='Conciliado'", [$ido]);
    if ((float)$o['monto'] > 0 && $pag + 0.001 >= (float)$o['monto']) $est = 'Pagada';
    elseif ($pag > 0) $est = 'Parcial';
    else $est = 'Pendiente';
    if ($est !== 'Pagada' && $o['fecha_vencimiento'] && $o['fecha_vencimiento'] < date('Y-m-d')) $est = 'Vencida';
    q('UPDATE orden_pago SET estado=? WHERE id_orden=?', [$est, $ido]);
}
function marcar_vencidas(): void {
    q("UPDATE orden_pago SET estado='Vencida' WHERE estado IN ('Pendiente','Parcial') AND fecha_vencimiento < CURDATE()");
}
function generar_clave(): string {
    $abc = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
    do {
        $c = '';
        for ($i = 0; $i < 8; $i++) $c .= $abc[random_int(0, strlen($abc) - 1)];
        $c .= random_int(10, 99);
    } while (!clave_valida($c));
    return $c;
}
function clave_valida(string $c): bool { return strlen($c) >= 8 && preg_match('/[A-Za-z]/', $c) && preg_match('/\d/', $c); }

function menu_rol(int $rol): array {
    switch ($rol) {
        case R_EST: return [['Inicio','home.php'],['Panel','estudiante/panel.php'],['Mi perfil','perfil.php'],['Matrícula en línea','estudiante/matricula.php'],['Notas y avance','estudiante/notas.php'],['Pagos y estado de cuenta','estudiante/pagos.php'],['Certificados','estudiante/certificados.php']];
        case R_DOC: return [['Inicio','home.php'],['Panel','docente/panel.php'],['Calificaciones','docente/calificaciones.php'],['Asistencia y anuncios','docente/asistencia.php'],['Mi horario','docente/horario.php'],['Mi perfil','perfil.php']];
        case R_ACA: return [['Inicio','home.php'],['Panel','academico/panel.php'],['Períodos y oferta','academico/periodos.php'],['Usuarios y roles','academico/usuarios.php'],['Certificados','academico/certificados.php'],['Reportes gerenciales','reportes.php'],['Mi perfil','perfil.php']];
        case R_FIN: return [['Inicio','home.php'],['Panel','financiero/panel.php'],['Órdenes de pago','financiero/ordenes.php'],['Conciliación de pagos','financiero/conciliacion.php'],['Reportes de recaudación','reportes.php'],['Mi perfil','perfil.php']];
    }
    return [];
}

function icono_menu(string $ruta): string {
    $attrs = 'width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"';
    if ($ruta === 'home.php') {
        return '<svg ' . $attrs . '><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>';
    }
    if (str_ends_with($ruta, 'panel.php')) {
        return '<svg ' . $attrs . '><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>';
    }
    if ($ruta === 'perfil.php') {
        return '<svg ' . $attrs . '><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';
    }
    if (str_contains($ruta, 'matricula') || str_contains($ruta, 'periodos')) {
        return '<svg ' . $attrs . '><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>';
    }
    if (str_contains($ruta, 'notas') || str_contains($ruta, 'calificaciones') || str_contains($ruta, 'reportes')) {
        return '<svg ' . $attrs . '><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>';
    }
    if (str_contains($ruta, 'pagos') || str_contains($ruta, 'ordenes') || str_contains($ruta, 'conciliacion')) {
        return '<svg ' . $attrs . '><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>';
    }
    if (str_contains($ruta, 'certificados')) {
        return '<svg ' . $attrs . '><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>';
    }
    if (str_contains($ruta, 'asistencia')) {
        return '<svg ' . $attrs . '><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>';
    }
    if (str_contains($ruta, 'horario')) {
        return '<svg ' . $attrs . '><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
    }
    if (str_contains($ruta, 'usuarios')) {
        return '<svg ' . $attrs . '><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>';
    }
    return '<svg ' . $attrs . '><circle cx="12" cy="12" r="4"/></svg>';
}

function cabecera(string $titulo, string $sub = ''): void {
    $u = usuario();
    $actual = ltrim(substr(str_replace('\\', '/', $_SERVER['SCRIPT_NAME']), strlen(BASE)), '/');
    $nombre = trim((string)($u['nombres'] ?? '') . ' ' . (string)($u['apellidos'] ?? ''));
    $ini = mb_strtoupper(mb_substr((string)($u['nombres'] ?? 'U'), 0, 1) . mb_substr((string)($u['apellidos'] ?? 'S'), 0, 1));
    $ab = periodo_abierto();
    $subCampus = $ab ? 'Campus virtual · ' . $ab['nombre'] : 'Campus virtual';

    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . e($titulo) . ' · SIGAU</title>';
    echo '<link rel="stylesheet" href="' . e(url('assets/css/sigau-figma-ui.css')) . '"></head><body>';

    echo '<header class="topbar"><a class="brand-link" href="' . e(url(inicio_rol((int)($u['rol'] ?? 0)))) . '"><span class="brand-box">S</span>SIGAU<span class="brand-sub">Universidad en Línea</span></a>';
    echo '<div class="topbar-right"><span class="rol-tag">' . e($u['rol_nombre'] ?? '') . '</span><span id="tb-nombre">' . e($nombre) . '</span><span class="avatar-pill" id="tb-avatar">' . e($ini) . '</span></div></header>';

    echo '<div class="app-shell"><nav class="side"><div>';
    echo '<div class="side-head"><div class="side-head-ico">U</div><div><div class="side-head-title">Mi universidad</div><div class="side-head-sub">' . e($subCampus) . '</div></div></div>';
    echo '<div class="etq">ESPACIO ACADÉMICO</div>';
    foreach (menu_rol((int)($u['rol'] ?? 0)) as [$txt, $ruta]) {
        $esAct = ($actual === $ruta);
        echo '<a class="item' . ($esAct ? ' activo' : '') . '" href="' . e(url($ruta)) . '">';
        echo '<span class="side-item-left"><span class="side-ico">' . icono_menu($ruta) . '</span><span>' . e($txt) . '</span></span>';
        if ($esAct) echo '<span class="side-dot"></span>';
        echo '</a>';
    }
    $icoUser = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';
    $icoOut  = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>';
    echo '</div><div class="pie"><a class="side-user" href="' . e(url('perfil.php')) . '" title="Mi perfil"><span class="avatar-pill" style="background:#e2e8f0;color:#0f2942;flex-shrink:0;" id="sb-avatar">' . e($ini) . '</span><div class="side-user-info"><div style="font-weight:700;font-size:0.82rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#0f2942;" id="sb-nombre">' . e($nombre) . '</div><div style="font-size:0.72rem;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" id="sb-correo">' . e($u['correo'] ?? '') . '</div></div><span class="side-user-ico">' . $icoUser . '</span></a>';
    echo '<a class="side-logout" href="' . e(url('logout.php')) . '">' . $icoOut . '<span>Cerrar sesión</span></a></div></nav>';

    echo '<main class="contenido"><h1 class="titulo-pagina">' . e($titulo) . '</h1><p class="subtitulo-pagina">' . e($sub) . '</p>';
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) echo '<div class="aviso ' . e($t) . '">' . e($m) . '</div>';
    unset($_SESSION['flash']);
}
function pie(): void { echo '</main></div></body></html>'; }

function avisos_usuario(int $uid, int $n = 5): array {
    return filas('SELECT * FROM notificacion WHERE id_usuario=? ORDER BY fecha_envio DESC, id_notificacion DESC LIMIT ' . (int)$n, [$uid]);
}

function quitar_tildes(string $t): string {
    $t = strtr($t, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U','Ñ'=>'N']);
    return strtolower(preg_replace('/[^A-Za-z0-9]/', '', $t));
}
function cedula_valida(string $c): bool { return (bool)preg_match('/^[0-9A-Za-z]{1,4}-[0-9]{1,5}-[0-9]{1,7}$/', $c); }
function correo_institucional(string $nombres, string $apellidos): string {
    $n = quitar_tildes(explode(' ', trim($nombres))[0] ?? '');
    $a = quitar_tildes(explode(' ', trim($apellidos))[0] ?? '');
    $base = substr($n, 0, 1) . '.' . $a;
    $c = $base . '@sigau.edu.pa'; $i = 2;
    while ((int)valor('SELECT COUNT(*) FROM usuario WHERE correo=?', [$c]) > 0) { $c = $base . $i . '@sigau.edu.pa'; $i++; }
    return $c;
}
function asegurar_perfil(int $idu, int $idrol, string $espec = '', ?int $idcarrera = null): void {
    if ($idrol === R_EST && !fila('SELECT 1 AS x FROM estudiante WHERE id_usuario=?', [$idu])) {
        $anio = date('Y');
        $sig = (int)valor("SELECT COALESCE(MAX(CAST(SUBSTRING(codigo_estudiante,6) AS UNSIGNED)),0) FROM estudiante WHERE codigo_estudiante LIKE ?", [$anio . '-%']) + 1;
        $car = $idcarrera ?: (int)valor("SELECT id_carrera FROM carrera WHERE estado='Activa' ORDER BY id_carrera LIMIT 1");
        q("INSERT INTO estudiante (id_usuario,id_carrera,codigo_estudiante,fecha_ingreso,estado_academico) VALUES (?,?,?,CURDATE(),'Activo')", [$idu, $car ?: null, $anio . '-' . str_pad((string)$sig, 4, '0', STR_PAD_LEFT)]);
    }
    if ($idrol === R_DOC && !fila('SELECT 1 AS x FROM docente WHERE id_usuario=?', [$idu])) {
        $sig = (int)valor("SELECT COALESCE(MAX(CAST(SUBSTRING(codigo_docente,5) AS UNSIGNED)),0) FROM docente") + 1;
        q('INSERT INTO docente (id_usuario,codigo_docente,especialidad) VALUES (?,?,?)', [$idu, 'DOC-' . str_pad((string)$sig, 3, '0', STR_PAD_LEFT), $espec !== '' ? $espec : null]);
    }
}

function anios_usuario(): array {
    $u = usuario(); $anios = [];
    if ($u['rol'] === R_EST) {
        $ide = (int)est_actual()['id_estudiante'];
        $rows = filas("SELECT YEAR(pa.fecha_inicio) AS a FROM matricula m JOIN periodo_academico pa ON pa.id_periodo=m.id_periodo WHERE m.id_estudiante=? UNION SELECT YEAR(fecha_emision) FROM orden_pago WHERE id_estudiante=? UNION SELECT YEAR(fecha_solicitud) FROM certificado WHERE id_estudiante=?", [$ide, $ide, $ide]);
    } else {
        $idd = (int)doc_actual()['id_docente'];
        $rows = filas("SELECT YEAR(pa.fecha_inicio) AS a FROM grupo_curso g JOIN periodo_academico pa ON pa.id_periodo=g.id_periodo WHERE g.id_docente=?", [$idd]);
    }
    foreach ($rows as $r) if ($r['a']) $anios[(int)$r['a']] = true;
    $ab = periodo_abierto();
    if ($ab) $anios[(int)date('Y', strtotime($ab['fecha_inicio']))] = true;
    if (!$anios) $anios[(int)date('Y')] = true;
    $l = array_keys($anios); rsort($l);
    return array_map('intval', $l);
}
function anio_sel(): int {
    $anios = anios_usuario();
    $a = (int)($_GET['anio'] ?? 0);
    if ($a && in_array($a, $anios, true)) { $_SESSION['anio'] = $a; return $a; }
    $s = (int)($_SESSION['anio'] ?? 0);
    if ($s && in_array($s, $anios, true)) return $s;
    header('Location: ' . url('anio.php') . '?volver=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
    exit;
}
function selector_anio(int $anio): void {
    echo '<form method="get" class="no-print" style="display:flex;gap:8px;align-items:center;margin-bottom:16px"><b style="color:#1b436b">Año a consultar:</b><select name="anio" onchange="this.form.submit()" style="width:auto;height:34px">';
    foreach (anios_usuario() as $a) echo '<option value="' . $a . '"' . ($a === $anio ? ' selected' : '') . '>' . $a . '</option>';
    echo '</select>';
    foreach ($_GET as $k => $v) if ($k !== 'anio' && is_scalar($v)) echo '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    echo '<noscript><button class="btn peq">Ver</button></noscript></form>';
}
