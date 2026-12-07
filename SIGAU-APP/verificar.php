<?php
// Página pública: valida un certificado por su código de verificación
require __DIR__ . '/includes/init.php';
$codigo = trim((string)($_GET['codigo'] ?? ''));
$c = null;
if ($codigo !== '' && mb_strlen($codigo) <= 64 && preg_match('/^[A-Za-z0-9\-_]+$/', $codigo)) {
    $c = fila("SELECT c.*, u.nombres, u.apellidos, e.codigo_estudiante FROM certificado c JOIN estudiante e ON e.id_estudiante=c.id_estudiante JOIN usuario u ON u.id_usuario=e.id_usuario WHERE c.codigo_verificacion=? AND c.estado='Emitido'", [$codigo]);
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Validar certificado · SIGAU</title><link rel="stylesheet" href="<?= url('css/estilo.css') ?>"></head>
<body style="padding:40px"><div class="card" style="max-width:560px;margin:0 auto">
<h2>Validar certificado SIGAU</h2>
<form method="get"><label>Código de verificación</label>
<input type="text" name="codigo" value="<?= e($codigo) ?>" placeholder="SIGAU-CERT-2026-0001" required>
<p><button class="btn" type="submit">Validar</button></p></form>
<?php if ($codigo !== ''): if ($c): ?>
<div class="aviso ok"><b>Documento válido.</b><br><?= e($c['tipo']) ?> emitido a <b><?= e($c['nombres'] . ' ' . $c['apellidos']) ?></b> (código <?= e($c['codigo_estudiante']) ?>) el <?= fecha($c['fecha_emision']) ?>.</div>
<?php else: ?><div class="aviso error">No existe un certificado emitido con ese código.</div><?php endif; endif; ?>
<p><a href="<?= url('login.php') ?>">Ir al inicio de sesión</a></p></div></body></html>
