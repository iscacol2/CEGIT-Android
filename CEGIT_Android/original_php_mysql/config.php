<?php
session_start();

$dbHost = '127.0.0.1';
$dbName = 'cegit_futurista';
$dbUser = 'root';
$dbPass = '123456';

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die("Error de conexión a MariaDB/MySQL: " . htmlspecialchars($e->getMessage()));
}

try {
    $pdo->query("SELECT mostrar_en_tablero FROM cuentas LIMIT 1");
} catch (Throwable $e) {
    $pdo->exec("ALTER TABLE cuentas ADD COLUMN mostrar_en_tablero TINYINT(1) NOT NULL DEFAULT 1");
}

$columnasConfig = [
    'simbolo_secundario' => "ALTER TABLE configuracion_sistema ADD COLUMN simbolo_secundario VARCHAR(15) NOT NULL DEFAULT 'Bs.'",
    'tasa_cambio' => "ALTER TABLE configuracion_sistema ADD COLUMN tasa_cambio DECIMAL(18,4) NOT NULL DEFAULT 1.0000",
    'auto_respaldo_activo' => "ALTER TABLE configuracion_sistema ADD COLUMN auto_respaldo_activo TINYINT(1) NOT NULL DEFAULT 0",
    'auto_respaldo_intervalo' => "ALTER TABLE configuracion_sistema ADD COLUMN auto_respaldo_intervalo INT NOT NULL DEFAULT 24",
    'auto_respaldo_unidad' => "ALTER TABLE configuracion_sistema ADD COLUMN auto_respaldo_unidad ENUM('minutos', 'horas', 'dias') NOT NULL DEFAULT 'horas'",
    'ultimo_respaldo_en' => "ALTER TABLE configuracion_sistema ADD COLUMN ultimo_respaldo_en DATETIME NULL",
    'ultimo_respaldo_archivo' => "ALTER TABLE configuracion_sistema ADD COLUMN ultimo_respaldo_archivo VARCHAR(255) NULL",
];
foreach ($columnasConfig as $col => $sqlAlter) {
    try {
        $pdo->query("SELECT {$col} FROM configuracion_sistema LIMIT 1");
    } catch (Throwable $e) {
        $pdo->exec($sqlAlter);
    }
}

$columnasMov = [
    'tasa_registro' => "ALTER TABLE movimientos ADD COLUMN tasa_registro DECIMAL(18,4) NULL",
    'monto_bs_registro' => "ALTER TABLE movimientos ADD COLUMN monto_bs_registro DECIMAL(18,2) NULL",
];
foreach ($columnasMov as $col => $sqlAlter) {
    try {
        $pdo->query("SELECT {$col} FROM movimientos LIMIT 1");
    } catch (Throwable $e) {
        $pdo->exec($sqlAlter);
    }
}

function obtenerConfig(PDO $pdo): array
{
    $cfg = $pdo->query("SELECT * FROM configuracion_sistema LIMIT 1")->fetch();
    if (!$cfg) {
        return [
            'id' => 1,
            'nombre_entidad' => 'Finanzas Personales',
            'subtitulo' => 'Cegit Ultra Futurista',
            'ubicacion' => 'Modo Offline Local',
            'moneda_simbolo' => '$',
            'simbolo_secundario' => 'Bs.',
            'tasa_cambio' => 1.0000,
            'tema_color' => 'cyan',
            'modo_oscuro' => 1,
            'auto_respaldo_activo' => 0,
            'auto_respaldo_intervalo' => 24,
            'auto_respaldo_unidad' => 'horas',
            'ultimo_respaldo_en' => null,
            'ultimo_respaldo_archivo' => null,
        ];
    }
    if ((float)($cfg['tasa_cambio'] ?? 0) <= 0) {
        $cfg['tasa_cambio'] = 1.0000;
    }
    if (empty($cfg['simbolo_secundario'])) {
        $cfg['simbolo_secundario'] = 'Bs.';
    }
    return $cfg;
}

function h(?string $val): string
{
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}


function obtenerTasaBcvWeb(): ?float
{
    $urls = [
        'https://www.bcv.org.ve/',
    ];

    foreach ($urls as $url) {
        $html = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
                CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            ]);
            $res = curl_exec($ch);
            if (is_string($res) && $res !== '') {
                $html = $res;
            }
            curl_close($ch);
        }

        if ($html === '' && ini_get('allow_url_fopen')) {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => 8,
                    'header' => "User-Agent: Mozilla/5.0\r\n",
                ],
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_host' => false,
                ],
            ]);
            $res = @file_get_contents($url, false, $ctx);
            if (is_string($res) && $res !== '') {
                $html = $res;
            }
        }

        if ($html !== '') {
            $limpio = preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $html);
            $limpio = preg_replace('/<style\b[^>]*>.*?<\/style>/is', ' ', (string)$limpio);
            $texto = html_entity_decode(strip_tags((string)$limpio), ENT_QUOTES | ENT_HTML5, 'UTF-8');

            // Buscar bloque USD en BCV y extraer primer número decimal razonable
            if (preg_match('/\bUSD\b.{0,180}?(\d{1,5}[\.,]\d{2,4})/is', $texto, $m)) {
                $numStr = str_replace(',', '.', $m[1]);
                $val = (float)$numStr;
                if ($val > 1 && $val < 1000000) {
                    return round($val, 4);
                }
            }
        }
    }

    return null;
}

