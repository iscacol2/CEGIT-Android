<?php
require_once __DIR__ . '/config.php';

exigirSesion();
$config = obtenerConfig($pdo);

if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    $tasa = (float)($config['tasa_cambio'] ?? 1.0);
    if ($tasa <= 0) {
        $tasa = 1.0;
    }
    $simBs = (string)($config['simbolo_secundario'] ?? 'Bs.');
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="cegit_movimientos_' . date('Ymd_His') . '.xls"');
    echo "\xEF\xBB\xBF";
    echo "ID\tFecha\tTipo\tCategoria\tCuenta\tPersona\tMonto ($)\tMonto (" . $simBs . ")\tTasa Aplicada\tNotas\n";
    $rows = $pdo->query(
        "SELECT m.id, m.fecha, m.tipo, c.nombre AS cat, ct.nombre AS cta, p.nombre AS per,
                m.monto, m.tasa_registro, m.monto_bs_registro, m.notas
         FROM movimientos m
         JOIN categorias c ON m.categoria_id = c.id
         JOIN cuentas ct ON m.cuenta_id = ct.id
         LEFT JOIN personas p ON m.persona_id = p.id
         ORDER BY m.fecha DESC, m.id DESC"
    )->fetchAll();
    foreach ($rows as $r) {
        $mUsd = (float)$r['monto'];
        $tasaHist = ($r['tasa_registro'] !== null && (float)$r['tasa_registro'] > 0) ? (float)$r['tasa_registro'] : null;
        $tasaUsada = $tasaHist ?? $tasa;
        $mBs = ($r['monto_bs_registro'] !== null && (float)$r['monto_bs_registro'] > 0)
            ? (float)$r['monto_bs_registro']
            : ($mUsd * $tasaUsada);
        echo implode("\t", [
            $r['id'], $r['fecha'], strtoupper($r['tipo']),
            str_replace(["\t", "\n", "\r"], ' ', $r['cat']),
            str_replace(["\t", "\n", "\r"], ' ', $r['cta']),
            str_replace(["\t", "\n", "\r"], ' ', (string)$r['per']),
            number_format($mUsd, 2, '.', ''),
            number_format($mBs, 2, '.', ''),
            number_format($tasaUsada, 4, '.', ''),
            str_replace(["\t", "\n", "\r"], ' ', (string)$r['notas']),
        ]) . "\n";
    }
    exit;
}

if (isset($_GET['export']) && $_GET['export'] === 'backup_sql') {
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="backup_cegit_' . date('Ymd_His') . '.sql"');
    echo generarSqlBackup($pdo);
    exit;
}

if (isset($_GET['download_backup']) && basename((string)$_GET['download_backup']) !== '') {
    $file = basename((string)$_GET['download_backup']);
    $full = __DIR__ . '/backups/' . $file;
    if (preg_match('/^[a-zA-Z0-9_.-]+\.sql$/', $file) && is_file($full)) {
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        readfile($full);
        exit;
    }
    $_SESSION['flash_err'] = 'Archivo de respaldo no encontrado.';
    redirigir('index.php?vista=utilidades');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('index.php');
}

$accion = $_POST['accion'] ?? '';
$vistaRetorno = $_POST['vista_retorno'] ?? 'tablero';

