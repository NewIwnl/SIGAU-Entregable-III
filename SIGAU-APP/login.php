<?php
require __DIR__ . '/includes/init.php';
if (usuario()) redirigir(inicio_rol(usuario()['rol']));
$error = '';
$correo = '';
$maxIntentos = defined('MAX_INTENTOS') ? (int)MAX_INTENTOS : 5;

if (es_post()) {
    verificar_csrf();
    $correo = trim($_POST['correo'] ?? '');
    $clave  = $_POST['clave'] ?? '';
    if ($correo === '' || $clave === '') {
        $error = 'Ingrese su correo institucional y su contraseña.';
    } else {
        $u = fila('SELECT u.*, r.nombre AS rol_nombre FROM usuario u JOIN rol r ON r.id_rol=u.id_rol WHERE LOWER(u.correo)=LOWER(?)', [$correo]);
        if (!$u) {
            $error = 'Correo o contraseña incorrectos.';
        } elseif ($u['estado'] === 'Bloqueado') {
            $error = 'Su cuenta está bloqueada por intentos fallidos. Solicite el desbloqueo al administrador académico.';
        } elseif ($u['estado'] !== 'Activo') {
            $error = 'Su cuenta está inactiva. Comuníquese con la universidad.';
        } elseif (!password_verify($clave, $u['contrasena_hash'])) {
            $n = (int)$u['intentos_fallidos'] + 1;
            if ($n >= $maxIntentos) {
                q("UPDATE usuario SET intentos_fallidos=?, estado='Bloqueado' WHERE id_usuario=?", [$n, $u['id_usuario']]);
                auditar('BLOQUEO', 'usuario', (int)$u['id_usuario'], (int)$u['id_usuario']);
                $error = 'Cuenta bloqueada tras ' . $maxIntentos . ' intentos fallidos.';
            } else {
                q('UPDATE usuario SET intentos_fallidos=? WHERE id_usuario=?', [$n, $u['id_usuario']]);
                auditar('LOGIN_FALLIDO', 'usuario', (int)$u['id_usuario'], (int)$u['id_usuario']);
                $error = 'Correo o contraseña incorrectos. Intentos restantes: ' . ($maxIntentos - $n) . '.';
            }
        } else {
            if (password_needs_rehash($u['contrasena_hash'], PASSWORD_DEFAULT)) {
                q('UPDATE usuario SET contrasena_hash=? WHERE id_usuario=?', [password_hash($clave, PASSWORD_DEFAULT), $u['id_usuario']]);
            }
            q('UPDATE usuario SET intentos_fallidos=0, ultimo_acceso=NOW() WHERE id_usuario=?', [$u['id_usuario']]);
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            $_SESSION['u'] = ['id' => (int)$u['id_usuario'], 'rol' => (int)$u['id_rol'], 'rol_nombre' => $u['rol_nombre'],
                              'nombres' => $u['nombres'], 'apellidos' => $u['apellidos'], 'correo' => $u['correo']];
            auditar('LOGIN', 'usuario', (int)$u['id_usuario']);
            redirigir(inicio_rol((int)$u['id_rol']));
        }
    }
}
$bgRel = 'assets/img/login_campus.jpg';
$bgStyle = is_file(__DIR__ . '/' . $bgRel) ? " style=\"background-image: url('" . e(url($bgRel)) . "');\"" : '';
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Iniciar sesión · SIGAU</title><link rel="stylesheet" href="<?= e(url('assets/css/sigau-figma-ui.css')) ?>"></head>
<body><div class="login-split">
  <section class="login-hero"<?= $bgStyle ?>>
    <div>
      <a class="brand-link" href="<?= e(url('index.php')) ?>"><span class="brand-box">S</span><span>SIGAU</span></a>
    </div>
    <div>
      <h1>Gestión académica y administrativa de la Universidad en Línea</h1>
      <p>Matrícula, calificaciones, pagos y certificados en una sola plataforma, disponible las 24 horas.</p>
    </div>
    <small style="color:rgba(255,255,255,0.75)">Universidad de Panamá · Facultad de Ingeniería de Sistemas Computacionales</small>
  </section>

  <main class="login-pane">
    <div class="login-box">
      <div class="auth-tabs">
        <a class="auth-tab activo" href="<?= e(url('login.php')) ?>">Iniciar sesión</a>
        <a class="auth-tab" href="<?= e(url('registro.php')) ?>">Crear usuario</a>
      </div>
      <h2 style="margin:0 0 4px;font-size:1.35rem;">Iniciar sesión</h2>
      <p class="muted" style="margin:0 0 16px">Ingresa con tu correo institucional</p>
      <?php if ($error): ?><div class="aviso error"><?= e($error) ?></div><?php endif; ?>
      <?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]) echo '<div class="aviso ' . e($t) . '">' . e($m) . '</div>'; unset($_SESSION['flash']); ?>
      <form method="post" autocomplete="off"><?= campo_csrf() ?>
        <label for="correo">Correo institucional *</label>
        <input type="email" id="correo" name="correo" value="<?= e($correo) ?>" placeholder="usuario@sigau.edu.pa" required autofocus>
        <label for="clave">Contraseña *</label>
        <input type="password" id="clave" name="clave" required autocomplete="off">
        <details style="margin-top:10px"><summary style="font-size:0.8rem;color:#475569;cursor:pointer">¿Olvidaste tu contraseña?</summary><p class="muted">Solicita el restablecimiento al administrador académico de la universidad; recibirás una contraseña temporal que podrás cambiar en «Mi perfil».</p></details>
        <button class="btn" style="width:100%;margin-top:18px" type="submit">Ingresar</button>
      </form>
      <p class="muted" style="text-align:center;margin:16px 0 0">¿Eres estudiante nuevo? <a href="<?= e(url('registro.php')) ?>">Crear cuenta</a></p>
    </div>
  </main>
</div></body></html>