function fmtDual(float $montoUsd, array $config, ?float $tasaFija = null, ?float $montoBsFijo = null): string
{
    $simUsd = h((string)($config['moneda_simbolo'] ?? '$'));
    $simBs = h((string)($config['simbolo_secundario'] ?? 'Bs.'));
    $tasaActual = (float)($config['tasa_cambio'] ?? 1.0);
    if ($tasaActual <= 0) {
        $tasaActual = 1.0;
    }

    if ($montoBsFijo !== null && $montoBsFijo > 0) {
        $montoBs = $montoBsFijo;
        $etiqueta = ($tasaFija !== null && $tasaFija > 0)
            ? " · Tasa reg: " . number_format($tasaFija, 2)
            : "";
    } elseif ($tasaFija !== null && $tasaFija > 0) {
        $montoBs = $montoUsd * $tasaFija;
        $etiqueta = " · Tasa reg: " . number_format($tasaFija, 2);
    } else {
        $montoBs = $montoUsd * $tasaActual;
        $etiqueta = "";
    }

    return "{$simUsd} " . number_format($montoUsd, 2) . " <small style=\"color:var(--muted);\">/ {$simBs} " . number_format($montoBs, 2) . h($etiqueta) . "</small>";
}

function redirigir(string $url): never
{
    header("Location: {$url}");
    exit;
}

function exigirSesion(): void
{
    if (empty($_SESSION['usuario_id'])) {
        redirigir('login.php');
    }
}

function generarSqlBackup(PDO $pdo): string
{
    $sql = "-- Respaldo Cegit Futurista (" . date('Y-m-d H:i:s') . ")\nSET NAMES utf8mb4;\n\n";
    foreach (['configuracion_sistema', 'categorias', 'cuentas', 'personas', 'movimientos', 'usuarios'] as $tabla) {
        $rows = $pdo->query("SELECT * FROM {$tabla}")->fetchAll();
        foreach ($rows as $row) {
            $cols = array_map(fn($c) => "`{$c}`", array_keys($row));
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row));
            $sql .= "INSERT INTO `{$tabla}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
        }
        $sql .= "\n";
    }
    return $sql;
}

function ejecutarRespaldoAutomaticoSiToca(PDO $pdo, array $config): array
{
    $activo = (int)($config['auto_respaldo_activo'] ?? 0) === 1;
    if (!$activo) {
        return $config;
    }

    $intervalo = max(1, (int)($config['auto_respaldo_intervalo'] ?? 24));
    $unidad = in_array($config['auto_respaldo_unidad'] ?? 'horas', ['minutos', 'horas', 'dias'], true)
        ? $config['auto_respaldo_unidad']
        : 'horas';

    $segundos = match ($unidad) {
        'minutos' => $intervalo * 60,
        'horas' => $intervalo * 3600,
        'dias' => $intervalo * 86400,
        default => $intervalo * 3600,
    };

    $ahoraTs = time();
    $ultimoTs = !empty($config['ultimo_respaldo_en']) ? strtotime((string)$config['ultimo_respaldo_en']) : 0;

    if ($ultimoTs > 0 && ($ahoraTs - $ultimoTs) < $segundos) {
        return $config;
    }

    $dirBackups = __DIR__ . '/backups';
    if (!is_dir($dirBackups)) {
        @mkdir($dirBackups, 0775, true);
    }

    $nombreArchivo = 'auto_backup_' . date('Ymd_His') . '.sql';
    $rutaCompleta = $dirBackups . '/' . $nombreArchivo;
    $contenidoSql = generarSqlBackup($pdo);

    if (@file_put_contents($rutaCompleta, $contenidoSql) !== false) {
        $fechaSql = date('Y-m-d H:i:s', $ahoraTs);
        $stmt = $pdo->prepare(
            "UPDATE configuracion_sistema SET ultimo_respaldo_en = :f, ultimo_respaldo_archivo = :a WHERE id = :id"
        );
        $stmt->execute([
            ':f' => $fechaSql,
            ':a' => $nombreArchivo,
            ':id' => (int)$config['id'],
        ]);
        $config['ultimo_respaldo_en'] = $fechaSql;
        $config['ultimo_respaldo_archivo'] = $nombreArchivo;
        $_SESSION['flash_ok'] = ($_SESSION['flash_ok'] ?? '') .
            (empty($_SESSION['flash_ok']) ? '' : ' · ') .
            "Respaldo automático generado: {$nombreArchivo}";
    }

    return $config;
}
