<?php
require_once __DIR__ . '/config.php';

exigirSesion();
$config = obtenerConfig($pdo);
$config = ejecutarRespaldoAutomaticoSiToca($pdo, $config);

$mensaje = $_SESSION['flash_ok'] ?? '';
$error = $_SESSION['flash_err'] ?? '';
unset($_SESSION['flash_ok'], $_SESSION['flash_err']);

$vista = $_GET['vista'] ?? 'tablero';
$cuentaPreseleccionada = (int)($_GET['cuenta_id'] ?? 0);

$editarId = (int)($_GET['editar_id'] ?? 0);
$editarCuentaId = (int)($_GET['editar_cuenta_id'] ?? 0);
$editarPersonaId = (int)($_GET['editar_persona_id'] ?? 0);
$editarCategoriaId = (int)($_GET['editar_categoria_id'] ?? 0);

$categorias = $pdo->query("SELECT * FROM categorias ORDER BY nombre")->fetchAll();
$cuentasRaw = $pdo->query("SELECT * FROM cuentas ORDER BY nombre")->fetchAll();
$personas = $pdo->query("SELECT * FROM personas ORDER BY nombre")->fetchAll();

$totalesPorCuenta = [];
$stmtTotCta = $pdo->query(
    "SELECT cuenta_id,
            COALESCE(SUM(CASE WHEN tipo = 'ingreso' THEN monto ELSE 0 END), 0) AS total_ing,
            COALESCE(SUM(CASE WHEN tipo = 'egreso' THEN monto ELSE 0 END), 0) AS total_egr
     FROM movimientos
     GROUP BY cuenta_id"
);
foreach ($stmtTotCta->fetchAll() as $rowTot) {
    $totalesPorCuenta[(int)$rowTot['cuenta_id']] = [
        'ingresos' => (float)$rowTot['total_ing'],
        'egresos'  => (float)$rowTot['total_egr'],
    ];
}

$cuentas = [];
$cuentasTablero = [];
$saldoTotalTablero = 0.0;
foreach ($cuentasRaw as $ct) {
    $cid = (int)$ct['id'];
    $ingCta = $totalesPorCuenta[$cid]['ingresos'] ?? 0.0;
    $egrCta = $totalesPorCuenta[$cid]['egresos'] ?? 0.0;
    $ct['ingresos_calc'] = $ingCta;
    $ct['egresos_calc'] = $egrCta;
    $ct['saldo_actual'] = (float)$ct['saldo_inicial'] + $ingCta - $egrCta;
    $cuentas[] = $ct;
    if ((int)($ct['mostrar_en_tablero'] ?? 1) === 1) {
        $cuentasTablero[] = $ct;
        $saldoTotalTablero += (float)$ct['saldo_actual'];
    }
}

$cuentaEditar = null;
if ($editarCuentaId > 0) {
    foreach ($cuentas as $ct) {
        if ((int)$ct['id'] === $editarCuentaId) {
            $cuentaEditar = $ct;
            break;
        }
    }
}

$personaEditar = null;
if ($editarPersonaId > 0) {
    foreach ($personas as $p) {
        if ((int)$p['id'] === $editarPersonaId) {
            $personaEditar = $p;
            break;
        }
    }
}

$categoriaEditar = null;
if ($editarCategoriaId > 0) {
    foreach ($categorias as $c) {
        if ((int)$c['id'] === $editarCategoriaId) {
            $categoriaEditar = $c;
            break;
        }
    }
}

$desde = $_GET['desde'] ?? date('Y-m-01');
$hasta = $_GET['hasta'] ?? date('Y-m-d');
$filtroCuenta = (int)($_GET['filtro_cuenta'] ?? 0);
$filtroPersona = (int)($_GET['filtro_persona'] ?? 0);
$buscarTexto = trim($_GET['q'] ?? '');

$sqlMov = "SELECT m.*, c.nombre AS categoria_nombre, ct.nombre AS cuenta_nombre, p.nombre AS persona_nombre
           FROM movimientos m
           JOIN categorias c ON m.categoria_id = c.id
           JOIN cuentas ct ON m.cuenta_id = ct.id
           LEFT JOIN personas p ON m.persona_id = p.id
           WHERE m.fecha BETWEEN :desde AND :hasta";
$params = [':desde' => $desde, ':hasta' => $hasta];

if ($filtroCuenta > 0) {
    $sqlMov .= " AND m.cuenta_id = :cta";
    $params[':cta'] = $filtroCuenta;
}
if ($filtroPersona > 0) {
    $sqlMov .= " AND m.persona_id = :per";
    $params[':per'] = $filtroPersona;
}
if ($buscarTexto !== '') {
    $sqlMov .= " AND (m.notas LIKE :q OR ct.nombre LIKE :q OR p.nombre LIKE :q)";
    $params[':q'] = '%' . $buscarTexto . '%';
}
$sqlMov .= " ORDER BY m.fecha DESC, m.id DESC";

$stmtMov = $pdo->prepare($sqlMov);
$stmtMov->execute($params);
$movimientos = $stmtMov->fetchAll();

$movEditar = null;
if ($vista === 'editar_ie' && $editarId > 0) {
    $stEd = $pdo->prepare("SELECT * FROM movimientos WHERE id = :id");
    $stEd->execute([':id' => $editarId]);
    $movEditar = $stEd->fetch() ?: null;
}

$totalIngresos = 0.0;
$totalEgresos = 0.0;
foreach ($movimientos as $m) {
    if ($m['tipo'] === 'ingreso') {
        $totalIngresos += (float)$m['monto'];
    } else {
        $totalEgresos += (float)$m['monto'];
    }
}
$saldoAnterior = (float)$pdo->query("SELECT COALESCE(SUM(saldo_inicial), 0) FROM cuentas")->fetchColumn();
$utilidadNeta = $saldoAnterior + $totalIngresos - $totalEgresos;

$cuentaDetalleId = (int)($_GET['cuenta_id'] ?? ($filtroCuenta > 0 ? $filtroCuenta : ($cuentas[0]['id'] ?? 0)));
$cuentaSeleccionada = null;
foreach ($cuentas as $ct) {
    if ((int)$ct['id'] === $cuentaDetalleId) {
        $cuentaSeleccionada = $ct;
        break;
    }
}
if (!$cuentaSeleccionada && !empty($cuentas)) {
    $cuentaSeleccionada = $cuentas[0];
    $cuentaDetalleId = (int)$cuentaSeleccionada['id'];
}

$detalleDesde = $_GET['det_desde'] ?? date('Y-m-01');
$detalleHasta = $_GET['det_hasta'] ?? date('Y-m-d');
$detalleTipo = in_array($_GET['det_tipo'] ?? 'todos', ['todos', 'ingreso', 'egreso'], true) ? $_GET['det_tipo'] : 'todos';
$detalleTexto = trim($_GET['det_q'] ?? '');

$movimientosCuenta = [];
$ingresosPeriodoCuenta = 0.0;
$egresosPeriodoCuenta = 0.0;

if ($cuentaDetalleId > 0) {
    $sqlDet = "SELECT m.*, c.nombre AS categoria_nombre, p.nombre AS persona_nombre
               FROM movimientos m
               JOIN categorias c ON m.categoria_id = c.id
               LEFT JOIN personas p ON m.persona_id = p.id
               WHERE m.cuenta_id = :cid AND m.fecha BETWEEN :d_desde AND :d_hasta";
    $paramsDet = [
        ':cid' => $cuentaDetalleId,
        ':d_desde' => $detalleDesde,
        ':d_hasta' => $detalleHasta,
    ];
    if ($detalleTipo !== 'todos') {
        $sqlDet .= " AND m.tipo = :d_tipo";
        $paramsDet[':d_tipo'] = $detalleTipo;
    }
    if ($detalleTexto !== '') {
        $sqlDet .= " AND (m.notas LIKE :d_q OR c.nombre LIKE :d_q OR p.nombre LIKE :d_q)";
        $paramsDet[':d_q'] = '%' . $detalleTexto . '%';
    }
    $sqlDet .= " ORDER BY m.fecha DESC, m.id DESC";

    $stDet = $pdo->prepare($sqlDet);
    $stDet->execute($paramsDet);
    $movimientosCuenta = $stDet->fetchAll();

    foreach ($movimientosCuenta as $mc) {
        if ($mc['tipo'] === 'ingreso') {
            $ingresosPeriodoCuenta += (float)$mc['monto'];
        } else {
            $egresosPeriodoCuenta += (float)$mc['monto'];
        }
    }
}

