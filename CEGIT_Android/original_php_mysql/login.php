<?php
require_once __DIR__ . '/config.php';

if (!empty($_SESSION['usuario_id'])) {
    redirigir('index.php');
}

$config = obtenerConfig($pdo);
$errorLogin = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uInput = trim($_POST['usuario'] ?? '');
    $cInput = (string)($_POST['clave'] ?? '');

    if ($uInput === '' || $cInput === '') {
        $errorLogin = 'Ingresa usuario y contraseña.';
    } else {
        $stmtChk = $pdo->query("SELECT COUNT(*) FROM usuarios");
        if ((int)$stmtChk->fetchColumn() === 0 && $uInput === 'admin' && $cInput === 'admin123') {
            $hashReal = password_hash('admin123', PASSWORD_DEFAULT);
            $pdo->prepare("INSERT INTO usuarios (usuario, nombre_visible, clave_hash, rol) VALUES ('admin', 'Administrador Local', :h, 'admin')")
                ->execute([':h' => $hashReal]);
        }

        $st = $pdo->prepare("SELECT id, usuario, nombre_visible, clave_hash, rol FROM usuarios WHERE usuario = :u LIMIT 1");
        $st->execute([':u' => $uInput]);
        $user = $st->fetch();

        if ($user && password_verify($cInput, $user['clave_hash'])) {
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = (int)$user['id'];
            $_SESSION['usuario_login'] = $user['usuario'];
            $_SESSION['usuario_nombre'] = $user['nombre_visible'];
            $_SESSION['usuario_rol'] = $user['rol'];
            redirigir('index.php');
        } else {
            $errorLogin = 'Usuario o contraseña incorrectos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es" data-theme="<?= h($config['tema_color']) ?>" data-mode="<?= (int)$config['modo_oscuro'] === 1 ? 'dark' : 'light' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Iniciar Sesión — <?= h($config['nombre_entidad']) ?></title>
<style>
  :root { --accent:#00e5ff; --accent-soft:rgba(0,229,255,0.16); --bg:#050811; --panel:#0b1220; --panel-2:#111c33; --text:#eaf4ff; --muted:#8aa2c4; --border:rgba(0,229,255,0.34); }
  [data-theme="emerald"] { --accent:#00f59b; --accent-soft:rgba(0,245,155,0.16); --border:rgba(0,245,155,0.34); }
  [data-theme="violet"]  { --accent:#c06bff; --accent-soft:rgba(192,107,255,0.18); --border:rgba(192,107,255,0.36); }
  [data-theme="amber"]   { --accent:#ffbe0b; --accent-soft:rgba(255,190,11,0.18); --border:rgba(255,190,11,0.36); }
  [data-mode="light"]  { --bg:#eef4fb; --panel:#fff; --panel-2:#f4f8fe; --text:#0f1d30; --muted:#556b87; }
  * { box-sizing:border-box; font-family:"Segoe UI",system-ui,sans-serif; }
  body {
    margin:0; min-height:100vh; display:grid; place-items:center; padding:16px;
    background: radial-gradient(circle at 20% 20%, var(--accent-soft), transparent 45%), var(--bg);
    color:var(--text);
  }
  .box {
    width:100%; max-width:400px; background:var(--panel); border:1px solid var(--border);
    border-radius:18px; padding:24px; box-shadow:0 16px 40px rgba(0,0,0,0.35), 0 0 28px var(--accent-soft);
    animation: fadeUp 0.4s ease;
  }
  @keyframes fadeUp { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:translateY(0); } }
  h1 { margin:0 0 6px; font-size:21px; color:var(--accent); }
  p { margin:0 0 18px; font-size:13px; color:var(--muted); }
  label { display:block; font-size:13px; color:var(--muted); margin-bottom:6px; font-weight:600; }
  input {
    width:100%; padding:12px 13px; border-radius:10px; border:1px solid var(--border);
    background:var(--panel-2); color:var(--text); margin-bottom:14px; font-size:15px; transition:border-color 0.2s, box-shadow 0.2s;
  }
  input:focus { outline:none; border-color:var(--accent); box-shadow:0 0 0 3px var(--accent-soft); }
  button {
    width:100%; padding:13px; border:none; border-radius:10px; background:var(--accent);
    color:#061018; font-weight:700; cursor:pointer; font-size:15px; transition:transform 0.15s, filter 0.15s;
  }
  button:hover { transform:translateY(-1px); filter:brightness(1.06); }
  .err { padding:10px 12px; border-radius:10px; background:rgba(255,77,109,0.16); border:1px solid #ff4d6d; margin-bottom:14px; font-size:13px; }
</style>
</head>
<body>
  <form class="box" method="post">
    <h1><?= h($config['nombre_entidad']) ?></h1>
    <p>Acceso seguro · <?= h($config['subtitulo']) ?></p>
    <?php if ($errorLogin !== ''): ?><div class="err"><?= h($errorLogin) ?></div><?php endif; ?>
    <label>Usuario</label>
    <input type="text" name="usuario" required autofocus>
    <label>Contraseña</label>
    <input type="password" name="clave" required>
    <button type="submit">Entrar al Panel</button>
  </form>
</body>
</html>