try {
    if ($accion === 'actualizar_tasa') {
        $nuevaTasa = (float)str_replace(',', '.', (string)($_POST['tasa_cambio'] ?? '0'));
        if ($nuevaTasa <= 0) {
            throw new RuntimeException('La tasa de cambio debe ser mayor a 0.');
        }
        $stmt = $pdo->prepare("UPDATE configuracion_sistema SET tasa_cambio = :tasa WHERE id = :id");
        $stmt->execute([':tasa' => $nuevaTasa, ':id' => (int)$config['id']]);
        $_SESSION['flash_ok'] = 'Tasa de cambio actualizada a ' . number_format($nuevaTasa, 4) . '.';
    } elseif ($accion === 'sincronizar_bcv') {
        $tasaBcv = obtenerTasaBcvWeb();
        if ($tasaBcv === null || $tasaBcv <= 0) {
            throw new RuntimeException('No se pudo consultar el BCV automáticamente (revisa conexión a internet/SSL o ingresa la tasa manualmente).');
        }
        $stmt = $pdo->prepare("UPDATE configuracion_sistema SET tasa_cambio = :tasa WHERE id = :id");
        $stmt->execute([':tasa' => $tasaBcv, ':id' => (int)$config['id']]);
        $_SESSION['flash_ok'] = 'Tasa sincronizada desde BCV: 1 ' . ($config['moneda_simbolo'] ?? '$') . ' = ' . number_format($tasaBcv, 4) . ' ' . ($config['simbolo_secundario'] ?? 'Bs.') . '.';
    } elseif ($accion === 'guardar_tema') {
        $tema = in_array($_POST['tema_color'] ?? '', ['cyan', 'emerald', 'violet', 'amber'], true) ? $_POST['tema_color'] : 'cyan';
        $oscuro = ($_POST['modo_oscuro'] ?? '1') === '0' ? 0 : 1;
        $stmt = $pdo->prepare("UPDATE configuracion_sistema SET tema_color = :t, modo_oscuro = :m WHERE id = :id");
        $stmt->execute([':t' => $tema, ':m' => $oscuro, ':id' => $config['id']]);
        $_SESSION['flash_ok'] = 'Apariencia actualizada.';
    } elseif ($accion === 'guardar_auto_respaldo') {
        $activo = (($_POST['auto_respaldo_activo'] ?? '0') === '1') ? 1 : 0;
        $intervalo = max(1, min(9999, (int)($_POST['auto_respaldo_intervalo'] ?? 24)));
        $unidad = in_array($_POST['auto_respaldo_unidad'] ?? 'horas', ['minutos', 'horas', 'dias'], true)
            ? $_POST['auto_respaldo_unidad']
            : 'horas';
        $respaldarAhora = !empty($_POST['respaldar_ahora']);

        $stmt = $pdo->prepare(
            "UPDATE configuracion_sistema
             SET auto_respaldo_activo = :act, auto_respaldo_intervalo = :intv, auto_respaldo_unidad = :uni
             WHERE id = :id"
        );
        $stmt->execute([
            ':act' => $activo,
            ':intv' => $intervalo,
            ':uni' => $unidad,
            ':id' => (int)$config['id'],
        ]);

        if ($respaldarAhora) {
            $dirBackups = __DIR__ . '/backups';
            if (!is_dir($dirBackups)) {
                @mkdir($dirBackups, 0775, true);
            }
            $nombreArchivo = 'auto_backup_' . date('Ymd_His') . '.sql';
            $rutaCompleta = $dirBackups . '/' . $nombreArchivo;
            if (@file_put_contents($rutaCompleta, generarSqlBackup($pdo)) !== false) {
                $fechaSql = date('Y-m-d H:i:s');
                $pdo->prepare("UPDATE configuracion_sistema SET ultimo_respaldo_en = :f, ultimo_respaldo_archivo = :a WHERE id = :id")
                    ->execute([':f' => $fechaSql, ':a' => $nombreArchivo, ':id' => (int)$config['id']]);
            }
        }

        $_SESSION['flash_ok'] = 'Configuración de respaldo automático guardada.';
    } elseif ($accion === 'nuevo_movimiento') {
        $cat = (int)($_POST['categoria_id'] ?? 0);
        $cta = (int)($_POST['cuenta_id'] ?? 0);
        $per = !empty($_POST['persona_id']) ? (int)$_POST['persona_id'] : null;
        $fec = $_POST['fecha'] ?? date('Y-m-d');
        $tip = ($_POST['tipo'] ?? 'egreso') === 'ingreso' ? 'ingreso' : 'egreso';
        $monIngresado = (float)str_replace(',', '.', (string)($_POST['monto'] ?? '0'));
        $monedaEntrada = ($_POST['moneda_entrada'] ?? 'usd') === 'bs' ? 'bs' : 'usd';
        $tasaActual = (float)($config['tasa_cambio'] ?? 1.0);
        if ($tasaActual <= 0) {
            $tasaActual = 1.0;
        }
        if ($monIngresado <= 0) {
            throw new RuntimeException('Completa categoría, cuenta y un monto válido mayor a 0.');
        }
        if ($monedaEntrada === 'bs') {
            $monBsReg = round($monIngresado, 2);
            $mon = round($monIngresado / $tasaActual, 2);
        } else {
            $mon = round($monIngresado, 2);
            $monBsReg = round($mon * $tasaActual, 2);
        }
        $not = trim($_POST['notas'] ?? '');
        if ($cat <= 0 || $cta <= 0 || $mon <= 0) {
            throw new RuntimeException('Completa categoría, cuenta y un monto válido mayor a 0.');
        }
        $stmt = $pdo->prepare(
            "INSERT INTO movimientos (categoria_id, cuenta_id, persona_id, fecha, tipo, monto, tasa_registro, monto_bs_registro, notas)
             VALUES (:cat, :cta, :per, :fec, :tip, :mon, :tasa_reg, :bs_reg, :not)"
        );
        $stmt->execute([
            ':cat' => $cat,
            ':cta' => $cta,
            ':per' => $per,
            ':fec' => $fec,
            ':tip' => $tip,
            ':mon' => $mon,
            ':tasa_reg' => $tasaActual,
            ':bs_reg' => $monBsReg,
            ':not' => $not,
        ]);
        $_SESSION['flash_ok'] = 'Movimiento registrado.';
    } elseif ($accion === 'editar_movimiento') {
        $id = (int)($_POST['id'] ?? 0);
        $cat = (int)($_POST['categoria_id'] ?? 0);
        $cta = (int)($_POST['cuenta_id'] ?? 0);
        $per = !empty($_POST['persona_id']) ? (int)$_POST['persona_id'] : null;
        $fec = $_POST['fecha'] ?? date('Y-m-d');
        $tip = ($_POST['tipo'] ?? 'egreso') === 'ingreso' ? 'ingreso' : 'egreso';
        $monIngresado = (float)str_replace(',', '.', (string)($_POST['monto'] ?? '0'));
        $monedaEntrada = ($_POST['moneda_entrada'] ?? 'usd') === 'bs' ? 'bs' : 'usd';
        $tasaActual = (float)($config['tasa_cambio'] ?? 1.0);
        if ($tasaActual <= 0) {
            $tasaActual = 1.0;
        }
        if ($monIngresado <= 0) {
            throw new RuntimeException('Datos inválidos para actualizar el movimiento.');
        }
        $conservarTasaHist = !empty($_POST['conservar_tasa_hist']);
        $stPrev = $pdo->prepare("SELECT tasa_registro, monto_bs_registro FROM movimientos WHERE id = :id LIMIT 1");
        $stPrev->execute([':id' => $id]);
        $prevRow = $stPrev->fetch() ?: [];

        if ($conservarTasaHist && !empty($prevRow['tasa_registro']) && (float)$prevRow['tasa_registro'] > 0) {
            $tasaUsar = (float)$prevRow['tasa_registro'];
        } else {
            $tasaUsar = $tasaActual;
        }

        if ($monedaEntrada === 'bs') {
            $monBsReg = round($monIngresado, 2);
            $mon = round($monIngresado / $tasaUsar, 2);
        } else {
            $mon = round($monIngresado, 2);
            $monBsReg = round($mon * $tasaUsar, 2);
        }
        $not = trim($_POST['notas'] ?? '');
        if ($id <= 0 || $cat <= 0 || $cta <= 0 || $mon <= 0) {
            throw new RuntimeException('Datos inválidos para actualizar el movimiento.');
        }
        $stmt = $pdo->prepare(
            "UPDATE movimientos
             SET categoria_id = :cat, cuenta_id = :cta, persona_id = :per, fecha = :fec,
                 tipo = :tip, monto = :mon, tasa_registro = :tasa_reg, monto_bs_registro = :bs_reg, notas = :not
             WHERE id = :id"
        );
        $stmt->execute([
            ':cat' => $cat,
            ':cta' => $cta,
            ':per' => $per,
            ':fec' => $fec,
            ':tip' => $tip,
            ':mon' => $mon,
            ':tasa_reg' => $tasaUsar,
            ':bs_reg' => $monBsReg,
            ':not' => $not,
            ':id' => $id,
        ]);
        $_SESSION['flash_ok'] = 'Movimiento actualizado.';
    } elseif ($accion === 'eliminar_movimiento') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare("DELETE FROM movimientos WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $_SESSION['flash_ok'] = 'Movimiento eliminado.';
        }
    } elseif ($accion === 'nueva_cuenta') {
        $nombre = trim($_POST['nombre_cuenta'] ?? '');
        $tipo = in_array($_POST['tipo_cuenta'] ?? '', ['ingreso', 'egreso', 'ambos'], true) ? $_POST['tipo_cuenta'] : 'ambos';
        $saldo = (float)str_replace(',', '.', (string)($_POST['saldo_inicial'] ?? '0'));
        $mostrar = (($_POST['mostrar_en_tablero'] ?? '1') === '0') ? 0 : 1;
        if ($nombre === '') {
            throw new RuntimeException('El nombre de la cuenta es obligatorio.');
        }
        $stmt = $pdo->prepare("INSERT INTO cuentas (nombre, tipo, saldo_inicial, mostrar_en_tablero) VALUES (:n, :t, :s, :m)");
        $stmt->execute([':n' => $nombre, ':t' => $tipo, ':s' => $saldo, ':m' => $mostrar]);
        $_SESSION['flash_ok'] = 'Cuenta registrada.';
    } elseif ($accion === 'editar_cuenta') {
        $id = (int)($_POST['id'] ?? 0);
        $nombre = trim($_POST['nombre_cuenta'] ?? '');
        $tipo = in_array($_POST['tipo_cuenta'] ?? '', ['ingreso', 'egreso', 'ambos'], true) ? $_POST['tipo_cuenta'] : 'ambos';
        $saldo = (float)str_replace(',', '.', (string)($_POST['saldo_inicial'] ?? '0'));
        $mostrar = (($_POST['mostrar_en_tablero'] ?? '1') === '0') ? 0 : 1;
        if ($id <= 0 || $nombre === '') {
            throw new RuntimeException('Datos inválidos para editar la cuenta.');
        }
        $stmt = $pdo->prepare("UPDATE cuentas SET nombre = :n, tipo = :t, saldo_inicial = :s, mostrar_en_tablero = :m WHERE id = :id");
        $stmt->execute([':n' => $nombre, ':t' => $tipo, ':s' => $saldo, ':m' => $mostrar, ':id' => $id]);
        $_SESSION['flash_ok'] = 'Cuenta actualizada.';
    } elseif ($accion === 'eliminar_cuenta') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM movimientos WHERE cuenta_id = :id");
            $chk->execute([':id' => $id]);
            if ((int)$chk->fetchColumn() > 0) {
                throw new RuntimeException('No se puede borrar esta cuenta porque tiene movimientos asociados.');
            }
            $stmt = $pdo->prepare("DELETE FROM cuentas WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $_SESSION['flash_ok'] = 'Cuenta eliminada.';
        }
    } elseif ($accion === 'toggle_tablero_cuenta') {
        $id = (int)($_POST['id'] ?? 0);
        $mostrar = (($_POST['mostrar_en_tablero'] ?? '1') === '0') ? 0 : 1;
        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE cuentas SET mostrar_en_tablero = :m WHERE id = :id");
            $stmt->execute([':m' => $mostrar, ':id' => $id]);
            $_SESSION['flash_ok'] = 'Visibilidad en tablero actualizada.';
        }
    } elseif ($accion === 'nueva_persona') {
        $nombre = trim($_POST['nombre_persona'] ?? '');
        $ident = trim($_POST['identificacion'] ?? '');
        $rol = trim($_POST['rol'] ?? 'General');
        if ($nombre === '') {
            throw new RuntimeException('El nombre de la persona es obligatorio.');
        }
        $stmt = $pdo->prepare("INSERT INTO personas (nombre, identificacion, rol) VALUES (:n, :i, :r)");
        $stmt->execute([':n' => $nombre, ':i' => $ident, ':r' => $rol]);
        $_SESSION['flash_ok'] = 'Persona registrada.';
    } elseif ($accion === 'editar_persona') {
        $id = (int)($_POST['id'] ?? 0);
        $nombre = trim($_POST['nombre_persona'] ?? '');
        $ident = trim($_POST['identificacion'] ?? '');
        $rol = trim($_POST['rol'] ?? 'General');
        if ($id <= 0 || $nombre === '') {
            throw new RuntimeException('Datos inválidos para editar la persona.');
        }
        $stmt = $pdo->prepare("UPDATE personas SET nombre = :n, identificacion = :i, rol = :r WHERE id = :id");
        $stmt->execute([':n' => $nombre, ':i' => $ident, ':r' => $rol, ':id' => $id]);
        $_SESSION['flash_ok'] = 'Persona actualizada.';
    } elseif ($accion === 'eliminar_persona') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare("DELETE FROM personas WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $_SESSION['flash_ok'] = 'Persona eliminada.';
        }
    } elseif ($accion === 'nueva_categoria') {
        $nombre = trim($_POST['nombre_categoria'] ?? '');
        if ($nombre === '') {
            throw new RuntimeException('Indica el nombre de la categoría.');
        }
        $stmt = $pdo->prepare("INSERT INTO categorias (nombre) VALUES (:n)");
        $stmt->execute([':n' => $nombre]);
        $_SESSION['flash_ok'] = 'Categoría agregada.';
    } elseif ($accion === 'editar_categoria') {
        $id = (int)($_POST['id'] ?? 0);
        $nombre = trim($_POST['nombre_categoria'] ?? '');
        if ($id <= 0 || $nombre === '') {
            throw new RuntimeException('Indica un nombre válido para la categoría.');
        }
        $stmt = $pdo->prepare("UPDATE categorias SET nombre = :n WHERE id = :id");
        $stmt->execute([':n' => $nombre, ':id' => $id]);
        $_SESSION['flash_ok'] = 'Categoría actualizada.';
    } elseif ($accion === 'eliminar_categoria') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM movimientos WHERE categoria_id = :id");
            $chk->execute([':id' => $id]);
            if ((int)$chk->fetchColumn() > 0) {
                throw new RuntimeException('No se puede borrar esta categoría porque tiene movimientos asociados.');
            }
            $stmt = $pdo->prepare("DELETE FROM categorias WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $_SESSION['flash_ok'] = 'Categoría eliminada.';
        }
    } elseif ($accion === 'guardar_perfil') {
        $ent = trim($_POST['nombre_entidad'] ?? 'Finanzas Personales');
        $sub = trim($_POST['subtitulo'] ?? 'Cegit Ultra Futurista');
        $ubi = trim($_POST['ubicacion'] ?? 'Modo Offline Local');
        $mon = trim($_POST['moneda_simbolo'] ?? '$');
        $simBs = trim($_POST['simbolo_secundario'] ?? 'Bs.');
        $tasa = (float)str_replace(',', '.', (string)($_POST['tasa_cambio'] ?? $config['tasa_cambio'] ?? '1'));
        if ($mon === '') {
            $mon = '$';
        }
        if ($simBs === '') {
            $simBs = 'Bs.';
        }
        if ($tasa <= 0) {
            throw new RuntimeException('La tasa de cambio debe ser mayor a 0.');
        }
        $stmt = $pdo->prepare(
            "UPDATE configuracion_sistema
             SET nombre_entidad = :e, subtitulo = :s, ubicacion = :u,
                 moneda_simbolo = :m, simbolo_secundario = :sb, tasa_cambio = :tc
             WHERE id = :id"
        );
        $stmt->execute([
            ':e' => $ent,
            ':s' => $sub,
            ':u' => $ubi,
            ':m' => $mon,
            ':sb' => $simBs,
            ':tc' => $tasa,
            ':id' => $config['id'],
        ]);
        $_SESSION['flash_ok'] = 'Identificación y tasa guardadas.';
    } elseif ($accion === 'cambiar_clave') {
        $claveActual = (string)($_POST['clave_actual'] ?? '');
        $claveNueva = (string)($_POST['clave_nueva'] ?? '');
        if (strlen($claveNueva) < 6) {
            throw new RuntimeException('La nueva clave debe tener al menos 6 caracteres.');
        }
        $stU = $pdo->prepare("SELECT clave_hash FROM usuarios WHERE id = :id LIMIT 1");
        $stU->execute([':id' => (int)$_SESSION['usuario_id']]);
        $uRow = $stU->fetch();
        if (!$uRow || !password_verify($claveActual, $uRow['clave_hash'])) {
            throw new RuntimeException('La clave actual es incorrecta.');
        }
        $upd = $pdo->prepare("UPDATE usuarios SET clave_hash = :h WHERE id = :id");
        $upd->execute([':h' => password_hash($claveNueva, PASSWORD_DEFAULT), ':id' => (int)$_SESSION['usuario_id']]);
        $_SESSION['flash_ok'] = 'Clave actualizada.';
    } elseif ($accion === 'nuevo_usuario') {
        $nuevoUsr = trim($_POST['nuevo_usuario'] ?? '');
        $nombreVis = trim($_POST['nombre_visible'] ?? '');
        $claveUsr = (string)($_POST['clave_usuario'] ?? '');
        if ($nuevoUsr === '' || $nombreVis === '' || strlen($claveUsr) < 6) {
            throw new RuntimeException('Completa usuario, nombre y clave (mínimo 6 caracteres).');
        }
        $ins = $pdo->prepare("INSERT INTO usuarios (usuario, nombre_visible, clave_hash, rol) VALUES (:u, :n, :h, 'admin')");
        $ins->execute([':u' => $nuevoUsr, ':n' => $nombreVis, ':h' => password_hash($claveUsr, PASSWORD_DEFAULT)]);
        $_SESSION['flash_ok'] = 'Usuario creado.';
    } elseif ($accion === 'borrar_movimientos') {
        if (($_POST['confirmar_borrado'] ?? '') !== 'BORRAR') {
            throw new RuntimeException('Escribe BORRAR en mayúsculas para confirmar.');
        }
        $pdo->exec("DELETE FROM movimientos");
        $_SESSION['flash_ok'] = 'Movimientos eliminados.';
    }
} catch (Throwable $e) {
    $_SESSION['flash_err'] = $e->getMessage();
}

redirigir("index.php?vista=" . urlencode($vistaRetorno));