$archivosRespaldo = [];
$dirBack = __DIR__ . '/backups';
if (is_dir($dirBack)) {
    $lista = glob($dirBack . '/*.sql') ?: [];
    rsort($lista);
    foreach (array_slice($lista, 0, 10) as $rutaSql) {
        $archivosRespaldo[] = [
            'nombre' => basename($rutaSql),
            'tamano' => round((filesize($rutaSql) ?: 0) / 1024, 1) . ' KB',
            'fecha' => date('Y-m-d H:i:s', filemtime($rutaSql) ?: time()),
        ];
    }
}

$temaActual = h($config['tema_color']);
$esOscuro = (int)$config['modo_oscuro'] === 1;
$simUsd = h((string)($config['moneda_simbolo'] ?? '$'));
$simBs = h((string)($config['simbolo_secundario'] ?? 'Bs.'));
$tasaCambio = (float)($config['tasa_cambio'] ?? 1.0);
if ($tasaCambio <= 0) {
    $tasaCambio = 1.0;
}
$autoActivo = (int)($config['auto_respaldo_activo'] ?? 0) === 1;
$autoIntervalo = (int)($config['auto_respaldo_intervalo'] ?? 24);
$autoUnidad = (string)($config['auto_respaldo_unidad'] ?? 'horas');
?>
<!DOCTYPE html>
<html lang="es" data-theme="<?= $temaActual ?>" data-mode="<?= $esOscuro ? 'dark' : 'light' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#0b1220">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="mobile-web-app-capable" content="yes">
  <title><?= h($config['nombre_entidad']) ?> — Cegit Futurista</title>
<style>
  :root {
    --accent: #00e5ff;
    --accent-soft: rgba(0, 229, 255, 0.14);
    --bg: #050811;
    --panel: rgba(11, 18, 32, 0.92);
    --panel-2: rgba(17, 28, 51, 0.92);
    --text: #eaf4ff;
    --muted: #8aa2c4;
    --border: rgba(0, 229, 255, 0.30);
    --glow: 0 12px 30px rgba(0, 0, 0, 0.35), 0 0 22px rgba(0, 229, 255, 0.14);
  }
  [data-theme="emerald"] { --accent: #00f59b; --accent-soft: rgba(0, 245, 155, 0.14); --border: rgba(0, 245, 155, 0.30); --glow: 0 12px 30px rgba(0, 0, 0, 0.35), 0 0 22px rgba(0, 245, 155, 0.14); }
  [data-theme="violet"]  { --accent: #c06bff; --accent-soft: rgba(192, 107, 255, 0.15); --border: rgba(192, 107, 255, 0.32); --glow: 0 12px 30px rgba(0, 0, 0, 0.35), 0 0 22px rgba(192, 107, 255, 0.16); }
  [data-theme="amber"]   { --accent: #ffbe0b; --accent-soft: rgba(255, 190, 11, 0.15); --border: rgba(255, 190, 11, 0.32); --glow: 0 12px 30px rgba(0, 0, 0, 0.35), 0 0 22px rgba(255, 190, 11, 0.16); }
  [data-mode="light"] {
    --bg: #eef4fb;
    --panel: rgba(255, 255, 255, 0.95);
    --panel-2: #f4f8fe;
    --text: #0f1d30;
    --muted: #556b87;
    --glow: 0 10px 26px rgba(15, 29, 48, 0.08);
  }
  * { box-sizing: border-box; font-family: "Segoe UI", system-ui, -apple-system, sans-serif; }
  body {
    margin: 0;
    background:
      radial-gradient(circle at 12% 10%, var(--accent-soft), transparent 36%),
      linear-gradient(90deg, var(--accent-soft) 1px, transparent 1px),
      linear-gradient(var(--accent-soft) 1px, transparent 1px),
      var(--bg);
    background-size: 100% 100%, 40px 40px, 40px 40px, auto;
    color: var(--text);
    min-height: 100vh;
    display: flex;
  }
  .sidebar {
    width: 264px;
    flex-shrink: 0;
    background: var(--panel);
    backdrop-filter: blur(10px);
    border-right: 1px solid var(--border);
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 5px;
  }
  .brand {
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--panel-2);
    box-shadow: var(--glow);
    margin-bottom: 8px;
  }
  .brand h2 { margin: 0; font-size: 16px; color: var(--accent); letter-spacing: 0.5px; }
  .brand small { color: var(--muted); display: block; margin-top: 4px; font-size: 12px; }
  .nav-title {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 1.1px;
    color: var(--muted);
    margin: 10px 8px 4px;
  }
  .nav-link {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 12px;
    border-radius: 10px;
    color: var(--text);
    text-decoration: none;
    font-size: 14px;
    border: 1px solid transparent;
    transition: all 0.18s ease;
  }
  .nav-link:hover, .nav-link.active {
    background: var(--accent-soft);
    border-color: var(--border);
    color: var(--accent);
    transform: translateX(3px);
  }
  .main-wrap { flex: 1; display: flex; flex-direction: column; min-width: 0; }
  .topbar {
    background: var(--panel);
    backdrop-filter: blur(10px);
    border-bottom: 1px solid var(--border);
    padding: 10px 18px;
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    justify-content: space-between;
    position: sticky;
    top: 0;
    z-index: 20;
  }
  .bar-group { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
  .rate-bar {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 8px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: var(--panel-2);
    font-size: 12.5px;
  }
  .rate-bar input {
    width: 96px;
    margin: 0;
    padding: 5px 8px;
    font-size: 13px;
  }
  .btn {
    padding: 8px 13px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: var(--panel-2);
    color: var(--text);
    cursor: pointer;
    font-size: 13px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
    transition: transform 0.15s ease, border-color 0.15s ease, color 0.15s ease;
  }
  .btn:hover { border-color: var(--accent); color: var(--accent); transform: translateY(-1px); }
  .btn-primary { background: var(--accent); color: #061018; font-weight: 700; border-color: var(--accent); }
  .btn-primary:hover { color: #061018; filter: brightness(1.06); }
  .btn-danger { border-color: #ff4d6d; color: #ff6b86; }
  .btn-menu { display: none; }
  .content { padding: 18px; max-width: 1180px; width: 100%; margin: 0 auto; animation: fadeIn 0.25s ease; }
  @keyframes fadeIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
  .card {
    background: var(--panel);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 18px;
    box-shadow: var(--glow);
    margin-bottom: 18px;
  }
  .card h3 { margin-top: 0; color: var(--accent); border-bottom: 1px solid var(--border); padding-bottom: 9px; }
  .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
  label { display: block; font-size: 13px; color: var(--muted); margin-bottom: 5px; font-weight: 600; }
  input, select, textarea {
    width: 100%;
    padding: 10px 12px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: var(--panel-2);
    color: var(--text);
    margin-bottom: 12px;
    font-size: 14px;
    transition: border-color 0.18s ease, box-shadow 0.18s ease;
  }
  input:focus, select:focus, textarea:focus {
    outline: none;
    border-color: var(--accent);
    box-shadow: 0 0 0 3px var(--accent-soft);
  }
  .table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; margin-top: 10px; border-radius: 10px; }
  table { width: 100%; min-width: 560px; border-collapse: collapse; font-size: 13.5px; }
  th, td { padding: 10px; border-bottom: 1px solid var(--border); text-align: left; }
  th { color: var(--accent); background: var(--panel-2); }
  tbody tr:hover { background: var(--accent-soft); }
  .badge-in { color: #00f59b; font-weight: 700; }
  .badge-out { color: #ff6b86; font-weight: 700; }
  .pill {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    background: var(--accent-soft);
    color: var(--accent);
    border: 1px solid var(--border);
  }
  .alert-ok { padding: 11px 15px; border-radius: 12px; background: rgba(0, 245, 155, 0.14); border: 1px solid #00f59b; margin-bottom: 14px; }
  .alert-err { padding: 11px 15px; border-radius: 12px; background: rgba(255, 77, 109, 0.16); border: 1px solid #ff4d6d; margin-bottom: 14px; }
  .summary-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 12px; margin-top: 12px; }
  .stat {
    padding: 15px;
    border-radius: 14px;
    background: var(--panel-2);
    border: 1px solid var(--border);
    transition: transform 0.18s ease, border-color 0.18s ease;
  }
  .stat:hover { transform: translateY(-2px); border-color: var(--accent); }
  .stat strong { display: block; font-size: 19px; color: var(--accent); margin-top: 5px; word-break: break-word; }
  .equiv-box {
    margin-top: -6px;
    margin-bottom: 12px;
    padding: 8px 11px;
    border-radius: 10px;
    background: var(--accent-soft);
    border: 1px solid var(--border);
    font-size: 13px;
    color: var(--accent);
  }
  .account-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 14px;
  }
  .acc-tab {
    padding: 8px 14px;
    border-radius: 999px;
    border: 1px solid var(--border);
    background: var(--panel-2);
    color: var(--text);
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
    transition: all 0.16s ease;
  }
  .acc-tab:hover, .acc-tab.active {
    background: var(--accent);
    color: #061018;
    border-color: var(--accent);
    transform: translateY(-1px);
  }
  .flow-bar {
    width: 100%;
    height: 10px;
    border-radius: 999px;
    background: var(--panel-2);
    border: 1px solid var(--border);
    overflow: hidden;
    display: flex;
    margin-top: 8px;
  }
  .flow-in { background: #00f59b; height: 100%; transition: width 0.25s ease; }
  .flow-out { background: #ff6b86; height: 100%; transition: width 0.25s ease; }

  @media (max-width: 820px) {
    body { flex-direction: column; }
    .btn-menu { display: inline-flex; min-height: 36px; padding: 7px 11px; font-size: 13px; }
    .mobile-hide-ctrl { display: none !important; }
    .sidebar {
      display: none;
      width: 100%;
      border-right: none;
      border-bottom: 1px solid var(--border);
      padding: 12px 16px;
    }
    .sidebar.open { display: flex; }
    .topbar {
      padding: 8px 10px;
      gap: 6px;
      flex-wrap: nowrap;
      align-items: center;
      justify-content: space-between;
    }
    .bar-group { width: auto; flex-wrap: nowrap; gap: 5px; justify-content: flex-start; }
    .mobile-primary-group { flex-shrink: 0; }
    .rate-bar { padding: 3px 6px; gap: 4px; font-size: 12px; }
    .rate-bar input { width: 72px; margin: 0; padding: 5px 6px; font-size: 14px; }
    .topbar .btn { padding: 7px 9px; font-size: 12.5px; min-height: 36px; }
    .content { padding: 12px 12px 86px 12px; }
    .card { padding: 14px; border-radius: 16px; }
    .grid-2 { grid-template-columns: 1fr; gap: 6px; }
    .summary-grid { grid-template-columns: repeat(auto-fit, minmax(145px, 1fr)); gap: 8px; }
    .stat { padding: 12px; border-radius: 14px; }
    .stat strong { font-size: 16px; }
    .table-wrap { border-radius: 14px; }
    th, td { padding: 9px 10px; font-size: 12.5px; white-space: nowrap; }
    input, select, textarea { font-size: 16px; }
    .mobile-fab {
      position: fixed;
      right: 16px;
      bottom: 16px;
      width: 54px;
      height: 54px;
      border-radius: 50%;
      background: var(--accent);
      color: #061018;
      font-size: 28px;
      font-weight: 700;
      line-height: 1;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      text-decoration: none;
      box-shadow: 0 10px 24px rgba(0, 0, 0, 0.35);
      z-index: 60;
    }
  }
  @media (min-width: 821px) {
    .mobile-fab { display: none; }
  }

  @media print { .sidebar, .topbar, .no-print { display: none !important; } body { background: #fff; color: #000; display: block; } .card { box-shadow: none; border: 1px solid #ccc; } }
</style>
</head>
<body>
<aside id="sidebarMenu" class="sidebar">
  <div class="brand">
    <h2><?= h($config['nombre_entidad']) ?></h2>
    <small><?= h($config['subtitulo']) ?> · <?= h($config['ubicacion']) ?></small>
    <div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:6px;">
      <span class="pill">Tasa: 1 <?= $simUsd ?> = <?= number_format($tasaCambio, 2) ?> <?= $simBs ?></span>
      <span class="pill"><?= $autoActivo ? "Auto-respaldo: cada {$autoIntervalo} {$autoUnidad}" : "Auto-respaldo: apagado" ?></span>
    </div>
  </div>

  <div class="nav-title">Principal</div>
  <a class="nav-link <?= $vista === 'tablero' ? 'active' : '' ?>" href="?vista=tablero">Tablero de Cuentas</a>

  <div class="nav-title">Ingresos / Egresos</div>
  <a class="nav-link <?= $vista === 'nuevo_ie' ? 'active' : '' ?>" href="?vista=nuevo_ie">Nuevo I/E</a>
  <a class="nav-link <?= in_array($vista, ['buscar_ie', 'editar_ie'], true) ? 'active' : '' ?>" href="?vista=buscar_ie">Modificación / Búsqueda I/E</a>

  <div class="nav-title">Catálogos</div>
  <a class="nav-link <?= $vista === 'cuentas' ? 'active' : '' ?>" href="?vista=cuentas">Cuentas</a>
  <a class="nav-link <?= $vista === 'detalle_cuenta' ? 'active' : '' ?>" href="?vista=detalle_cuenta">Detalle por Cuenta</a>
  <a class="nav-link <?= $vista === 'personas' ? 'active' : '' ?>" href="?vista=personas">Personas</a>
  <a class="nav-link <?= $vista === 'categorias' ? 'active' : '' ?>" href="?vista=categorias">Categorías</a>

  <div class="nav-title">Reportes</div>
  <a class="nav-link <?= $vista === 'resumen' ? 'active' : '' ?>" href="?vista=resumen">Resumen de I/E</a>
  <a class="nav-link" href="acciones.php?export=excel">Listado a MS Excel</a>

  <div class="nav-title">Seguridad y Utilidades</div>
  <a class="nav-link <?= $vista === 'usuarios' ? 'active' : '' ?>" href="?vista=usuarios">Usuarios y Clave</a>
  <a class="nav-link <?= $vista === 'perfil' ? 'active' : '' ?>" href="?vista=perfil">Identificación y Perfil</a>
  <a class="nav-link <?= $vista === 'utilidades' ? 'active' : '' ?>" href="?vista=utilidades">Respaldo y Limpieza</a>
</aside>

<div class="main-wrap">
  <header class="topbar">
    <div class="bar-group mobile-primary-group">
      <button class="btn btn-menu" type="button" onclick="toggleMenu()">☰ Menú</button>
      <a class="btn btn-primary mobile-hide-ctrl" href="?vista=tablero">Tablero</a>
      <a class="btn mobile-hide-ctrl" href="?vista=nuevo_ie">Nuevo I/E</a>
      <a class="btn mobile-hide-ctrl" href="?vista=buscar_ie&amp;desde=<?= h($desde) ?>&amp;hasta=<?= h($hasta) ?>">x fecha</a>
      <a class="btn <?= $vista === 'detalle_cuenta' ? 'btn-primary' : '' ?> mobile-hide-ctrl" href="?vista=detalle_cuenta<?= $filtroCuenta > 0 ? '&amp;cuenta_id=' . $filtroCuenta : '' ?>">Detalle x Cuenta</a>
      <a class="btn mobile-hide-ctrl" href="?vista=resumen">Resumen</a>
      <button class="btn mobile-hide-ctrl" type="button" onclick="window.print()">Imprimir</button>
    </div>

    <div class="bar-group">
      <form class="rate-bar" method="post" action="acciones.php">
        <input type="hidden" name="accion" value="actualizar_tasa">
        <input type="hidden" name="vista_retorno" value="<?= h($vista) ?>">
        <span>Tasa <?= $simBs ?>:</span>
        <input type="number" step="0.0001" min="0.0001" name="tasa_cambio" value="<?= h(number_format($tasaCambio, 2, '.', '')) ?>" required>
        <button class="btn" type="submit" style="padding:5px 9px;">Tasa</button>
      </form>
      <form method="post" action="acciones.php" style="margin:0;">
        <input type="hidden" name="accion" value="sincronizar_bcv">
        <input type="hidden" name="vista_retorno" value="<?= h($vista) ?>">
        <button class="btn" type="submit" title="Consultar tasa oficial del BCV">BCV Auto</button>
      </form>

      <form class="bar-group mobile-hide-ctrl" method="post" action="acciones.php" style="margin:0;">
        <input type="hidden" name="accion" value="guardar_tema">
        <input type="hidden" name="vista_retorno" value="<?= h($vista) ?>">
        <select id="selTema" name="tema_color" style="width:auto;margin:0;" onchange="previewTema()">
          <option value="cyan" <?= $config['tema_color'] === 'cyan' ? 'selected' : '' ?>>Cian Cyber</option>
          <option value="emerald" <?= $config['tema_color'] === 'emerald' ? 'selected' : '' ?>>Esmeralda</option>
          <option value="violet" <?= $config['tema_color'] === 'violet' ? 'selected' : '' ?>>Violeta</option>
          <option value="amber" <?= $config['tema_color'] === 'amber' ? 'selected' : '' ?>>Ámbar</option>
        </select>
        <select id="selModo" name="modo_oscuro" style="width:auto;margin:0;" onchange="previewTema()">
          <option value="1" <?= (int)$config['modo_oscuro'] === 1 ? 'selected' : '' ?>>Oscuro</option>
          <option value="0" <?= (int)$config['modo_oscuro'] === 0 ? 'selected' : '' ?>>Claro</option>
        </select>
        <button class="btn" type="submit">Aplicar</button>
        <a class="btn btn-danger" href="logout.php">Salir</a>
      </form>
    </div>
  </header>

  <main class="content">
    <?php if ($mensaje !== ''): ?>
      <div class="alert-ok"><?= h($mensaje) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
      <div class="alert-err"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if ($vista === 'tablero'): ?>
      <div class="card">
        <h3>Tablero Principal — Saldo de Cuentas (<?= $simUsd ?> y <?= $simBs ?>)</h3>
        <p>Cuentas visibles: <strong><?= count($cuentasTablero) ?></strong> · Tasa activa: <strong>1 <?= $simUsd ?> = <?= number_format($tasaCambio, 2) ?> <?= $simBs ?></strong> · Saldo combinado visible: <strong><?= fmtDual($saldoTotalTablero, $config) ?></strong></p>

        <div class="summary-grid">
          <?php foreach ($cuentasTablero as $ct): ?>
            <a class="stat" href="?vista=nuevo_ie&amp;cuenta_id=<?= (int)$ct['id'] ?>" style="display:block;text-decoration:none;color:inherit;" title="Toca para registrar movimiento en <?= h($ct['nombre']) ?>">
              <span><?= h($ct['nombre']) ?> (<?= h($ct['tipo']) ?>)</span>
              <strong><?= fmtDual((float)$ct['saldo_actual'], $config) ?></strong>
              <small style="color:var(--muted);">Inicial: <?= fmtDual((float)$ct['saldo_inicial'], $config) ?> · <span style="color:var(--accent);">+ Registrar aquí</span></small>
            </a>
          <?php endforeach; ?>
        </div>

        <h3 style="margin-top:24px;">Tabla de Saldos por Cuenta</h3>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Cuenta</th>
                <th>Tipo</th>
                <th>Saldo Inicial</th>
                <th>Ingresos</th>
                <th>Egresos</th>
                <th>Saldo Actual</th>
                <th class="no-print">Tablero</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($cuentas as $ct): ?>
                <?php $visibleTab = (int)($ct['mostrar_en_tablero'] ?? 1) === 1; ?>
                <tr>
                  <td><a href="?vista=nuevo_ie&amp;cuenta_id=<?= (int)$ct['id'] ?>" style="color:var(--accent);font-weight:600;text-decoration:none;"><?= h($ct['nombre']) ?></a></td>
                  <td><?= h($ct['tipo']) ?></td>
                  <td><?= fmtDual((float)$ct['saldo_inicial'], $config) ?></td>
                  <td class="badge-in"><?= fmtDual((float)$ct['ingresos_calc'], $config) ?></td>
                  <td class="badge-out"><?= fmtDual((float)$ct['egresos_calc'], $config) ?></td>
                  <td><strong><?= fmtDual((float)$ct['saldo_actual'], $config) ?></strong></td>
                  <td class="no-print">
                    <form method="post" action="acciones.php" style="display:inline;">
                      <input type="hidden" name="accion" value="toggle_tablero_cuenta">
                      <input type="hidden" name="id" value="<?= (int)$ct['id'] ?>">
                      <input type="hidden" name="mostrar_en_tablero" value="<?= $visibleTab ? '0' : '1' ?>">
                      <input type="hidden" name="vista_retorno" value="tablero">
                      <button class="btn" type="submit"><?= $visibleTab ? 'Visible (Ocultar)' : 'Oculta (Mostrar)' ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php elseif ($vista === 'nuevo_ie'): ?>
      <div class="card">
        <h3>Nuevo ingreso / egreso</h3>
        <form method="post" action="acciones.php">
          <input type="hidden" name="accion" value="nuevo_movimiento">
          <input type="hidden" name="vista_retorno" value="nuevo_ie">
          <div class="grid-2">
            <div>
              <label>Categoría</label>
              <select name="categoria_id" required>
                <?php foreach ($categorias as $c): ?>
                  <option value="<?= (int)$c['id'] ?>"><?= h($c['nombre']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label>Fecha</label>
              <input type="date" name="fecha" value="<?= h(date('Y-m-d')) ?>" required>
            </div>
          </div>
          <div class="grid-2">
            <div>
              <label>Tipo</label>
              <select name="tipo">
                <option value="egreso">Egreso (-)</option>
                <option value="ingreso">Ingreso (+)</option>
              </select>
            </div>
            <div>
              <label>Cuenta</label>
              <select name="cuenta_id" required>
                <?php foreach ($cuentas as $ct): ?>
                  <option value="<?= (int)$ct['id'] ?>" <?= (int)$ct['id'] === $cuentaPreseleccionada ? 'selected' : '' ?>><?= h($ct['nombre']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="grid-2">
            <div>
              <label>Persona</label>
              <select name="persona_id">
                <option value="">Seleccione un registro</option>
                <?php foreach ($personas as $p): ?>
                  <option value="<?= (int)$p['id'] ?>"><?= h($p['nombre']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label>Moneda del monto ingresado</label>
              <select id="monedaNuevo" name="moneda_entrada" onchange="actualizarEquivNuevo()">
                <option value="usd"><?= $simUsd ?> (Dólares)</option>
                <option value="bs"><?= $simBs ?> (Bolívares)</option>
              </select>
            </div>
          </div>
          <div class="grid-2">
            <div>
              <label>Monto</label>
              <input id="montoNuevo" type="number" step="0.01" min="0.01" name="monto" placeholder="0.00" required oninput="actualizarEquivNuevo()">
              <div id="equivNuevo" class="equiv-box">Equivalente: <?= $simUsd ?> 0.00 / <?= $simBs ?> 0.00</div>
            </div>
            <div>
              <label>Notas</label>
              <textarea name="notas" rows="3" placeholder="Detalle u observación..."></textarea>
            </div>
          </div>
          <button class="btn btn-primary" type="submit">Guardar</button>
        </form>
      </div>

    <?php elseif ($vista === 'editar_ie' && $movEditar): ?>
      <div class="card">
        <h3>Modificar movimiento #<?= (int)$movEditar['id'] ?></h3>
        <form method="post" action="acciones.php">
          <input type="hidden" name="accion" value="editar_movimiento">
          <input type="hidden" name="id" value="<?= (int)$movEditar['id'] ?>">
          <input type="hidden" name="vista_retorno" value="buscar_ie">
          <div class="grid-2">
            <div>
              <label>Categoría</label>
              <select name="categoria_id" required>
                <?php foreach ($categorias as $c): ?>
                  <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === (int)$movEditar['categoria_id'] ? 'selected' : '' ?>>
                    <?= h($c['nombre']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label>Fecha</label>
              <input type="date" name="fecha" value="<?= h($movEditar['fecha']) ?>" required>
            </div>
          </div>
          <div class="grid-2">
            <div>
              <label>Tipo</label>
              <select name="tipo">
                <option value="egreso" <?= $movEditar['tipo'] === 'egreso' ? 'selected' : '' ?>>Egreso (-)</option>
                <option value="ingreso" <?= $movEditar['tipo'] === 'ingreso' ? 'selected' : '' ?>>Ingreso (+)</option>
              </select>
            </div>
            <div>
              <label>Cuenta</label>
              <select name="cuenta_id" required>
                <?php foreach ($cuentas as $ct): ?>
                  <option value="<?= (int)$ct['id'] ?>" <?= (int)$ct['id'] === (int)$movEditar['cuenta_id'] ? 'selected' : '' ?>>
                    <?= h($ct['nombre']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="grid-2">
            <div>
              <label>Persona</label>
              <select name="persona_id">
                <option value="">Seleccione un registro</option>
                <?php foreach ($personas as $p): ?>
                  <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === (int)$movEditar['persona_id'] ? 'selected' : '' ?>>
                    <?= h($p['nombre']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label>Moneda del monto</label>
              <select name="moneda_entrada">
                <option value="usd" selected><?= $simUsd ?> (Dólares)</option>
                <option value="bs"><?= $simBs ?> (Bolívares)</option>
              </select>
            </div>
          </div>
          <div class="grid-2">
            <div>
              <label>Monto (en <?= $simUsd ?>)</label>
              <input type="number" step="0.01" min="0.01" name="monto" value="<?= h((string)$movEditar['monto']) ?>" required>
            </div>
            <div>
              <label>Notas</label>
              <textarea name="notas" rows="3"><?= h($movEditar['notas']) ?></textarea>
            </div>
          </div>
          <div style="margin-bottom:12px;">
            <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;">
              <input type="checkbox" name="conservar_tasa_hist" value="1" <?= !empty($movEditar['tasa_registro']) ? 'checked' : '' ?> style="width:auto;margin:0;">
              Conservar tasa histórica de registro (<?= !empty($movEditar['tasa_registro']) ? h(number_format((float)$movEditar['tasa_registro'], 2)) : h(number_format($tasaCambio, 2)) ?>)
            </label>
          </div>
          <button class="btn btn-primary" type="submit">Actualizar</button>
          <a class="btn" href="?vista=buscar_ie">Cancelar</a>
        </form>
      </div>

    <?php elseif ($vista === 'buscar_ie'): ?>
      <div class="card">
        <h3>Búsqueda y modificación de ingresos / egresos</h3>
        <form method="get" class="grid-2">
          <input type="hidden" name="vista" value="buscar_ie">
          <div><label>Desde</label><input type="date" name="desde" value="<?= h($desde) ?>"></div>
          <div><label>Hasta</label><input type="date" name="hasta" value="<?= h($hasta) ?>"></div>
          <div>
            <label>Cuenta</label>
            <select name="filtro_cuenta">
              <option value="0">Todas las cuentas</option>
              <?php foreach ($cuentas as $ct): ?>
                <option value="<?= (int)$ct['id'] ?>" <?= $filtroCuenta === (int)$ct['id'] ? 'selected' : '' ?>>
                  <?= h($ct['nombre']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label>Persona</label>
            <select name="filtro_persona">
              <option value="0">Todas las personas</option>
              <?php foreach ($personas as $p): ?>
                <option value="<?= (int)$p['id'] ?>" <?= $filtroPersona === (int)$p['id'] ? 'selected' : '' ?>>
                  <?= h($p['nombre']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div><label>Texto / Nota</label><input type="text" name="q" value="<?= h($buscarTexto) ?>" placeholder="Buscar..."></div>
          <div style="display:flex;align-items:flex-end;"><button class="btn btn-primary" type="submit">Buscar</button></div>
        </form>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Fecha</th><th>Tipo</th><th>Cuenta</th><th>Persona</th><th>Monto (<?= $simUsd ?> / <?= $simBs ?>)</th><th>Notas</th><th class="no-print">Acciones</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($movimientos as $m): ?>
                <tr>
                  <td><?= h($m['fecha']) ?></td>
                  <td class="<?= $m['tipo'] === 'ingreso' ? 'badge-in' : 'badge-out' ?>"><?= h(strtoupper($m['tipo'])) ?></td>
                  <td><?= h($m['cuenta_nombre']) ?></td>
                  <td><?= h($m['persona_nombre'] ?? '-') ?></td>
                  <td><?= fmtDual((float)$m['monto'], $config, isset($m['tasa_registro']) && (float)$m['tasa_registro'] > 0 ? (float)$m['tasa_registro'] : null, isset($m['monto_bs_registro']) && (float)$m['monto_bs_registro'] > 0 ? (float)$m['monto_bs_registro'] : null) ?></td>
                  <td><?= h($m['notas']) ?></td>
                  <td class="no-print">
                    <a class="btn" href="?vista=editar_ie&amp;editar_id=<?= (int)$m['id'] ?>">Editar</a>
                    <form method="post" action="acciones.php" style="display:inline;" onsubmit="return confirm('¿Eliminar este movimiento?');">
                      <input type="hidden" name="accion" value="eliminar_movimiento">
                      <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                      <input type="hidden" name="vista_retorno" value="buscar_ie">
                      <button class="btn btn-danger" type="submit">Borrar</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php elseif ($vista === 'resumen'): ?>
      <div class="card">
        <h3>Resumen de ingresos / egresos (<?= $simUsd ?> y <?= $simBs ?>)</h3>
        <p><strong><?= h($config['nombre_entidad']) ?></strong> — <?= h($config['ubicacion']) ?> · Período: <?= h($desde) ?> a <?= h($hasta) ?> · Tasa: <strong>1 <?= $simUsd ?> = <?= number_format($tasaCambio, 2) ?> <?= $simBs ?></strong></p>
        <div class="summary-grid">
          <div class="stat">Saldo anterior<strong><?= fmtDual($saldoAnterior, $config) ?></strong></div>
          <div class="stat">(+) Total ingresos<strong><?= fmtDual($totalIngresos, $config) ?></strong></div>
          <div class="stat">(-) Total egresos<strong><?= fmtDual($totalEgresos, $config) ?></strong></div>
          <div class="stat">Total utilidad<strong><?= fmtDual($utilidadNeta, $config) ?></strong></div>
        </div>
      </div>

    <?php elseif ($vista === 'detalle_cuenta'): ?>
      <div class="card">
        <h3>Detalle Dinámico por Cuenta</h3>
        <p style="color:var(--muted);">Selecciona una cuenta, filtra por rango de fechas, tipo o palabra clave y revisa sus movimientos al instante.</p>

        <div class="account-tabs">
          <?php foreach ($cuentas as $ct): ?>
            <?php $isAct = (int)$ct['id'] === $cuentaDetalleId; ?>
            <a class="acc-tab <?= $isAct ? 'active' : '' ?>"
               href="?vista=detalle_cuenta&amp;cuenta_id=<?= (int)$ct['id'] ?>&amp;det_desde=<?= h($detalleDesde) ?>&amp;det_hasta=<?= h($detalleHasta) ?>&amp;det_tipo=<?= h($detalleTipo) ?>&amp;det_q=<?= urlencode($detalleTexto) ?>">
              <?= h($ct['nombre']) ?> · <?= $simUsd ?> <?= number_format((float)$ct['saldo_actual'], 2) ?>
            </a>
          <?php endforeach; ?>
        </div>

        <?php if ($cuentaSeleccionada): ?>
          <?php
            $flujoTotal = max(0.01, $ingresosPeriodoCuenta + $egresosPeriodoCuenta);
            $pctIng = round(($ingresosPeriodoCuenta / $flujoTotal) * 100, 1);
            $pctEgr = round(100 - $pctIng, 1);
          ?>
          <div class="summary-grid">
            <div class="stat">
              <span>Saldo Inicial</span>
              <strong><?= fmtDual((float)$cuentaSeleccionada['saldo_inicial'], $config) ?></strong>
            </div>
            <div class="stat">
              <span>Ingresos (Período)</span>
              <strong class="badge-in"><?= fmtDual($ingresosPeriodoCuenta, $config) ?></strong>
            </div>
            <div class="stat">
              <span>Egresos (Período)</span>
              <strong class="badge-out"><?= fmtDual($egresosPeriodoCuenta, $config) ?></strong>
            </div>
            <div class="stat">
              <span>Saldo Actual Total</span>
              <strong><?= fmtDual((float)$cuentaSeleccionada['saldo_actual'], $config) ?></strong>
            </div>
          </div>

          <div style="margin-top:12px;">
            <small style="color:var(--muted);">Proporción del período — Ingresos: <strong><?= $pctIng ?>%</strong> · Egresos: <strong><?= $pctEgr ?>%</strong></small>
            <div class="flow-bar">
              <div class="flow-in" style="width:<?= $pctIng ?>%;"></div>
              <div class="flow-out" style="width:<?= $pctEgr ?>%;"></div>
            </div>
          </div>

          <form method="get" class="grid-2" style="margin-top:18px;">
            <input type="hidden" name="vista" value="detalle_cuenta">
            <div>
              <label>Cuenta</label>
              <select name="cuenta_id" onchange="this.form.submit()">
                <?php foreach ($cuentas as $ct): ?>
                  <option value="<?= (int)$ct['id'] ?>" <?= (int)$ct['id'] === $cuentaDetalleId ? 'selected' : '' ?>>
                    <?= h($ct['nombre']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label>Tipo de movimiento</label>
              <select name="det_tipo" onchange="this.form.submit()">
                <option value="todos" <?= $detalleTipo === 'todos' ? 'selected' : '' ?>>Todos (Ingresos y Egresos)</option>
                <option value="ingreso" <?= $detalleTipo === 'ingreso' ? 'selected' : '' ?>>Solo Ingresos (+)</option>
                <option value="egreso" <?= $detalleTipo === 'egreso' ? 'selected' : '' ?>>Solo Egresos (-)</option>
              </select>
            </div>
            <div><label>Desde</label><input type="date" name="det_desde" value="<?= h($detalleDesde) ?>"></div>
            <div><label>Hasta</label><input type="date" name="det_hasta" value="<?= h($detalleHasta) ?>"></div>
            <div><label>Buscar en categoría, persona o nota</label><input id="filtroRapidoCuenta" type="text" name="det_q" value="<?= h($detalleTexto) ?>" placeholder="Escribe para filtrar en vivo..." onkeyup="filtrarTablaCuenta()"></div>
            <div style="display:flex;align-items:flex-end;gap:8px;flex-wrap:wrap;">
              <button class="btn btn-primary" type="submit">Filtrar</button>
              <a class="btn" href="?vista=detalle_cuenta&amp;cuenta_id=<?= $cuentaDetalleId ?>">Limpiar</a>
            </div>
          </form>

          <div class="table-wrap">
            <table id="tablaDetalleCuenta">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Tipo</th>
                  <th>Categoría</th>
                  <th>Persona</th>
                  <th>Monto (<?= $simUsd ?> / <?= $simBs ?>)</th>
                  <th>Notas</th>
                  <th class="no-print">Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($movimientosCuenta)): ?>
                  <tr><td colspan="7" style="color:var(--muted);">No hay movimientos para esta cuenta con los filtros actuales.</td></tr>
                <?php else: ?>
                  <?php foreach ($movimientosCuenta as $mc): ?>
                    <tr class="fila-mov-cuenta">
                      <td><?= h($mc['fecha']) ?></td>
                      <td class="<?= $mc['tipo'] === 'ingreso' ? 'badge-in' : 'badge-out' ?>"><?= h(strtoupper($mc['tipo'])) ?></td>
                      <td><?= h($mc['categoria_nombre']) ?></td>
                      <td><?= h($mc['persona_nombre'] ?? '-') ?></td>
                      <td><?= fmtDual((float)$mc['monto'], $config, isset($mc['tasa_registro']) && (float)$mc['tasa_registro'] > 0 ? (float)$mc['tasa_registro'] : null, isset($mc['monto_bs_registro']) && (float)$mc['monto_bs_registro'] > 0 ? (float)$mc['monto_bs_registro'] : null) ?></td>
                      <td><?= h($mc['notas']) ?></td>
                      <td class="no-print">
                        <a class="btn" href="?vista=editar_ie&amp;editar_id=<?= (int)$mc['id'] ?>">Editar</a>
                        <form method="post" action="acciones.php" style="display:inline;" onsubmit="return confirm('¿Eliminar este movimiento?');">
                          <input type="hidden" name="accion" value="eliminar_movimiento">
                          <input type="hidden" name="id" value="<?= (int)$mc['id'] ?>">
                          <input type="hidden" name="vista_retorno" value="detalle_cuenta">
                          <button class="btn btn-danger" type="submit">Borrar</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <p style="color:var(--muted);">Aún no hay cuentas creadas. Ve a <strong>Cuentas</strong> para registrar una.</p>
        <?php endif; ?>
      </div>

    <?php elseif ($vista === 'cuentas'): ?>
      <div class="card">
        <h3><?= $cuentaEditar ? 'Editar cuenta #' . (int)$cuentaEditar['id'] : 'Nueva cuenta' ?></h3>
        <form method="post" action="acciones.php" class="grid-2">
          <input type="hidden" name="accion" value="<?= $cuentaEditar ? 'editar_cuenta' : 'nueva_cuenta' ?>">
          <?php if ($cuentaEditar): ?>
            <input type="hidden" name="id" value="<?= (int)$cuentaEditar['id'] ?>">
          <?php endif; ?>
          <input type="hidden" name="vista_retorno" value="cuentas">

          <div>
            <label>Nombre de cuenta</label>
            <input type="text" name="nombre_cuenta" value="<?= h($cuentaEditar['nombre'] ?? '') ?>" required>
          </div>
          <div>
            <label>Tipo</label>
            <select name="tipo_cuenta">
              <?php $tipoSel = $cuentaEditar['tipo'] ?? 'ambos'; ?>
              <option value="ambos" <?= $tipoSel === 'ambos' ? 'selected' : '' ?>>Ambos</option>
              <option value="ingreso" <?= $tipoSel === 'ingreso' ? 'selected' : '' ?>>Ingreso</option>
              <option value="egreso" <?= $tipoSel === 'egreso' ? 'selected' : '' ?>>Egreso</option>
            </select>
          </div>
          <div>
            <label>Saldo inicial (en <?= $simUsd ?>)</label>
            <input type="number" step="0.01" name="saldo_inicial" value="<?= h((string)($cuentaEditar['saldo_inicial'] ?? '0.00')) ?>">
          </div>
          <div>
            <label>¿Desea mostrarla en pantalla del tablero?</label>
            <?php $mostSel = isset($cuentaEditar['mostrar_en_tablero']) ? (int)$cuentaEditar['mostrar_en_tablero'] : 1; ?>
            <select name="mostrar_en_tablero">
              <option value="1" <?= $mostSel === 1 ? 'selected' : '' ?>>Sí, mostrar en tablero</option>
              <option value="0" <?= $mostSel === 0 ? 'selected' : '' ?>>No, ocultar del tablero</option>
            </select>
          </div>
          <div style="display:flex;align-items:flex-end;gap:8px;flex-wrap:wrap;">
            <button class="btn btn-primary" type="submit"><?= $cuentaEditar ? 'Guardar Cambios' : 'Crear Cuenta' ?></button>
            <?php if ($cuentaEditar): ?>
              <a class="btn" href="?vista=cuentas">Cancelar</a>
            <?php endif; ?>
          </div>
        </form>

        <div class="table-wrap">
          <table>
            <thead>
              <tr><th>Cuenta</th><th>Tipo</th><th>Saldo Inicial</th><th>Saldo Actual</th><th>Tablero</th><th class="no-print">Acciones</th></tr>
            </thead>
            <tbody>
              <?php foreach ($cuentas as $ct): ?>
                <tr>
                  <td><?= h($ct['nombre']) ?></td>
                  <td><?= h($ct['tipo']) ?></td>
                  <td><?= fmtDual((float)$ct['saldo_inicial'], $config) ?></td>
                  <td><strong><?= fmtDual((float)$ct['saldo_actual'], $config) ?></strong></td>
                  <td><?= (int)($ct['mostrar_en_tablero'] ?? 1) === 1 ? 'Sí' : 'No' ?></td>
                  <td class="no-print">
                    <a class="btn" href="?vista=cuentas&amp;editar_cuenta_id=<?= (int)$ct['id'] ?>">Editar</a>
                    <form method="post" action="acciones.php" style="display:inline;" onsubmit="return confirm('¿Borrar esta cuenta?');">
                      <input type="hidden" name="accion" value="eliminar_cuenta">
                      <input type="hidden" name="id" value="<?= (int)$ct['id'] ?>">
                      <input type="hidden" name="vista_retorno" value="cuentas">
                      <button class="btn btn-danger" type="submit">Borrar</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php elseif ($vista === 'personas'): ?>
      <div class="card">
        <h3><?= $personaEditar ? 'Editar persona #' . (int)$personaEditar['id'] : 'Personas' ?></h3>
        <form method="post" action="acciones.php" class="grid-2">
          <input type="hidden" name="accion" value="<?= $personaEditar ? 'editar_persona' : 'nueva_persona' ?>">
          <?php if ($personaEditar): ?>
            <input type="hidden" name="id" value="<?= (int)$personaEditar['id'] ?>">
          <?php endif; ?>
          <input type="hidden" name="vista_retorno" value="personas">

          <div><label>Nombre</label><input type="text" name="nombre_persona" value="<?= h($personaEditar['nombre'] ?? '') ?>" required></div>
          <div><label>Identificación</label><input type="text" name="identificacion" value="<?= h($personaEditar['identificacion'] ?? '') ?>"></div>
          <div><label>Rol</label><input type="text" name="rol" value="<?= h($personaEditar['rol'] ?? 'General') ?>"></div>
          <div style="display:flex;align-items:flex-end;gap:8px;flex-wrap:wrap;">
            <button class="btn btn-primary" type="submit"><?= $personaEditar ? 'Actualizar Persona' : 'Guardar Persona' ?></button>
            <?php if ($personaEditar): ?>
              <a class="btn" href="?vista=personas">Cancelar</a>
            <?php endif; ?>
          </div>
        </form>

        <div class="table-wrap">
          <table>
            <thead><tr><th>Nombre</th><th>Identificación</th><th>Rol</th><th class="no-print">Acciones</th></tr></thead>
            <tbody>
              <?php foreach ($personas as $p): ?>
                <tr>
                  <td><?= h($p['nombre']) ?></td>
                  <td><?= h($p['identificacion']) ?></td>
                  <td><?= h($p['rol']) ?></td>
                  <td class="no-print">
                    <a class="btn" href="?vista=personas&amp;editar_persona_id=<?= (int)$p['id'] ?>">Editar</a>
                    <form method="post" action="acciones.php" style="display:inline;" onsubmit="return confirm('¿Borrar esta persona?');">
                      <input type="hidden" name="accion" value="eliminar_persona">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <input type="hidden" name="vista_retorno" value="personas">
                      <button class="btn btn-danger" type="submit">Borrar</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php elseif ($vista === 'categorias'): ?>
      <div class="card">
        <h3><?= $categoriaEditar ? 'Editar categoría #' . (int)$categoriaEditar['id'] : 'Categorías' ?></h3>
        <form method="post" action="acciones.php" class="grid-2">
          <input type="hidden" name="accion" value="<?= $categoriaEditar ? 'editar_categoria' : 'nueva_categoria' ?>">
          <?php if ($categoriaEditar): ?>
            <input type="hidden" name="id" value="<?= (int)$categoriaEditar['id'] ?>">
          <?php endif; ?>
          <input type="hidden" name="vista_retorno" value="categorias">

          <div><label>Nombre de categoría</label><input type="text" name="nombre_categoria" value="<?= h($categoriaEditar['nombre'] ?? '') ?>" required></div>
          <div style="display:flex;align-items:flex-end;gap:8px;flex-wrap:wrap;">
            <button class="btn btn-primary" type="submit"><?= $categoriaEditar ? 'Actualizar Categoría' : 'Agregar' ?></button>
            <?php if ($categoriaEditar): ?>
              <a class="btn" href="?vista=categorias">Cancelar</a>
            <?php endif; ?>
          </div>
        </form>

        <div class="table-wrap">
          <table>
            <thead><tr><th>ID</th><th>Categoría</th><th class="no-print">Acciones</th></tr></thead>
            <tbody>
              <?php foreach ($categorias as $c): ?>
                <tr>
                  <td><?= (int)$c['id'] ?></td>
                  <td><?= h($c['nombre']) ?></td>
                  <td class="no-print">
                    <a class="btn" href="?vista=categorias&amp;editar_categoria_id=<?= (int)$c['id'] ?>">Editar</a>
                    <form method="post" action="acciones.php" style="display:inline;" onsubmit="return confirm('¿Borrar esta categoría?');">
                      <input type="hidden" name="accion" value="eliminar_categoria">
                      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                      <input type="hidden" name="vista_retorno" value="categorias">
                      <button class="btn btn-danger" type="submit">Borrar</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

    <?php elseif ($vista === 'usuarios'): ?>
      <div class="card">
        <h3>Cambiar contraseña actual</h3>
        <form method="post" action="acciones.php" class="grid-2">
          <input type="hidden" name="accion" value="cambiar_clave">
          <input type="hidden" name="vista_retorno" value="usuarios">
          <div><label>Contraseña actual</label><input type="password" name="clave_actual" required></div>
          <div><label>Nueva contraseña (mín. 6 caracteres)</label><input type="password" name="clave_nueva" required></div>
          <div style="display:flex;align-items:flex-end;"><button class="btn btn-primary" type="submit">Actualizar Clave</button></div>
        </form>
      </div>
      <div class="card">
        <h3>Crear nuevo usuario</h3>
        <form method="post" action="acciones.php" class="grid-2">
          <input type="hidden" name="accion" value="nuevo_usuario">
          <input type="hidden" name="vista_retorno" value="usuarios">
          <div><label>Usuario (login)</label><input type="text" name="nuevo_usuario" required></div>
          <div><label>Nombre visible</label><input type="text" name="nombre_visible" required></div>
          <div><label>Contraseña (mín. 6 caracteres)</label><input type="password" name="clave_usuario" required></div>
          <div style="display:flex;align-items:flex-end;"><button class="btn btn-primary" type="submit">Crear Usuario</button></div>
        </form>
      </div>

    <?php elseif ($vista === 'perfil'): ?>
      <div class="card">
        <h3>Identificación, monedas y tasa de cambio</h3>
        <form method="post" action="acciones.php">
          <input type="hidden" name="accion" value="guardar_perfil">
          <input type="hidden" name="vista_retorno" value="perfil">
          <div class="grid-2">
            <div><label>Nombre</label><input type="text" name="nombre_entidad" value="<?= h($config['nombre_entidad']) ?>"></div>
            <div><label>Subtítulo</label><input type="text" name="subtitulo" value="<?= h($config['subtitulo']) ?>"></div>
            <div><label>Ubicación / Etiqueta</label><input type="text" name="ubicacion" value="<?= h($config['ubicacion']) ?>"></div>
            <div><label>Símbolo moneda base</label><input type="text" name="moneda_simbolo" value="<?= $simUsd ?>"></div>
            <div><label>Símbolo bolívares</label><input type="text" name="simbolo_secundario" value="<?= $simBs ?>"></div>
            <div><label>Tasa manual (<?= $simBs ?> por 1 <?= $simUsd ?>)</label><input type="number" step="0.0001" min="0.0001" name="tasa_cambio" value="<?= h(number_format($tasaCambio, 2, '.', '')) ?>" required></div>
          </div>
          <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            <button class="btn btn-primary" type="submit">Guardar Identificación y Tasa</button>
          </div>
        </form>
        <form method="post" action="acciones.php" style="margin-top:12px;">
          <input type="hidden" name="accion" value="sincronizar_bcv">
          <input type="hidden" name="vista_retorno" value="perfil">
          <button class="btn" type="submit">Consultar y Aplicar Tasa Oficial BCV Ahora</button>
        </form>
      </div>

    <?php elseif ($vista === 'utilidades'): ?>
      <div class="card">
        <h3>Respaldo Automático Programado por el Admin</h3>
        <p style="color:var(--muted);">
          Estado actual: <strong><?= $autoActivo ? "Activo — cada {$autoIntervalo} {$autoUnidad}" : "Desactivado" ?></strong>
          <?php if (!empty($config['ultimo_respaldo_en'])): ?>
            · Último respaldo: <strong><?= h((string)$config['ultimo_respaldo_en']) ?></strong> (<?= h((string)$config['ultimo_respaldo_archivo']) ?>)
          <?php endif; ?>
        </p>

        <form method="post" action="acciones.php" class="grid-2">
          <input type="hidden" name="accion" value="guardar_auto_respaldo">
          <input type="hidden" name="vista_retorno" value="utilidades">

          <div>
            <label>Respaldo automático</label>
            <select name="auto_respaldo_activo">
              <option value="1" <?= $autoActivo ? 'selected' : '' ?>>Activado</option>
              <option value="0" <?= !$autoActivo ? 'selected' : '' ?>>Desactivado</option>
            </select>
          </div>

          <div>
            <label>Cada cuánto tiempo (intervalo)</label>
            <input type="number" name="auto_respaldo_intervalo" min="1" max="9999" value="<?= $autoIntervalo ?>" required>
          </div>

          <div>
            <label>Unidad de tiempo</label>
            <select name="auto_respaldo_unidad">
              <option value="minutos" <?= $autoUnidad === 'minutos' ? 'selected' : '' ?>>Minutos</option>
              <option value="horas" <?= $autoUnidad === 'horas' ? 'selected' : '' ?>>Horas</option>
              <option value="dias" <?= $autoUnidad === 'dias' ? 'selected' : '' ?>>Días</option>
            </select>
          </div>

          <div style="display:flex;align-items:center;gap:8px;padding-top:16px;">
            <input type="checkbox" id="chkAhora" name="respaldar_ahora" value="1" style="width:auto;margin:0;">
            <label for="chkAhora" style="margin:0;">Generar un respaldo .SQL ahora mismo</label>
          </div>

          <div style="grid-column:1 / -1;display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            <button class="btn btn-primary" type="submit">Guardar Intervalo</button>
            <a class="btn" href="acciones.php?export=backup_sql">Descargar Respaldo Manual (.SQL)</a>
          </div>
        </form>

        <h3 style="margin-top:24px;">Respaldos Guardados en Servidor (<code>/backups</code>)</h3>
        <div class="table-wrap">
          <table>
            <thead>
              <tr><th>Archivo</th><th>Fecha</th><th>Tamaño</th><th>Acción</th></tr>
            </thead>
            <tbody>
              <?php if (empty($archivosRespaldo)): ?>
                <tr><td colspan="4" style="color:var(--muted);">Aún no hay respaldos guardados en la carpeta <code>backups/</code>.</td></tr>
              <?php else: ?>
                <?php foreach ($archivosRespaldo as $arc): ?>
                  <tr>
                    <td><?= h($arc['nombre']) ?></td>
                    <td><?= h($arc['fecha']) ?></td>
                    <td><?= h($arc['tamano']) ?></td>
                    <td><a class="btn" href="acciones.php?download_backup=<?= urlencode($arc['nombre']) ?>">Descargar</a></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <h3>Limpieza de Movimientos</h3>
        <form method="post" action="acciones.php">
          <input type="hidden" name="accion" value="borrar_movimientos">
          <input type="hidden" name="vista_retorno" value="utilidades">
          <label>Escribe <strong>BORRAR</strong> para vaciar todos los movimientos:</label>
          <input type="text" name="confirmar_borrado" placeholder="BORRAR" style="max-width:260px;">
          <button class="btn btn-danger" type="submit">Vaciar Movimientos</button>
        </form>
      </div>
    <?php endif; ?>
  </main>
</div>

<a class="mobile-fab" href="?vista=nuevo_ie<?= $cuentaDetalleId > 0 ? '&amp;cuenta_id=' . $cuentaDetalleId : '' ?>" aria-label="Nuevo movimiento" title="Nuevo Ingreso o Egreso">+</a>
<script>
const TASA_BS = <?= json_encode($tasaCambio) ?>;
const SIM_USD = <?= json_encode($config['moneda_simbolo'] ?? '$') ?>;
const SIM_BS = <?= json_encode($config['simbolo_secundario'] ?? 'Bs.') ?>;

function toggleMenu() {
  document.getElementById('sidebarMenu').classList.toggle('open');
}
document.addEventListener('DOMContentLoaded', function () {
  if (window.innerWidth <= 820) {
    document.querySelectorAll('#sidebarMenu .nav-link').forEach(function (el) {
      el.addEventListener('click', function () {
        const sb = document.getElementById('sidebarMenu');
        if (sb) sb.classList.remove('open');
      });
    });
  }
});
function previewTema() {
  const tema = document.getElementById('selTema').value;
  const modo = document.getElementById('selModo').value === '1' ? 'dark' : 'light';
  document.documentElement.setAttribute('data-theme', tema);
  document.documentElement.setAttribute('data-mode', modo);
}
function actualizarEquivNuevo() {
  const inp = document.getElementById('montoNuevo');
  const sel = document.getElementById('monedaNuevo');
  const box = document.getElementById('equivNuevo');
  if (!inp || !sel || !box) return;
  const val = parseFloat(inp.value) || 0;
  const rate = parseFloat(TASA_BS) || 1;
  let usd = val;
  let bs = val * rate;
  if (sel.value === 'bs') {
    bs = val;
    usd = rate > 0 ? (val / rate) : 0;
  }
  box.textContent = `Equivalente: ${SIM_USD} ${usd.toFixed(2)} / ${SIM_BS} ${bs.toFixed(2)}`;
}

function filtrarTablaCuenta() {
  const inp = document.getElementById('filtroRapidoCuenta');
  const tabla = document.getElementById('tablaDetalleCuenta');
  if (!inp || !tabla) return;
  const q = inp.value.toLowerCase().trim();
  const filas = tabla.querySelectorAll('tbody tr.fila-mov-cuenta');
  filas.forEach((tr) => {
    const texto = tr.textContent.toLowerCase();
    tr.style.display = texto.includes(q) ? '' : 'none';
  });
}
</script>
</body>
</html>
