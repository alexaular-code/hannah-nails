<?php
/* ============================================================================
 *  Hannah Nails · SISTEMA DE GESTIÓN PARA SALÓN DE MANICURE Y PEDICURE
 *  v3.0 · Citas + Clientes + Servicios + Inventario + Caja + Twilio + Portal
 * ============================================================================ */

declare(strict_types=1);

const APP_NAME      = 'Hannah Nails';
const APP_VERSION   = '3.0';
const APP_TIMEZONE  = 'America/Caracas';
const SESSION_NAME  = 'innova_beauty_sid';
const CRON_KEY      = 'tu_clave_secreta';
const DEBUG         = false;

date_default_timezone_set(APP_TIMEZONE);
error_reporting(DEBUG ? E_ALL : E_ALL & ~E_DEPRECATED & ~E_NOTICE);

$enProduccion = (strpos(__DIR__, '/home/') === 0) || (strpos(__DIR__, '/if0_') !== false);

if ($enProduccion) {
    define('DB_HOST', ' ');
define('DB_NAME', ' ');
define('DB_USER', ' ');
define('DB_PASS', ' ');
} else {
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'innova_beauty');
    define('DB_USER', 'root');
    define('DB_PASS', '');
}

$UPLOAD_DIR   = __DIR__ . '/uploads';
$UPLOAD_FOTOS = $UPLOAD_DIR . '/citas';
$UPLOAD_VOZ   = $UPLOAD_DIR . '/voz';
$LOG_DIR      = __DIR__ . '/logs';
foreach ([$UPLOAD_DIR, $UPLOAD_FOTOS, $UPLOAD_VOZ, $LOG_DIR] as $d) {
    if (!is_dir($d)) @mkdir($d, 0755, true);
}

$LOGO_PATH   = __DIR__ . '/assets/logo.png';
$LOGO_BASE64 = file_exists($LOGO_PATH)
    ? 'data:image/png;base64,' . base64_encode(file_get_contents($LOGO_PATH))
    : '';

if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true,
        'samesite' => 'Lax', 'secure' => false,
    ]);
    session_start();
}

/* ═══════════════════════════════════════════════════════════════════════
 *  BASE DE DATOS
 * ═══════════════════════════════════════════════════════════════════════ */

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    try {
        $b = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $b->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "`
                  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (PDOException $e) {}
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    migrar($pdo);
    return $pdo;
}

function migrar(PDO $pdo): void {
    $Q = "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    $pdo->exec("CREATE TABLE IF NOT EXISTS sucursales (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL UNIQUE,
        direccion VARCHAR(255) NULL,
        telefono VARCHAR(30) NULL,
        encargado VARCHAR(100) NULL,
        activa TINYINT(1) NOT NULL DEFAULT 1,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        usuario VARCHAR(50) NOT NULL UNIQUE,
        nombre VARCHAR(100) NOT NULL,
        rol VARCHAR(50) NOT NULL DEFAULT 'Recepcionista',
        pass_hash VARCHAR(255) NOT NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        sucursal_id INT NULL,
        ultimo_acceso DATETIME NULL,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_usuario (usuario)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS clientes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(120) NOT NULL,
        telefono VARCHAR(30) NULL,
        email VARCHAR(120) NULL,
        fecha_nacimiento DATE NULL,
        alergias VARCHAR(255) NULL,
        notas TEXT NULL,
        password_hash VARCHAR(255) NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        puntos INT NOT NULL DEFAULT 0,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_nombre (nombre), INDEX idx_telefono (telefono)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS servicios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sucursal_id INT NULL,
        nombre VARCHAR(100) NOT NULL,
        categoria VARCHAR(40) NOT NULL DEFAULT 'Manicure',
        precio DECIMAL(10,2) NOT NULL DEFAULT 0,
        duracion_min INT NOT NULL DEFAULT 60,
        repeticion_dias INT NULL DEFAULT 21,
        descripcion VARCHAR(255) NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS citas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sucursal_id INT NULL,
        fecha DATE NOT NULL,
        hora_inicio TIME NOT NULL,
        hora_fin TIME NULL,
        cliente_id INT NULL,
        cliente_nombre VARCHAR(120) NOT NULL,
        cliente_telefono VARCHAR(30) NULL,
        servicio_id INT NULL,
        servicio_nombre VARCHAR(100) NOT NULL,
        profesional VARCHAR(100) NULL,
        precio DECIMAL(10,2) DEFAULT 0,
        descuento DECIMAL(10,2) DEFAULT 0,
        puntos_usados INT DEFAULT 0,
        total DECIMAL(10,2) DEFAULT 0,
        metodo_pago VARCHAR(30) NULL,
        estado VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE',
        notas VARCHAR(500) NULL,
        productos VARCHAR(500) NULL,
        usuario_id INT NULL,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP,
        actualizado DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_fecha (fecha), INDEX idx_cliente (cliente_id),
        INDEX idx_estado (estado)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS productos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sucursal_id INT NULL,
        nombre VARCHAR(120) NOT NULL,
        categoria VARCHAR(50) NOT NULL DEFAULT 'Esmalte',
        marca VARCHAR(80) NULL,
        unidad VARCHAR(20) NOT NULL DEFAULT 'unidad',
        stock DECIMAL(12,2) NOT NULL DEFAULT 0,
        stock_min DECIMAL(12,2) NOT NULL DEFAULT 3,
        costo DECIMAL(10,2) DEFAULT 0,
        precio DECIMAL(10,2) DEFAULT 0,
        codigo_barras VARCHAR(80) NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS cita_productos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cita_id INT NOT NULL,
        producto_id INT NOT NULL,
        cantidad DECIMAL(10,2) NOT NULL DEFAULT 1,
        INDEX idx_cita (cita_id)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS movimientos_inventario (
        id INT AUTO_INCREMENT PRIMARY KEY,
        producto_id INT NOT NULL,
        tipo VARCHAR(20) NOT NULL,
        cantidad DECIMAL(12,2) NOT NULL,
        stock_antes DECIMAL(12,2) NULL,
        stock_despues DECIMAL(12,2) NULL,
        motivo VARCHAR(255) NULL,
        cita_id INT NULL,
        usuario_id INT NULL,
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_prod (producto_id)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS cierres_caja (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sucursal_id INT NULL,
        fecha DATE NOT NULL,
        total_efectivo DECIMAL(12,2) DEFAULT 0,
        total_pago_movil DECIMAL(12,2) DEFAULT 0,
        total_transferencia DECIMAL(12,2) DEFAULT 0,
        total_punto DECIMAL(12,2) DEFAULT 0,
        total_zelle DECIMAL(12,2) DEFAULT 0,
        total_binance DECIMAL(12,2) DEFAULT 0,
        total_otro DECIMAL(12,2) DEFAULT 0,
        total_general DECIMAL(12,2) DEFAULT 0,
        num_citas INT DEFAULT 0,
        num_clientes INT DEFAULT 0,
        nota TEXT NULL,
        cerrado_por INT NULL,
        cerrado DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS recordatorios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cita_id INT NULL,
        cliente_id INT NULL,
        canal VARCHAR(20) NOT NULL DEFAULT 'WHATSAPP',
        destino VARCHAR(100) NULL,
        mensaje TEXT NULL,
        estado VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE',
        error VARCHAR(255) NULL,
        programado DATETIME NULL,
        enviado DATETIME NULL,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_estado (estado)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS config (
        clave VARCHAR(60) PRIMARY KEY,
        valor TEXT NULL,
        actualizado DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS auditoria (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
        usuario_id INT NULL,
        usuario VARCHAR(100) NULL,
        accion VARCHAR(50) NOT NULL,
        entidad VARCHAR(50) NULL,
        entidad_id VARCHAR(50) NULL,
        detalle TEXT NULL,
        ip VARCHAR(45) NULL,
        INDEX idx_fecha (fecha)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS cita_fotos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cita_id INT NULL,
        cliente_id INT NULL,
        tipo VARCHAR(20) NOT NULL DEFAULT 'ANTES',
        archivo VARCHAR(255) NOT NULL,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS puntos_historial (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cliente_id INT NOT NULL,
        puntos INT NOT NULL,
        saldo_despues INT NOT NULL,
        motivo VARCHAR(100) NULL,
        cita_id INT NULL,
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_cli (cliente_id)
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS consentimientos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cliente_id INT NOT NULL,
        cita_id INT NULL,
        alergias_declaradas VARCHAR(500) NULL,
        firma_base64 MEDIUMTEXT NULL,
        acepto TINYINT(1) DEFAULT 1,
        ip VARCHAR(45) NULL,
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS pagos_online (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cita_id INT NULL,
        proveedor VARCHAR(30) NOT NULL,
        external_id VARCHAR(255) NULL,
        monto DECIMAL(12,2) NOT NULL,
        moneda VARCHAR(10) DEFAULT 'USD',
        estado VARCHAR(30) NOT NULL DEFAULT 'PENDIENTE',
        url_pago VARCHAR(500) NULL,
        payload_json MEDIUMTEXT NULL,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $Q");

    $pdo->exec("CREATE TABLE IF NOT EXISTS voz_audios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cita_id INT NULL,
        texto TEXT NULL,
        archivo_mp3 VARCHAR(255) NULL,
        creado DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $Q");

    /* ── Seeds ── */
    $n = (int)$pdo->query("SELECT COUNT(*) FROM sucursales")->fetchColumn();
    if ($n === 0) {
        $pdo->exec("INSERT INTO sucursales (nombre,direccion,telefono,encargado,activa)
                    VALUES ('Sucursal Principal','—','—','Admin',1)");
    }
    $sucId = (int)$pdo->query("SELECT id FROM sucursales ORDER BY id LIMIT 1")->fetchColumn();

    $n = (int)$pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn();
    if ($n === 0) {
        $st = $pdo->prepare("INSERT INTO usuarios (usuario,nombre,rol,pass_hash,activo,sucursal_id) VALUES (?,?,?,?,1,?)");
        $st->execute(['admin','Administrador','Administrador', password_hash('admin2026', PASSWORD_DEFAULT), $sucId]);
        $st->execute(['recepcion','Recepción','Recepcionista', password_hash('recepcion2026', PASSWORD_DEFAULT), $sucId]);
        $st->execute(['manicurista1','Manicurista 1','Manicurista', password_hash('manicurista2026', PASSWORD_DEFAULT), $sucId]);
    }

    $n = (int)$pdo->query("SELECT COUNT(*) FROM servicios")->fetchColumn();
    if ($n === 0) {
        $seed = [
            ['Manicure Tradicional','Manicure',8.00,45,15,'Limpieza, corte, lima y esmalte'],
            ['Manicure Semipermanente','Manicure',15.00,60,21,'Esmaltado en gel UV'],
            ['Uñas Acrílicas','Acrílicas',25.00,120,21,'Extensión en acrílico'],
            ['Uñas en Gel','Acrílicas',22.00,120,21,'Extensión en gel'],
            ['Pedicure Tradicional','Pedicure',10.00,60,30,'Cuidado de pies'],
            ['Pedicure Spa','Pedicure',18.00,90,30,'Exfoliación y masaje'],
            ['Kapping','Acrílicas',20.00,90,21,'Refuerzo sobre uña natural'],
            ['Retiro de Acrílicas','Acrílicas',8.00,40,0,'Retiro con torno'],
            ['Diseño / Nail Art','Diseño',5.00,20,0,'Decoración por uña'],
            ['Recubrimiento','Manicure',12.00,50,15,'Base y esmalte'],
        ];
        $st = $pdo->prepare("INSERT INTO servicios (sucursal_id,nombre,categoria,precio,duracion_min,repeticion_dias,descripcion) VALUES (?,?,?,?,?,?,?)");
        foreach ($seed as $s) $st->execute([$sucId, ...$s]);
    }

    $n = (int)$pdo->query("SELECT COUNT(*) FROM productos")->fetchColumn();
    if ($n === 0) {
        $seed = [
            ['Esmalte Rojo Clásico','Esmalte','OPI','unidad',10,3,3.50,6.00],
            ['Esmalte Blanco Perla','Esmalte','OPI','unidad',8,3,3.50,6.00],
            ['Esmalte Rosa Nude','Esmalte','Essie','unidad',6,3,3.00,5.50],
            ['Acrílico Blanco','Acrílico','NSI','g',500,200,0.05,0.12],
            ['Acrílico Transparente','Acrílico','NSI','g',400,200,0.05,0.12],
            ['Monómero','Acrílico','NSI','ml',800,300,0.03,0.08],
            ['Gel Base','Gel','CND','ml',300,100,0.10,0.25],
            ['Gel Top Coat','Gel','CND','ml',250,100,0.12,0.28],
            ['Tips Naturales x100','Tips','Kiss','par',20,5,0.50,1.20],
            ['Lima 180','Lima','—','unidad',30,10,0.80,2.00],
            ['Removedor Acetona','Removedor','—','ml',1000,500,0.02,0.05],
            ['Pincel Acrílico #8','Pincel','—','unidad',5,2,4.00,8.00],
            ['Piedras Decorativas x50','Decoración','—','kit',15,5,1.50,3.50],
            ['Crema de Manos','Cuidado','—','ml',500,200,0.03,0.08],
        ];
        $st = $pdo->prepare("INSERT INTO productos (sucursal_id,nombre,categoria,marca,unidad,stock,stock_min,costo,precio,activo) VALUES (?,?,?,?,?,?,?,?,?,1)");
        foreach ($seed as $p) $st->execute([$sucId, ...$p]);
    }

    $defaults = [
        'twilio_sid'=>'', 'twilio_token'=>'', 'twilio_from'=>'',
        'twilio_canal'=>'WHATSAPP', 'recordatorio_h'=>'24',
        'nombre_negocio'=>APP_NAME,
        'puntos_por_dolar'=>'1', 'puntos_valor_descuento'=>'100',
        'nivel_plata'=>'200', 'nivel_oro'=>'500', 'nivel_diamante'=>'1000',
    ];
    foreach ($defaults as $k=>$v) {
        $st = $pdo->prepare("SELECT clave FROM config WHERE clave=?");
        $st->execute([$k]);
        if (!$st->fetch()) $pdo->prepare("INSERT INTO config (clave,valor) VALUES (?,?)")->execute([$k,$v]);
    }
}

/* ═══════════════════════════════════════════════════════════════════════
 *  HELPERS
 * ═══════════════════════════════════════════════════════════════════════ */

function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_check(?string $t): void { if (!$t || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) json_error('CSRF inválido', 419); }
function json_out($d, int $c = 200): void {
    http_response_code($c);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function json_error(string $m, int $c = 400): void { json_out(['error'=>$m], $c); }
function body_json(): array { $r = file_get_contents('php://input'); if (!$r) return []; $j = json_decode($r, true); return is_array($j) ? $j : []; }
function current_user(): ?array { return $_SESSION['usuario'] ?? null; }
function current_cliente(): ?array { return $_SESSION['cliente'] ?? null; }
function require_user(): array { $u = current_user(); if (!$u) json_error('No autenticado', 401); return $u; }

function cfg(string $k, $d = null) {
    static $c = null;
    if ($c === null) {
        $c = [];
        try { foreach (db()->query("SELECT clave,valor FROM config")->fetchAll() as $r) $c[$r['clave']] = $r['valor']; }
        catch (Throwable $e) {}
    }
    return $c[$k] ?? $d;
}
function set_cfg(string $k, string $v): void {
    db()->prepare("INSERT INTO config (clave,valor) VALUES (?,?)
        ON DUPLICATE KEY UPDATE valor=VALUES(valor)")->execute([$k, $v]);
    auditar('set_config','config',$k);
}
function auditar(string $accion, ?string $ent = null, $entId = null, $detalle = null): void {
    try {
        $u = $_SESSION['usuario'] ?? null;
        $c = $_SESSION['cliente'] ?? null;
        $st = db()->prepare("INSERT INTO auditoria (usuario_id,usuario,accion,entidad,entidad_id,detalle,ip) VALUES (?,?,?,?,?,?,?)");
        $st->execute([
            $u['id'] ?? null,
            $u['nombre'] ?? ($c ? 'PORTAL:'.$c['nombre'] : null),
            $accion, $ent,
            $entId !== null ? (string)$entId : null,
            $detalle !== null ? (is_array($detalle) ? json_encode($detalle, JSON_UNESCAPED_UNICODE) : (string)$detalle) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {}
}

/* ═══════════════════════════════════════════════════════════════════════
 *  PERMISOS
 * ═══════════════════════════════════════════════════════════════════════ */

function rol_actual(): string { $u = current_user(); return $u['rol'] ?? ''; }
function puede_crear(): bool { return in_array(rol_actual(), ['Administrador','Recepcionista','Manicurista'], true); }
function puede_editar(): bool { return in_array(rol_actual(), ['Administrador','Recepcionista'], true); }
function puede_admin(): bool { return rol_actual() === 'Administrador'; }

function require_crear(): void { if (!puede_crear()) json_error('🚫 Sin permiso para crear', 403); }
function require_editor(): void { if (!puede_editar()) json_error('🚫 Sin permiso para editar', 403); }
function require_admin(): void { if (!puede_admin()) json_error('🚫 Solo Administrador', 403); }

function sucursal_activa(): ?int {
    $u = current_user();
    if (!$u) return null;
    if ($u['rol'] === 'Administrador') return null;
    return null;
}

/* ═══════════════════════════════════════════════════════════════════════
 *  CRUD CITAS
 * ═══════════════════════════════════════════════════════════════════════ */

const SQL_CITA = "SELECT c.id, c.fecha, c.hora_inicio AS horaInicio, c.hora_fin AS horaFin,
    c.cliente_id AS clienteId, c.cliente_nombre AS clienteNombre, c.cliente_telefono AS clienteTelefono,
    c.servicio_id AS servicioId, c.servicio_nombre AS servicioNombre, c.profesional,
    c.precio, c.descuento, c.puntos_usados AS puntosUsados, c.total,
    c.metodo_pago AS metodoPago, c.estado, c.notas, c.productos,
    UNIX_TIMESTAMP(c.creado)*1000 AS timestamp
    FROM citas c";

const ESTADOS_VALIDOS = ['PENDIENTE','CONFIRMADA','EN_PROCESO','COMPLETADA','CANCELADA','NO_ASISTIO'];
const METODOS_PAGO = ['EFECTIVO','PAGO_MOVIL','TRANSFERENCIA','PUNTO','ZELLE','BINANCE','OTRO'];

function norm_cita(array $c): array {
    $c['id'] = (int)$c['id'];
    foreach (['precio','descuento','total'] as $k) $c[$k] = (float)$c[$k];
    $c['puntosUsados'] = (int)$c['puntosUsados'];
    $c['clienteId'] = $c['clienteId'] !== null ? (int)$c['clienteId'] : null;
    $c['servicioId'] = $c['servicioId'] !== null ? (int)$c['servicioId'] : null;
    $c['timestamp'] = (int)($c['timestamp'] ?? 0);
    return $c;
}
function listar_citas(): array {
    return array_map('norm_cita', db()->query(SQL_CITA . " ORDER BY c.fecha DESC, c.hora_inicio DESC, c.id DESC")->fetchAll());
}
function obtener_cita(int $id): ?array {
    $st = db()->prepare(SQL_CITA . " WHERE c.id=?");
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ? norm_cita($r) : null;
}
function guardar_cita(array $c, array $usuario): array {
    $id = (int)($c['id'] ?? 0);
    $estado = strtoupper(trim($c['estado'] ?? 'PENDIENTE'));
    if (!in_array($estado, ESTADOS_VALIDOS, true)) $estado = 'PENDIENTE';
    $metodo = strtoupper(trim($c['metodoPago'] ?? ''));
    if ($metodo && !in_array($metodo, METODOS_PAGO, true)) $metodo = 'OTRO';

    $precio = (float)($c['precio'] ?? 0);
    $desc   = (float)($c['descuento'] ?? 0);
    $puntos = (int)($c['puntosUsados'] ?? 0);
    $total  = max(0, $precio - $desc);

    $fecha = $c['fecha'] ?? null;
    $horaIni = $c['horaInicio'] ?? null;
    if (!$fecha) throw new Exception('Fecha obligatoria');
    if (!$horaIni) throw new Exception('Hora obligatoria');
    if (empty(trim($c['clienteNombre'] ?? ''))) throw new Exception('Cliente obligatorio');
    if (empty(trim($c['servicioNombre'] ?? ''))) throw new Exception('Servicio obligatorio');

    $vals = [
        $fecha, $horaIni, $c['horaFin'] ?: null,
        !empty($c['clienteId']) ? (int)$c['clienteId'] : null,
        trim($c['clienteNombre']), trim($c['clienteTelefono'] ?? ''),
        !empty($c['servicioId']) ? (int)$c['servicioId'] : null,
        trim($c['servicioNombre']),
        trim($c['profesional'] ?? ''),
        $precio, $desc, $puntos, $total,
        $metodo ?: null, $estado,
        trim($c['notas'] ?? ''), trim($c['productos'] ?? ''),
    ];

    if ($id > 0) {
        $vals[] = $id;
        db()->prepare("UPDATE citas SET fecha=?,hora_inicio=?,hora_fin=?,cliente_id=?,cliente_nombre=?,cliente_telefono=?,
            servicio_id=?,servicio_nombre=?,profesional=?,precio=?,descuento=?,puntos_usados=?,total=?,metodo_pago=?,estado=?,notas=?,productos=? WHERE id=?")->execute($vals);
        auditar('editar_cita','cita',$id);
    } else {
        $vals[] = $usuario['id'] ?? null;
        db()->prepare("INSERT INTO citas
            (fecha,hora_inicio,hora_fin,cliente_id,cliente_nombre,cliente_telefono,
             servicio_id,servicio_nombre,profesional,precio,descuento,puntos_usados,total,metodo_pago,estado,notas,productos,usuario_id)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute($vals);
        $id = (int)db()->lastInsertId();
        auditar('crear_cita','cita',$id);
    }

    if (!empty($c['productosUsados']) && is_array($c['productosUsados'])) {
        consumir_productos_cita($id, $c['productosUsados']);
    }
    if (!empty($c['clienteId']) && $estado === 'COMPLETADA') {
        otorgar_puntos_cita($id, (int)$c['clienteId'], $total, $puntos);
    }
    return obtener_cita($id);
}
function eliminar_cita(int $id): void {
    try { consumir_productos_cita($id, []); } catch (Throwable $e) {}
    db()->prepare("DELETE FROM citas WHERE id=?")->execute([$id]);
    auditar('eliminar_cita','cita',$id);
}

/* ═══════════════════════════════════════════════════════════════════════
 *  CLIENTES
 * ═══════════════════════════════════════════════════════════════════════ */

function listar_clientes(): array {
    return db()->query("SELECT id,nombre,telefono,email,fecha_nacimiento AS fechaNacimiento,
        alergias,notas,activo,puntos, UNIX_TIMESTAMP(creado)*1000 AS timestamp
        FROM clientes ORDER BY nombre ASC")->fetchAll();
}
function guardar_cliente(array $c): int {
    $id = (int)($c['id'] ?? 0);
    $nombre = trim($c['nombre'] ?? '');
    if (!$nombre) throw new Exception('Nombre obligatorio');
    $vals = [
        $nombre, trim($c['telefono'] ?? ''), trim($c['email'] ?? ''),
        $c['fechaNacimiento'] ?: null, trim($c['alergias'] ?? ''), trim($c['notas'] ?? ''),
    ];
    if ($id > 0) {
        $vals[] = $id;
        db()->prepare("UPDATE clientes SET nombre=?,telefono=?,email=?,fecha_nacimiento=?,alergias=?,notas=? WHERE id=?")->execute($vals);
        auditar('editar_cliente','cliente',$id);
    } else {
        db()->prepare("INSERT INTO clientes (nombre,telefono,email,fecha_nacimiento,alergias,notas) VALUES (?,?,?,?,?,?)")->execute($vals);
        $id = (int)db()->lastInsertId();
        auditar('crear_cliente','cliente',$id);
    }
    return $id;
}
function eliminar_cliente(int $id): void {
    db()->prepare("DELETE FROM clientes WHERE id=?")->execute([$id]);
    auditar('eliminar_cliente','cliente',$id);
}
function set_password_cliente(int $id, string $pass): void {
    if (strlen($pass) < 4) throw new Exception('Contraseña muy corta');
    db()->prepare("UPDATE clientes SET password_hash=?, activo=1 WHERE id=?")
        ->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
    auditar('set_cliente_pass','cliente',$id);
}

/* ═══════════════════════════════════════════════════════════════════════
 *  SERVICIOS
 * ═══════════════════════════════════════════════════════════════════════ */

function listar_servicios(bool $soloActivos = false): array {
    $w = $soloActivos ? " WHERE activo=1" : "";
    $rows = db()->query("SELECT id,nombre,categoria,precio,duracion_min AS duracionMin,
        repeticion_dias AS repeticionDias,descripcion,activo FROM servicios $w ORDER BY categoria, nombre")->fetchAll();
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['precio'] = (float)$r['precio'];
        $r['duracionMin'] = (int)$r['duracionMin'];
        $r['repeticionDias'] = $r['repeticionDias'] !== null ? (int)$r['repeticionDias'] : null;
        $r['activo'] = (int)$r['activo'];
    }
    return $rows;
}
function guardar_servicio(array $s): int {
    $id = (int)($s['id'] ?? 0);
    $nombre = trim($s['nombre'] ?? '');
    if (!$nombre) throw new Exception('Nombre obligatorio');
    $vals = [
        $nombre, trim($s['categoria'] ?? 'Manicure'),
        (float)($s['precio'] ?? 0),
        (int)($s['duracionMin'] ?? 60),
        isset($s['repeticionDias']) && $s['repeticionDias'] !== '' && $s['repeticionDias'] !== null ? (int)$s['repeticionDias'] : null,
        trim($s['descripcion'] ?? ''),
        !empty($s['activo']) ? 1 : 0,
    ];
    if ($id > 0) {
        $vals[] = $id;
        db()->prepare("UPDATE servicios SET nombre=?,categoria=?,precio=?,duracion_min=?,repeticion_dias=?,descripcion=?,activo=? WHERE id=?")->execute($vals);
        auditar('editar_servicio','servicio',$id);
    } else {
        db()->prepare("INSERT INTO servicios (nombre,categoria,precio,duracion_min,repeticion_dias,descripcion,activo) VALUES (?,?,?,?,?,?,?)")->execute($vals);
        $id = (int)db()->lastInsertId();
        auditar('crear_servicio','servicio',$id);
    }
    return $id;
}
function eliminar_servicio(int $id): void {
    db()->prepare("DELETE FROM servicios WHERE id=?")->execute([$id]);
    auditar('eliminar_servicio','servicio',$id);
}

/* ═══════════════════════════════════════════════════════════════════════
 *  INVENTARIO
 * ═══════════════════════════════════════════════════════════════════════ */

function listar_productos(bool $soloActivos = true): array {
    $w = $soloActivos ? " WHERE activo=1" : "";
    $rows = db()->query("SELECT id,nombre,categoria,marca,unidad,stock,stock_min AS stockMin,
        costo,precio,codigo_barras AS codigoBarras,activo FROM productos $w ORDER BY categoria, nombre")->fetchAll();
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        foreach (['stock','stockMin','costo','precio'] as $k) $r[$k] = (float)$r[$k];
        $r['activo'] = (int)$r['activo'];
        $r['bajoStock'] = $r['stock'] <= $r['stockMin'];
    }
    return $rows;
}
function guardar_producto(array $p): int {
    $id = (int)($p['id'] ?? 0);
    $nom = trim($p['nombre'] ?? '');
    if (!$nom) throw new Exception('Nombre obligatorio');
    $vals = [
        $nom, trim($p['categoria'] ?? 'Esmalte'), trim($p['marca'] ?? ''),
        trim($p['unidad'] ?? 'unidad'),
        (float)($p['stock'] ?? 0), (float)($p['stockMin'] ?? 3),
        (float)($p['costo'] ?? 0), (float)($p['precio'] ?? 0),
        trim($p['codigoBarras'] ?? ''), !empty($p['activo']) ? 1 : 0,
    ];
    if ($id > 0) {
        $vals[] = $id;
        db()->prepare("UPDATE productos SET nombre=?,categoria=?,marca=?,unidad=?,stock=?,stock_min=?,costo=?,precio=?,codigo_barras=?,activo=? WHERE id=?")->execute($vals);
        auditar('editar_producto','producto',$id);
    } else {
        db()->prepare("INSERT INTO productos (nombre,categoria,marca,unidad,stock,stock_min,costo,precio,codigo_barras,activo) VALUES (?,?,?,?,?,?,?,?,?,?)")->execute($vals);
        $id = (int)db()->lastInsertId();
        auditar('crear_producto','producto',$id);
    }
    return $id;
}
function eliminar_producto(int $id): void {
    db()->prepare("DELETE FROM productos WHERE id=?")->execute([$id]);
    auditar('eliminar_producto','producto',$id);
}
function entrada_stock(int $pid, float $cant, string $motivo = 'Compra'): void {
    $st = db()->prepare("SELECT stock FROM productos WHERE id=?");
    $st->execute([$pid]); $antes = (float)$st->fetchColumn();
    $nuevo = $antes + $cant;
    db()->prepare("UPDATE productos SET stock=? WHERE id=?")->execute([$nuevo, $pid]);
    db()->prepare("INSERT INTO movimientos_inventario (producto_id,tipo,cantidad,stock_antes,stock_despues,motivo,usuario_id) VALUES (?,'ENTRADA',?,?,?,?,?)")
        ->execute([$pid, $cant, $antes, $nuevo, $motivo, current_user()['id'] ?? null]);
}
function ajustar_stock(int $pid, float $nuevo, string $motivo): void {
    $st = db()->prepare("SELECT stock FROM productos WHERE id=?");
    $st->execute([$pid]); $antes = (float)$st->fetchColumn();
    db()->prepare("UPDATE productos SET stock=? WHERE id=?")->execute([$nuevo, $pid]);
    db()->prepare("INSERT INTO movimientos_inventario (producto_id,tipo,cantidad,stock_antes,stock_despues,motivo,usuario_id) VALUES (?,'AJUSTE',?,?,?,?,?)")
        ->execute([$pid, $nuevo-$antes, $antes, $nuevo, $motivo, current_user()['id'] ?? null]);
}
function movimientos_producto(int $pid, int $lim = 100): array {
    $lim = max(1, min(500, $lim));
    $st = db()->prepare("SELECT id,tipo,cantidad,stock_antes AS stockAntes,stock_despues AS stockDespues,motivo,cita_id AS citaId,fecha
        FROM movimientos_inventario WHERE producto_id=? ORDER BY id DESC LIMIT $lim");
    $st->execute([$pid]);
    return $st->fetchAll();
}
function consumir_productos_cita(int $citaId, array $items): void {
    $pdo = db();
    $st = $pdo->prepare("SELECT producto_id,cantidad FROM cita_productos WHERE cita_id=?");
    $st->execute([$citaId]);
    foreach ($st->fetchAll() as $p) {
        $cant = (float)$p['cantidad'];
        $up = $pdo->prepare("SELECT stock FROM productos WHERE id=?");
        $up->execute([$p['producto_id']]);
        $antes = (float)$up->fetchColumn();
        $nuevo = $antes + $cant;
        $pdo->prepare("UPDATE productos SET stock=? WHERE id=?")->execute([$nuevo, $p['producto_id']]);
    }
    $pdo->prepare("DELETE FROM cita_productos WHERE cita_id=?")->execute([$citaId]);
    foreach ($items as $it) {
        $pid = (int)($it['productoId'] ?? 0);
        $cant = (float)($it['cantidad'] ?? 0);
        if ($pid <= 0 || $cant <= 0) continue;
        $up = $pdo->prepare("SELECT stock FROM productos WHERE id=?");
        $up->execute([$pid]);
        $antes = (float)$up->fetchColumn();
        $nuevo = max(0, $antes - $cant);
        $pdo->prepare("UPDATE productos SET stock=? WHERE id=?")->execute([$nuevo, $pid]);
        $pdo->prepare("INSERT INTO cita_productos (cita_id,producto_id,cantidad) VALUES (?,?,?)")->execute([$citaId,$pid,$cant]);
    }
}
function productos_de_cita(int $citaId): array {
    $st = db()->prepare("SELECT cp.id, cp.producto_id AS productoId, cp.cantidad, p.nombre, p.unidad
        FROM cita_productos cp JOIN productos p ON p.id = cp.producto_id WHERE cp.cita_id=?");
    $st->execute([$citaId]);
    return $st->fetchAll();
}

/* ═══════════════════════════════════════════════════════════════════════
 *  PUNTOS
 * ═══════════════════════════════════════════════════════════════════════ */

function nivel_cliente(int $puntos): array {
    $plata = (int)cfg('nivel_plata', 200);
    $oro = (int)cfg('nivel_oro', 500);
    $dia = (int)cfg('nivel_diamante', 1000);
    if ($puntos >= $dia) return ['nivel'=>'Diamante','pct'=>15];
    if ($puntos >= $oro) return ['nivel'=>'Oro','pct'=>10];
    if ($puntos >= $plata) return ['nivel'=>'Plata','pct'=>5];
    return ['nivel'=>'Bronce','pct'=>0];
}
function otorgar_puntos(int $clienteId, int $puntos, string $motivo, ?int $citaId = null): void {
    if ($puntos === 0) return;
    $st = db()->prepare("SELECT puntos FROM clientes WHERE id=?");
    $st->execute([$clienteId]);
    $actuales = (int)$st->fetchColumn();
    $nuevos = max(0, $actuales + $puntos);
    db()->prepare("UPDATE clientes SET puntos=? WHERE id=?")->execute([$nuevos, $clienteId]);
    db()->prepare("INSERT INTO puntos_historial (cliente_id,puntos,saldo_despues,motivo,cita_id) VALUES (?,?,?,?,?)")
        ->execute([$clienteId, $puntos, $nuevos, $motivo, $citaId]);
}
function otorgar_puntos_cita(int $citaId, int $clienteId, float $total, int $puntosUsados = 0): void {
    $st = db()->prepare("SELECT COUNT(*) FROM puntos_historial WHERE cita_id=? AND puntos > 0");
    $st->execute([$citaId]);
    if ((int)$st->fetchColumn() > 0) return;
    if ($puntosUsados > 0) otorgar_puntos($clienteId, -$puntosUsados, 'Canje en cita', $citaId);
    $ganados = (int)floor($total * (float)cfg('puntos_por_dolar', 1));
    if ($ganados > 0) otorgar_puntos($clienteId, $ganados, 'Compra', $citaId);
}
function historial_puntos(int $clienteId, int $lim = 100): array {
    $lim = max(1, min(500, $lim));
    $st = db()->prepare("SELECT id,puntos,saldo_despues AS saldo,motivo,cita_id AS citaId,fecha
        FROM puntos_historial WHERE cliente_id=? ORDER BY id DESC LIMIT $lim");
    $st->execute([$clienteId]);
    return $st->fetchAll();
}

/* ═══════════════════════════════════════════════════════════════════════
 *  CAJA
 * ═══════════════════════════════════════════════════════════════════════ */

function calcular_caja_dia(string $fecha): array {
    $st = db()->prepare("SELECT metodo_pago AS metodo, COUNT(*) AS n, SUM(total) AS total
        FROM citas WHERE fecha=? AND estado='COMPLETADA' GROUP BY metodo_pago");
    $st->execute([$fecha]);
    $tot = ['EFECTIVO'=>0,'PAGO_MOVIL'=>0,'TRANSFERENCIA'=>0,'PUNTO'=>0,'ZELLE'=>0,'BINANCE'=>0,'OTRO'=>0,'SIN_ESPECIFICAR'=>0];
    $numCitas = 0;
    foreach ($st->fetchAll() as $r) {
        $k = $r['metodo'] ?: 'SIN_ESPECIFICAR';
        if (!isset($tot[$k])) $k = 'OTRO';
        $tot[$k] += (float)$r['total'];
        $numCitas += (int)$r['n'];
    }
    $st2 = db()->prepare("SELECT COUNT(DISTINCT cliente_id) FROM citas WHERE fecha=? AND estado='COMPLETADA' AND cliente_id IS NOT NULL");
    $st2->execute([$fecha]);
    $numCli = (int)$st2->fetchColumn();
    return [
        'fecha'=>$fecha, 'totales'=>$tot,
        'totalGeneral'=>array_sum($tot), 'numCitas'=>$numCitas, 'numClientes'=>$numCli,
        'yaCerrado'=>obtener_cierre($fecha),
    ];
}
function obtener_cierre(string $fecha): ?array {
    $st = db()->prepare("SELECT * FROM cierres_caja WHERE fecha=? LIMIT 1");
    $st->execute([$fecha]);
    return $st->fetch() ?: null;
}
function cerrar_caja(string $fecha, string $nota = ''): array {
    if (obtener_cierre($fecha)) throw new Exception('La caja ya fue cerrada');
    $c = calcular_caja_dia($fecha);
    $t = $c['totales'];
    db()->prepare("INSERT INTO cierres_caja
        (fecha,total_efectivo,total_pago_movil,total_transferencia,total_punto,
         total_zelle,total_binance,total_otro,total_general,num_citas,num_clientes,nota,cerrado_por)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([
            $fecha, $t['EFECTIVO'], $t['PAGO_MOVIL'], $t['TRANSFERENCIA'], $t['PUNTO'],
            $t['ZELLE'], $t['BINANCE'], $t['OTRO']+$t['SIN_ESPECIFICAR'],
            $c['totalGeneral'], $c['numCitas'], $c['numClientes'],
            $nota, current_user()['id'] ?? null,
        ]);
    return obtener_cierre($fecha) ?? [];
}
function listar_cierres(int $lim = 60): array {
    $lim = max(1, min(365, $lim));
    return db()->query("SELECT cc.*, u.nombre AS cerradoPorNombre FROM cierres_caja cc
        LEFT JOIN usuarios u ON u.id = cc.cerrado_por
        ORDER BY cc.fecha DESC LIMIT $lim")->fetchAll();
}

/* ═══════════════════════════════════════════════════════════════════════
 *  RECORDATORIOS
 * ═══════════════════════════════════════════════════════════════════════ */

function twilio_enviar(string $to, string $msg, string $canal = 'WHATSAPP'): array {
    $sid = trim((string)cfg('twilio_sid',''));
    $tok = trim((string)cfg('twilio_token',''));
    $from = trim((string)cfg('twilio_from',''));
    if (!$sid || !$tok || !$from) throw new Exception('Twilio no configurado');
    $to = preg_replace('/[^0-9+]/', '', $to);
    if (!$to) throw new Exception('Teléfono inválido');
    if ($to[0] !== '+') $to = (strlen($to) <= 11) ? '+58' . ltrim($to, '0') : '+' . $to;
    $esWA = ($canal === 'WHATSAPP');
    $fromFull = $esWA && strpos($from, 'whatsapp:') === false ? 'whatsapp:' . $from : $from;
    $toFull = $esWA ? 'whatsapp:' . $to : $to;
    $data = ['From'=>$fromFull, 'To'=>$toFull, 'Body'=>$msg];
    $url = "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($data),
        CURLOPT_USERPWD => "{$sid}:{$tok}", CURLOPT_TIMEOUT => 15,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode((string)$resp, true);
    if ($code >= 300) throw new Exception('Twilio: ' . ($json['message'] ?? ('HTTP ' . $code)));
    return $json ?: [];
}
function plantilla_recordatorio(array $cita): string {
    $neg = cfg('nombre_negocio', APP_NAME);
    $hora = $cita['horaInicio'] ? substr($cita['horaInicio'], 0, 5) : '--:--';
    return "💅 ¡Hola {$cita['clienteNombre']}!\n\n"
        . "Te recordamos tu cita en *{$neg}*:\n"
        . "📅 {$cita['fecha']}\n⏰ {$hora}\n"
        . "💅 {$cita['servicioNombre']}\n"
        . "\n¡Te esperamos! ✨";
}
function encolar_recordatorios(?string $fecha = null): int {
    $hrs = (int)cfg('recordatorio_h', 24);
    $fecha = $fecha ?: date('Y-m-d', strtotime("+{$hrs} hours"));
    $st = db()->prepare("SELECT c.* FROM citas c
        LEFT JOIN recordatorios r ON r.cita_id = c.id
        WHERE c.fecha=? AND c.estado IN ('PENDIENTE','CONFIRMADA')
          AND c.cliente_telefono IS NOT NULL AND c.cliente_telefono <> '' AND r.id IS NULL");
    $st->execute([$fecha]);
    $n = 0;
    foreach ($st->fetchAll() as $c) {
        $msg = plantilla_recordatorio([
            'clienteNombre'=>$c['cliente_nombre'], 'fecha'=>$c['fecha'],
            'horaInicio'=>$c['hora_inicio'], 'servicioNombre'=>$c['servicio_nombre'],
        ]);
        db()->prepare("INSERT INTO recordatorios (cita_id,cliente_id,canal,destino,mensaje,estado,programado)
            VALUES (?,?,?,?,?,'PENDIENTE',NOW())")
            ->execute([$c['id'],$c['cliente_id'],cfg('twilio_canal','WHATSAPP'),$c['cliente_telefono'],$msg]);
        $n++;
    }
    return $n;
}
function procesar_recordatorios(int $max = 20): array {
    $max = max(1, min(100, $max));
    $st = db()->prepare("SELECT * FROM recordatorios WHERE estado='PENDIENTE'
        AND (programado IS NULL OR programado <= NOW()) ORDER BY id ASC LIMIT $max");
    $st->execute();
    $ok = 0; $err = 0;
    foreach ($st->fetchAll() as $r) {
        try {
            twilio_enviar($r['destino'], $r['mensaje'], $r['canal']);
            db()->prepare("UPDATE recordatorios SET estado='ENVIADO', enviado=NOW() WHERE id=?")->execute([$r['id']]);
            $ok++;
        } catch (Throwable $e) {
            db()->prepare("UPDATE recordatorios SET estado='ERROR', error=? WHERE id=?")
                ->execute([substr($e->getMessage(),0,250), $r['id']]);
            $err++;
        }
    }
    return ['ok'=>$ok, 'err'=>$err];
}
function listar_recordatorios(int $lim = 200): array {
    $lim = max(1, min(500, $lim));
    return db()->query("SELECT r.*, c.cliente_nombre AS clienteNombre
        FROM recordatorios r LEFT JOIN citas c ON c.id = r.cita_id
        ORDER BY r.id DESC LIMIT $lim")->fetchAll();
}

/* ═══════════════════════════════════════════════════════════════════════
 *  USUARIOS
 * ═══════════════════════════════════════════════════════════════════════ */

function listar_usuarios(): array {
    $rows = db()->query("SELECT id,usuario,nombre,rol,activo,creado FROM usuarios ORDER BY usuario")->fetchAll();
    foreach ($rows as &$r) $r['activo'] = (int)$r['activo'];
    return $rows;
}
function crear_usuario(string $u, string $n, string $r, string $p): array {
    $u = strtolower(trim($u));
    if (!preg_match('/^[a-z0-9_.-]+$/', $u)) throw new Exception('Usuario inválido');
    if (strlen($p) < 6) throw new Exception('Contraseña muy corta');
    $st = db()->prepare("SELECT id FROM usuarios WHERE usuario=?");
    $st->execute([$u]);
    if ($st->fetch()) throw new Exception('Usuario ya existe');
    db()->prepare("INSERT INTO usuarios (usuario,nombre,rol,pass_hash,activo) VALUES (?,?,?,?,1)")
        ->execute([$u,$n,$r, password_hash($p, PASSWORD_DEFAULT)]);
    $id = (int)db()->lastInsertId();
    return ['id'=>$id,'usuario'=>$u,'nombre'=>$n,'rol'=>$r,'activo'=>1];
}
function cambiar_password(int $id, string $p): void {
    if (strlen($p) < 6) throw new Exception('Contraseña muy corta');
    db()->prepare("UPDATE usuarios SET pass_hash=? WHERE id=?")->execute([password_hash($p, PASSWORD_DEFAULT), $id]);
}
function toggle_usuario(int $id): int {
    $st = db()->prepare("SELECT usuario,activo FROM usuarios WHERE id=?");
    $st->execute([$id]); $u = $st->fetch();
    if (!$u) throw new Exception('Usuario no encontrado');
    if ($u['usuario'] === 'admin') throw new Exception('No se puede desactivar admin');
    $n = $u['activo'] ? 0 : 1;
    db()->prepare("UPDATE usuarios SET activo=? WHERE id=?")->execute([$n, $id]);
    return $n;
}
function borrar_usuario(int $id): void {
    $st = db()->prepare("SELECT usuario FROM usuarios WHERE id=?");
    $st->execute([$id]); $u = $st->fetch();
    if (!$u || $u['usuario'] === 'admin') throw new Exception('No permitido');
    db()->prepare("DELETE FROM usuarios WHERE id=?")->execute([$id]);
}
function listar_auditoria(int $lim = 300): array {
    $lim = max(1, min(2000, $lim));
    return db()->query("SELECT id,fecha,usuario,accion,entidad,entidad_id,detalle,ip
        FROM auditoria ORDER BY id DESC LIMIT $lim")->fetchAll();
}

/* ═══════════════════════════════════════════════════════════════════════
 *  LOGIN / LOGOUT / CRON
 * ═══════════════════════════════════════════════════════════════════════ */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['__action'] ?? '') === 'login') {
    csrf_check($_POST['csrf'] ?? null);
    $user = strtolower(trim($_POST['usuario'] ?? ''));
    $pass = $_POST['password'] ?? '';
    $err = '';
    if (!$user || !$pass) {
        $err = '⚠ Complete todos los campos';
    } else {
        $st = db()->prepare("SELECT * FROM usuarios WHERE usuario=?");
        $st->execute([$user]);
        $u = $st->fetch();
        if (!$u) $err = '❌ Usuario no encontrado';
        elseif (!$u['activo']) $err = '🚫 Usuario desactivado';
        elseif (!password_verify($pass, $u['pass_hash'])) $err = '❌ Contraseña incorrecta';
        else {
            session_regenerate_id(true);
            $_SESSION['usuario'] = [
                'id' => (int)$u['id'], 'usuario'=> $u['usuario'],
                'nombre' => $u['nombre'], 'rol' => $u['rol'],
            ];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            auditar('login','usuario',$u['id']);
            header('Location: ' . $_SERVER['PHP_SELF']); exit;
        }
    }
    if ($err) { $_SESSION['flash_error'] = $err; header('Location: ' . $_SERVER['PHP_SELF'] . '?login=1'); exit; }
}

if (($_GET['action'] ?? '') === 'logout') {
    auditar('logout','usuario', current_user()['id'] ?? null);
    $_SESSION = [];
    session_destroy();
    header('Location: ' . $_SERVER['PHP_SELF']); exit;
}

if (($_GET['action'] ?? '') === 'cron_reminders') {
    if (($_GET['key'] ?? '') !== CRON_KEY) { http_response_code(403); exit('Forbidden'); }
    header('Content-Type: text/plain; charset=utf-8');
    try {
        $enc = encolar_recordatorios();
        $proc = procesar_recordatorios(30);
        echo "Encolados: $enc\nEnviados: {$proc['ok']}\n";
    } catch (Throwable $e) { echo "Error: " . $e->getMessage() . "\n"; }
    exit;
}

/* ═══════════════════════════════════════════════════════════════════════
 *  API JSON
 * ═══════════════════════════════════════════════════════════════════════ */

if (isset($_GET['api'])) {
    require_user();
    $body = body_json();
    $action = $body['action'] ?? '';
    $safe = ['list','whoami','clientes_list','servicios_list','productos_list','caja_dia','caja_list','recordatorios_list','producto_movs','cita_productos','historial_puntos'];
    if (!in_array($action, $safe, true)) csrf_check($body['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null));

    try {
        switch ($action) {
            case 'whoami': json_out(['usuario'=>current_user(),'csrf'=>csrf_token()]);
            case 'list': json_out(['citas'=>listar_citas()]);
            case 'save': {
                $c = $body['cita'] ?? [];
                if ((int)($c['id'] ?? 0) > 0) require_editor(); else require_crear();
                json_out(['cita'=>guardar_cita($c, current_user())]);
            }
            case 'delete': require_editor(); eliminar_cita((int)($body['id'] ?? 0)); json_out(['ok'=>true]);
            case 'delete_all': require_editor(); db()->exec("DELETE FROM citas"); json_out(['ok'=>true]);

            case 'clientes_list': json_out(['clientes'=>listar_clientes()]);
            case 'cliente_save': require_crear(); json_out(['id'=>guardar_cliente($body['cliente'] ?? [])]);
            case 'cliente_delete': require_editor(); eliminar_cliente((int)($body['id'] ?? 0)); json_out(['ok'=>true]);
            case 'cliente_set_password': require_editor(); set_password_cliente((int)($body['id'] ?? 0), $body['password'] ?? ''); json_out(['ok'=>true]);

            case 'servicios_list': json_out(['servicios'=>listar_servicios(!empty($body['soloActivos']))]);
            case 'servicio_save': require_editor(); json_out(['id'=>guardar_servicio($body['servicio'] ?? [])]);
            case 'servicio_delete': require_editor(); eliminar_servicio((int)($body['id'] ?? 0)); json_out(['ok'=>true]);

            case 'productos_list': json_out(['productos'=>listar_productos(!empty($body['soloActivos']))]);
            case 'producto_save': require_editor(); json_out(['id'=>guardar_producto($body['producto'] ?? [])]);
            case 'producto_delete': require_editor(); eliminar_producto((int)($body['id'] ?? 0)); json_out(['ok'=>true]);
            case 'producto_entrada': require_editor(); entrada_stock((int)$body['id'], (float)$body['cantidad'], $body['motivo'] ?? 'Compra'); json_out(['ok'=>true]);
            case 'producto_ajuste': require_editor(); ajustar_stock((int)$body['id'], (float)$body['stock'], $body['motivo'] ?? 'Ajuste'); json_out(['ok'=>true]);
            case 'producto_movs': json_out(['movimientos'=>movimientos_producto((int)$body['id'], (int)($body['limit'] ?? 100))]);
            case 'cita_productos': json_out(['items'=>productos_de_cita((int)$body['cita_id'])]);

            case 'caja_dia': json_out(calcular_caja_dia($body['fecha'] ?? date('Y-m-d')));
            case 'caja_cerrar': require_editor(); json_out(cerrar_caja($body['fecha'] ?? date('Y-m-d'), $body['nota'] ?? ''));
            case 'caja_list': json_out(['cierres'=>listar_cierres((int)($body['limit'] ?? 60))]);

            case 'recordatorios_list': json_out(['recordatorios'=>listar_recordatorios((int)($body['limit'] ?? 200))]);
            case 'recordatorio_encolar': require_editor(); json_out(['encolados'=>encolar_recordatorios($body['fecha'] ?? null)]);
            case 'recordatorio_procesar': require_editor(); json_out(procesar_recordatorios((int)($body['max'] ?? 20)));

            case 'historial_puntos': json_out(['historial'=>historial_puntos((int)($body['cliente_id'] ?? 0))]);
            case 'puntos_ajuste': require_editor();
                otorgar_puntos((int)$body['cliente_id'], (int)$body['puntos'], $body['motivo'] ?? 'Ajuste manual');
                json_out(['ok'=>true]);

            case 'users_list': require_admin(); json_out(['usuarios'=>listar_usuarios()]);
            case 'user_create': require_admin(); json_out(['usuario'=>crear_usuario($body['usuario'] ?? '', $body['nombre'] ?? '', $body['rol'] ?? 'Recepcionista', $body['password'] ?? '')]);
            case 'user_change_password': require_admin(); cambiar_password((int)($body['id'] ?? 0), $body['password'] ?? ''); json_out(['ok'=>true]);
            case 'user_toggle': require_admin(); json_out(['activo'=>toggle_usuario((int)($body['id'] ?? 0))]);
            case 'user_delete': require_admin(); borrar_usuario((int)($body['id'] ?? 0)); json_out(['ok'=>true]);
            case 'audit_list': require_admin(); json_out(['auditoria'=>listar_auditoria((int)($body['limit'] ?? 300))]);

            case 'user_change_my_password':
                $me = current_user();
                $st = db()->prepare("SELECT pass_hash FROM usuarios WHERE id=?");
                $st->execute([$me['id']]); $u = $st->fetch();
                if (!password_verify($body['actual'] ?? '', $u['pass_hash'])) throw new Exception('Contraseña actual incorrecta');
                cambiar_password($me['id'], $body['nueva'] ?? '');
                json_out(['ok'=>true]);

            case 'config_get': require_admin(); json_out(['config'=>[
                'twilio_sid'=>cfg('twilio_sid',''), 'twilio_from'=>cfg('twilio_from',''),
                'twilio_canal'=>cfg('twilio_canal','WHATSAPP'), 'recordatorio_h'=>cfg('recordatorio_h','24'),
                'nombre_negocio'=>cfg('nombre_negocio',APP_NAME),
            ]]);
            case 'config_set': require_admin();
                foreach (($body['config'] ?? []) as $k=>$v) set_cfg((string)$k, (string)$v);
                json_out(['ok'=>true]);

            default: json_error('Acción desconocida: ' . $action, 400);
        }
    } catch (Throwable $e) { json_error($e->getMessage(), 400); }
}

/* ═══════════════════════════════════════════════════════════════════════
 *  LOGIN CLIENTE (PORTAL)
 * ═══════════════════════════════════════════════════════════════════════ */

if (($_GET['portal'] ?? '') === '1' && !current_user() && !current_cliente()) {
    $err = ''; $csrf = csrf_token();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['__action'] ?? '') === 'login_cliente') {
        csrf_check($_POST['csrf'] ?? null);
        $tel = trim($_POST['telefono'] ?? '');
        $pass = $_POST['password'] ?? '';
        $st = db()->prepare("SELECT * FROM clientes WHERE telefono=? AND activo=1 LIMIT 1");
        $st->execute([$tel]);
        $cli = $st->fetch();
        if (!$cli) $err = '❌ Teléfono no registrado';
        elseif (!$cli['password_hash']) $err = '⚠️ Pide a recepción tu contraseña.';
        elseif (!password_verify($pass, $cli['password_hash'])) $err = '❌ Contraseña incorrecta';
        else {
            session_regenerate_id(true);
            $_SESSION['cliente'] = ['id'=>(int)$cli['id'],'nombre'=>$cli['nombre'],'telefono'=>$cli['telefono']];
            header('Location: ' . $_SERVER['PHP_SELF'] . '?portal=1'); exit;
        }
    }
    ?><!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="manifest" href="manifest.json">
<title>Portal Cliente</title>
    <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',sans-serif;background:linear-gradient(135deg,#fce7f3,#ede9fe,#e0e7ff);min-height:100vh;display:flex;justify-content:center;align-items:center;padding:20px}
    .box{background:#fff;border-radius:20px;padding:40px;width:100%;max-width:420px;box-shadow:0 25px 70px rgba(124,58,237,.25);border-top:6px solid #ec4899;text-align:center}
    h1{font-size:22px;color:#4a1d4f;margin-bottom:6px}
    .sub{font-size:13px;color:#7c6b8a;margin-bottom:25px}
    .field{margin-bottom:16px;text-align:left}
    .field label{font-size:11px;font-weight:700;text-transform:uppercase;color:#7c6b8a;margin-bottom:6px;display:block}
    .field input{width:100%;padding:13px 16px;border:2px solid #e9d5ff;border-radius:12px;font-size:15px;background:#faf5ff;font-family:inherit}
    .btn{width:100%;padding:14px;background:linear-gradient(135deg,#7c3aed,#ec4899);color:#fff;border:none;border-radius:12px;font-size:15px;font-weight:700;cursor:pointer;margin-top:8px}
    .err{background:#fee2e2;color:#991b1b;padding:12px;border-radius:10px;font-size:12px;margin-bottom:16px;border-left:4px solid #ef4444;text-align:left}
    .info{margin-top:20px;font-size:12px;color:#a78bfa;padding-top:16px;border-top:1px solid #e9d5ff}
    .info a{color:#7c3aed;text-decoration:none;font-weight:700}
    </style></head><body>
    <div class="box">
        <div style="font-size:48px;margin-bottom:12px">💅</div>
        <h1>Portal de Clientes</h1>
        <div class="sub">Ingresa con tu teléfono</div>
        <?php if($err):?><div class="err"><?=htmlspecialchars($err)?></div><?php endif;?>
        <form method="POST">
            <input type="hidden" name="__action" value="login_cliente">
            <input type="hidden" name="csrf" value="<?=htmlspecialchars($csrf)?>">
            <div class="field"><label>📞 Teléfono</label><input type="text" name="telefono" required autofocus></div>
            <div class="field"><label>🔒 Contraseña</label><input type="password" name="password" required></div>
            <button class="btn" type="submit">Entrar</button>
        </form>
        <div class="info">¿Sin contraseña? Pídesela a tu manicurista · <a href="?">← Staff</a></div>
    </div></body></html><?php
    exit;
}

if (($_GET['portal_logout'] ?? '') === '1') {
    unset($_SESSION['cliente']);
    header('Location: ' . $_SERVER['PHP_SELF'] . '?portal=1'); exit;
}

/* Portal: vista del cliente */
if (current_cliente() && ($_GET['portal'] ?? '') === '1') {
    $cliId = (int)$_SESSION['cliente']['id'];
    $cli = db()->query("SELECT * FROM clientes WHERE id=$cliId")->fetch();
    if (!$cli) { unset($_SESSION['cliente']); header('Location: ?portal=1'); exit; }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'agendar') {
        try {
            $srvId = (int)($_POST['servicio_id'] ?? 0);
            $srv = null;
            foreach (listar_servicios(true) as $s) if ($s['id'] === $srvId) $srv = $s;
            if (!$srv) throw new Exception('Servicio inválido');
            $hora = $_POST['hora'] ?? ''; $fecha = $_POST['fecha'] ?? '';
            if (!$hora || !$fecha) throw new Exception('Fecha y hora obligatorias');
            [$h,$m] = array_map('intval', explode(':', $hora));
            $total = $h*60 + $m + (int)$srv['duracionMin'];
            $horaFin = sprintf('%02d:%02d', intdiv($total,60)%24, $total%60);
            guardar_cita([
                'fecha'=>$fecha, 'horaInicio'=>$hora, 'horaFin'=>$horaFin,
                'clienteId'=>$cliId, 'clienteNombre'=>$cli['nombre'],
                'clienteTelefono'=>$cli['telefono'],
                'servicioId'=>$srv['id'], 'servicioNombre'=>$srv['nombre'],
                'precio'=>$srv['precio'], 'descuento'=>0, 'total'=>$srv['precio'],
                'estado'=>'PENDIENTE', 'notas'=>trim($_POST['notas'] ?? '') . ' [Portal]',
            ], ['id'=>null]);
            $_SESSION['portal_flash'] = '✅ Solicitud enviada. Te confirmaremos pronto.';
        } catch (Throwable $e) {
            $_SESSION['portal_flash'] = '❌ ' . $e->getMessage();
        }
        header('Location: ?portal=1'); exit;
    }

    $flash = $_SESSION['portal_flash'] ?? ''; unset($_SESSION['portal_flash']);
    $stC = db()->prepare("SELECT * FROM citas WHERE cliente_id=? ORDER BY fecha DESC, hora_inicio DESC");
    $stC->execute([$cliId]);
    $misCitas = $stC->fetchAll();
    $serviciosPortal = listar_servicios(true);
    $nivel = nivel_cliente((int)$cli['puntos']);
    $histPuntos = historial_puntos($cliId, 20);
    $estadosLabel = ['PENDIENTE'=>'⏳ Pendiente','CONFIRMADA'=>'✅ Confirmada','EN_PROCESO'=>'🔄 En proceso','COMPLETADA'=>'💅 Completada','CANCELADA'=>'❌ Cancelada','NO_ASISTIO'=>'👻 No asistió'];
    ?><!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1"><title>Mis Citas</title>
    <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',sans-serif;background:#faf5ff;padding:15px;color:#2d1b3d}
    .wrap{max-width:900px;margin:0 auto}
    header{background:linear-gradient(135deg,#7c3aed,#ec4899);color:#fff;padding:24px;border-radius:16px;margin-bottom:18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;border-bottom:4px solid #fbbf24}
    header h1{font-size:18px}
    .logout{background:rgba(255,255,255,.2);color:#fff;padding:8px 16px;border-radius:20px;text-decoration:none;font-size:12px;font-weight:700}
    .card{background:#fff;border-radius:14px;padding:20px;margin-bottom:16px;box-shadow:0 2px 10px rgba(124,58,237,.08)}
    .card h2{font-size:15px;color:#4a1d4f;margin-bottom:14px;padding-bottom:8px;border-bottom:2px solid #faf5ff}
    .cita{padding:12px 14px;border-left:4px solid #7c3aed;border-radius:10px;background:#faf5ff;margin-bottom:10px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}
    .cita.COMPLETADA{border-left-color:#10b981}
    .cita.PENDIENTE{border-left-color:#f59e0b}
    .cita.CONFIRMADA{border-left-color:#3b82f6}
    .btn{background:linear-gradient(135deg,#7c3aed,#ec4899);color:#fff;border:none;padding:12px 22px;border-radius:12px;font-size:14px;font-weight:700;cursor:pointer;width:100%}
    .field{margin-bottom:12px}
    .field label{font-size:11px;font-weight:700;text-transform:uppercase;color:#7c6b8a;margin-bottom:5px;display:block}
    .field input,.field select,.field textarea{width:100%;padding:11px 14px;border:2px solid #e9d5ff;border-radius:10px;font-size:14px;background:#faf5ff;font-family:inherit}
    .tag{display:inline-block;padding:3px 10px;border-radius:10px;font-size:10px;font-weight:700;text-transform:uppercase}
    .tag.COMPLETADA{background:#d1fae5;color:#065f46}
    .tag.PENDIENTE{background:#fef3c7;color:#92400e}
    .tag.CONFIRMADA{background:#dbeafe;color:#1e40af}
    .tag.CANCELADA{background:#fee2e2;color:#991b1b}
    .flash{background:#d1fae5;color:#065f46;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:13px;font-weight:600;border-left:4px solid #10b981}
    .nivel-card{background:linear-gradient(135deg,#7c3aed,#4a1d4f);color:#fff;padding:16px;border-radius:12px;text-align:center;margin-bottom:16px}
    .nivel-card .pts{font-size:32px;font-weight:800}
    .nivel-card .lbl{font-size:11px;text-transform:uppercase;opacity:.9}
    </style></head><body><div class="wrap">
    <header>
        <div><h1>💅 Hola, <?=htmlspecialchars($cli['nombre'])?></h1></div>
        <a class="logout" href="?portal=1&portal_logout=1">Cerrar sesión</a>
    </header>
    <?php if($flash): ?><div class="flash"><?=htmlspecialchars($flash)?></div><?php endif; ?>
    <div class="nivel-card">
        <div class="pts"><?=(int)$cli['puntos']?></div>
        <div class="lbl">Puntos · Nivel <?=$nivel['nivel']?></div>
    </div>
    <div class="card">
        <h2>📅 Agendar nueva cita</h2>
        <form method="POST">
            <input type="hidden" name="accion" value="agendar">
            <div class="field"><label>Servicio</label>
                <select name="servicio_id" required>
                    <option value="">-- Selecciona --</option>
                    <?php foreach($serviciosPortal as $s): ?>
                        <option value="<?=$s['id']?>"><?=htmlspecialchars($s['nombre'])?> · $<?=number_format((float)$s['precio'],2)?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field"><label>Fecha</label><input type="date" name="fecha" min="<?=date('Y-m-d')?>" required></div>
            <div class="field"><label>Hora</label><input type="time" name="hora" required></div>
            <div class="field"><label>Notas</label><input type="text" name="notas" placeholder="Opcional"></div>
            <button class="btn" type="submit">✨ Solicitar cita</button>
        </form>
    </div>
    <div class="card">
        <h2>📚 Mis citas</h2>
        <?php if(empty($misCitas)): ?>
            <p style="color:#a78bfa;text-align:center;padding:20px">Aún no tienes citas ✨</p>
        <?php else: foreach($misCitas as $c): ?>
            <div class="cita <?=htmlspecialchars($c['estado'])?>">
                <div>
                    <h4>💅 <?=htmlspecialchars($c['servicio_nombre'])?></h4>
                    <p>📅 <?=htmlspecialchars($c['fecha'])?> a las <?=substr($c['hora_inicio'],0,5)?></p>
                </div>
                <div style="text-align:right">
                    <span class="tag <?=htmlspecialchars($c['estado'])?>"><?=$estadosLabel[$c['estado']] ?? $c['estado']?></span>
                    <p style="margin-top:6px;font-weight:800;color:#be185d">$<?=number_format((float)$c['total'],2)?></p>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>
    </div></body></html><?php
    exit;
}

/* ═══════════════════════════════════════════════════════════════════════
 *  RENDER LOGIN
 * ═══════════════════════════════════════════════════════════════════════ */

$USER = current_user();
if (!$USER) {
    $err = $_SESSION['flash_error'] ?? ''; unset($_SESSION['flash_error']);
    $csrf = csrf_token();
    ?><!DOCTYPE html><html lang="es"><head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="manifest" href="manifest.json">
<title>Ingresar · <?=APP_NAME?></title>
    <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',Tahoma,sans-serif;background:linear-gradient(135deg,#4a1d4f,#7c3aed,#ec4899);min-height:100vh;display:flex;justify-content:center;align-items:center;padding:20px}
    .login-box{background:#fff;border-radius:16px;padding:35px 40px;width:100%;max-width:420px;box-shadow:0 25px 70px rgba(0,0,0,.4);border-top:5px solid #ec4899}
    .login-logo{text-align:center;margin-bottom:22px}
    .login-logo .icon{width:80px;height:80px;background:rgba(236,72,153,.12);border:2px solid #ec4899;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:38px;margin-bottom:12px}
    .login-logo .company{font-size:13px;font-weight:800;color:#4a1d4f;letter-spacing:1.5px;text-transform:uppercase;margin-bottom:4px}
    .login-logo .dept{font-size:10px;color:#ec4899;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;padding:3px 10px;border:1px solid #ec4899;border-radius:4px;display:inline-block;margin-bottom:10px}
    .login-logo .title{font-size:15px;color:#4a1d4f;font-weight:700;margin-top:8px}
    .login-field{margin-bottom:16px}
    .login-field label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;color:#7c6b8a;margin-bottom:6px}
    .login-field input{width:100%;padding:12px 14px;border:2px solid #e9d5ff;border-radius:10px;font-size:14px;background:#faf5ff;font-family:inherit}
    .login-field input:focus{outline:none;border-color:#7c3aed;background:#fff}
    .login-btn{width:100%;padding:13px;background:linear-gradient(135deg,#7c3aed,#ec4899);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:700;cursor:pointer;margin-top:8px}
    .login-error{background:#fee2e2;color:#991b1b;padding:10px 14px;border-radius:8px;font-size:12px;margin-bottom:16px;border-left:4px solid #ef4444}
    .login-footer{text-align:center;margin-top:20px;font-size:11px;color:#a78bfa;padding-top:16px;border-top:1px solid #e9d5ff}
    .login-footer a{color:#7c3aed;text-decoration:none;font-weight:700}
    </style></head><body>
  <div class="login-box">
   <div class="login-logo">
    <img src="assets/logo.png" alt="Logo" style="width:100px;height:100px;object-fit:contain;margin-bottom:12px;"
         onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex';">
    <div class="icon" style="display:none;">💅</div>
    <div class="company"><?=APP_NAME?></div>
    <div class="dept">Manicure & Pedicure</div>
    <div class="title">💅 Sistema de Citas</div>
</div>
        <?php if ($err): ?><div class="login-error"><?=htmlspecialchars($err)?></div><?php endif; ?>
        <form method="POST" autocomplete="on">
            <input type="hidden" name="__action" value="login">
            <input type="hidden" name="csrf" value="<?=htmlspecialchars($csrf)?>">
            <div class="login-field"><label>👤 Usuario</label>
                <input type="text" name="usuario" autocomplete="username" required autofocus></div>
            <div class="login-field"><label>🔒 Contraseña</label>
                <input type="password" name="password" autocomplete="current-password" required></div>
            <button type="submit" class="login-btn">🔓 Iniciar sesión</button>
        </form>
        <div class="login-footer"><strong><?=APP_NAME?></strong> · <a href="?portal=1">Portal clientes →</a></div>
    </div>
</body></html><?php
    exit;
}

/* ═══════════════════════════════════════════════════════════════════════
 *  DATOS Y VISTA PRINCIPAL
 * ═══════════════════════════════════════════════════════════════════════ */

$citasIniciales     = listar_citas();
$clientesIniciales  = listar_clientes();
$serviciosIniciales = listar_servicios();
$productosIniciales = listar_productos(false);
$csrf = csrf_token();
$userSafe = ['id'=>$USER['id'],'usuario'=>$USER['usuario'],'nombre'=>$USER['nombre'],'rol'=>$USER['rol']];
$permisos = ['crear'=>puede_crear(),'editar'=>puede_editar(),'usuarios'=>puede_admin(),'catalogo'=>puede_editar()];
$LOGO_JS = $LOGO_BASE64;
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="manifest" href="manifest.json">
<title><?=APP_NAME?> · Citas Manicure y Pedicure</title>
<meta name="theme-color" content="#7c3aed">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;background:#faf5ff;color:#2d1b3d;line-height:1.5;padding:15px}
.container{max-width:1700px;margin:0 auto}
header{background:linear-gradient(135deg,#4a1d4f 0%,#7c3aed 50%,#ec4899 100%);color:#fff;padding:28px 30px;border-radius:14px;margin-bottom:20px;box-shadow:0 6px 20px rgba(124,58,237,.25);border-bottom:4px solid #fbbf24}
.header-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:20px}
.header-brand{display:flex;align-items:center;gap:15px}
.logo-box{width:60px;height:60px;background:rgba(251,191,36,.15);border:2px solid #fbbf24;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:28px;flex-shrink:0;overflow:hidden}
.company-name{display:block;font-size:14px;font-weight:700;color:#fbbf24;letter-spacing:1.5px;text-transform:uppercase;margin-bottom:2px}
.dept-label{display:inline-block;font-size:10px;text-transform:uppercase;letter-spacing:2px;color:#fbbf24;font-weight:700;margin-bottom:4px;padding:2px 8px;border:1px solid #fbbf24;border-radius:4px}
header h1{font-size:20px;margin:0;font-weight:700}
.header-meta{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;align-items:center}
.meta-tag{background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.2);padding:5px 12px;border-radius:20px;font-size:11px;white-space:nowrap}
header .stats{display:flex;flex-wrap:wrap;gap:15px;margin-top:20px;padding-top:15px;border-top:1px solid rgba(255,255,255,.15);font-size:11px;text-transform:uppercase;letter-spacing:1px}
header .stats span{background:rgba(255,255,255,.12);padding:6px 14px;border-radius:20px;font-weight:600}
.panel{background:#fff;border-radius:14px;padding:20px 25px;margin-bottom:20px;box-shadow:0 2px 10px rgba(124,58,237,.06)}
.panel h2{font-size:17px;color:#4a1d4f;margin-bottom:15px;padding-bottom:8px;border-bottom:2px solid #faf5ff;display:flex;align-items:center;gap:8px;justify-content:space-between;flex-wrap:wrap}
.panel h2 .title{display:flex;align-items:center;gap:8px}
.panel h2 .badge-count{background:#fce7f3;color:#be185d;padding:2px 10px;border-radius:12px;font-size:11px;font-weight:700}
.panel h2 .header-actions{display:flex;gap:8px;margin-left:auto;flex-wrap:wrap}
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:15px}
.form-group label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;color:#7c6b8a;margin-bottom:4px;letter-spacing:.5px}
.form-group input,.form-group select,.form-group textarea{width:100%;padding:8px 10px;border:2px solid #e9d5ff;border-radius:8px;font-size:13px;background:#faf5ff;transition:border .2s;font-family:inherit}
.form-group input:focus,.form-group select:focus{outline:none;border-color:#7c3aed;background:#fff}
.form-group.full{grid-column:1/-1}
.form-actions{display:flex;flex-wrap:wrap;gap:10px;padding-top:15px;border-top:1px solid #faf5ff}
.section-title{grid-column:1/-1;font-size:12px;font-weight:700;text-transform:uppercase;color:#7c3aed;letter-spacing:1px;padding:8px 0 4px;border-bottom:1px solid #faf5ff;margin-top:5px}
.btn{padding:9px 16px;border:none;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;transition:all .2s;display:inline-flex;align-items:center;gap:6px;font-family:inherit}
.btn:hover{transform:translateY(-1px)}
.btn-primary{background:#7c3aed;color:#fff}
.btn-success{background:#10b981;color:#fff}
.btn-warning{background:#f59e0b;color:#fff}
.btn-danger{background:#ef4444;color:#fff}
.btn-outline{background:#fff;color:#7c3aed;border:2px solid #7c3aed}
.btn-pdf{background:#be185d;color:#fff}
.btn-sm{padding:5px 10px;font-size:11px}
.btn-icon{padding:5px 8px}
.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}
.kpi{background:linear-gradient(135deg,#7c3aed,#4a1d4f);color:#fff;padding:16px;border-radius:12px;text-align:center}
.kpi.pink{background:linear-gradient(135deg,#ec4899,#be185d)}
.kpi.green{background:linear-gradient(135deg,#10b981,#059669)}
.kpi.orange{background:linear-gradient(135deg,#f59e0b,#d97706)}
.kpi.blue{background:linear-gradient(135deg,#3b82f6,#1d4ed8)}
.kpi.teal{background:linear-gradient(135deg,#14b8a6,#0d9488)}
.kpi.red{background:linear-gradient(135deg,#ef4444,#b91c1c)}
.kpi .val{font-size:22px;font-weight:800;display:block}
.kpi .lbl{font-size:10px;text-transform:uppercase;letter-spacing:1px;opacity:.9}
.charts-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px}
@media(max-width:900px){.charts-grid{grid-template-columns:1fr}}
.chart-box{background:#fff;border-radius:12px;padding:15px 20px;box-shadow:0 2px 8px rgba(124,58,237,.06)}
.chart-box h3{font-size:14px;color:#4a1d4f;margin-bottom:10px}
.chart-container{position:relative;height:320px}
table{width:100%;border-collapse:collapse;font-size:12px}
thead th{background:#4a1d4f;color:#fff;padding:9px 8px;text-align:left;font-weight:600;position:sticky;top:0;z-index:2}
tbody td{padding:8px 8px;border-bottom:1px solid #faf5ff}
tbody tr:nth-child(even){background:#faf5ff}
tbody tr:hover{background:#f3e8ff}
tbody tr.bajo-stock{background:#fef3c7!important}
.num{text-align:right;font-variant-numeric:tabular-nums}
.tag{display:inline-block;padding:3px 10px;border-radius:10px;font-size:10px;font-weight:700}
.tag.hora{background:#ede9fe;color:#5b21b6}
.tag.servicio{background:#e0e7ff;color:#3730a3}
.tag.prof{background:#dbeafe;color:#1e40af}
.tag.pendiente{background:#fef3c7;color:#92400e}
.tag.confirmada{background:#dbeafe;color:#1e40af}
.tag.en_proceso{background:#cffafe;color:#155e75}
.tag.completada{background:#d1fae5;color:#065f46}
.tag.cancelada{background:#fee2e2;color:#991b1b}
.tag.no_asistio{background:#e5e7eb;color:#374151}
.col-correlativo{text-align:center;font-weight:700;color:#7c3aed;background:#faf5ff}
.table-wrapper{max-height:600px;overflow:auto;border:1px solid #e9d5ff;border-radius:10px}
.search-box{width:100%;padding:10px 14px;border:2px solid #e9d5ff;border-radius:10px;font-size:13px;margin-bottom:10px;background:#faf5ff;font-family:inherit}
.empty{text-align:center;padding:40px;color:#a78bfa;font-size:14px}
footer{background:#4a1d4f;color:#fff;text-align:center;padding:20px 25px;border-radius:14px;font-size:12px;margin-top:10px;border-top:4px solid #fbbf24}
.toast{position:fixed;bottom:25px;right:25px;background:#10b981;color:#fff;padding:14px 22px;border-radius:10px;box-shadow:0 8px 25px rgba(0,0,0,.2);font-size:13px;font-weight:600;opacity:0;transform:translateY(20px);transition:all .3s;z-index:9999;pointer-events:none;max-width:340px}
.toast.show{opacity:1;transform:translateY(0)}
.toast.error{background:#ef4444}
.toast.info{background:#7c3aed}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(74,29,79,.7);z-index:1000;justify-content:center;align-items:center;padding:20px}
.modal-overlay.show{display:flex}
.modal{background:#fff;border-radius:14px;max-width:640px;width:100%;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.3)}
.modal-header{background:#4a1d4f;color:#fff;padding:18px 25px;display:flex;justify-content:space-between;align-items:center;border-bottom:4px solid #fbbf24}
.modal-header h3{font-size:16px}
.modal-close{background:none;border:none;color:#fff;font-size:22px;cursor:pointer;padding:0;width:30px;height:30px;border-radius:6px}
.modal-body{padding:25px}
.modal-footer{padding:15px 25px;background:#faf5ff;display:flex;justify-content:flex-end;gap:10px;border-top:1px solid #e9d5ff;flex-wrap:wrap}
.user-menu{display:flex;align-items:center;gap:10px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);padding:6px 12px 6px 6px;border-radius:30px;cursor:pointer;position:relative}
.user-avatar{width:30px;height:30px;background:#fbbf24;color:#4a1d4f;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:13px;text-transform:uppercase}
.user-info-text{display:flex;flex-direction:column;line-height:1.2}
.user-info-text .name{font-size:12px;font-weight:700;color:#fff}
.user-info-text .role{font-size:9px;color:#fbbf24;text-transform:uppercase;font-weight:600}
.user-dropdown{position:absolute;top:calc(100% + 8px);right:0;background:#fff;border-radius:10px;box-shadow:0 10px 30px rgba(0,0,0,.2);min-width:250px;padding:8px;display:none;z-index:500}
.user-dropdown.show{display:block}
.user-dropdown-item{padding:10px 14px;font-size:13px;color:#4a1d4f;cursor:pointer;border-radius:6px;display:flex;align-items:center;gap:8px}
.user-dropdown-item:hover{background:#faf5ff}
.user-dropdown-item.danger{color:#dc2626}
.user-dropdown-divider{height:1px;background:#faf5ff;margin:6px 4px}
.banner-rol{padding:12px 18px;border-radius:10px;margin-bottom:15px;font-size:13px;font-weight:700}
.banner-rol.admin{background:#fce7f3;border-left:4px solid #ec4899;color:#9d174d}
.banner-rol.recepcion{background:#ede9fe;border-left:4px solid #7c3aed;color:#5b21b6}
.banner-rol.manicurista{background:#dbeafe;border-left:4px solid #3b82f6;color:#1e40af}
.cita-card{background:#fff;border-left:4px solid #7c3aed;border-radius:10px;padding:12px 15px;margin-bottom:10px;box-shadow:0 2px 6px rgba(124,58,237,.08);display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}
.cita-card.PENDIENTE{border-left-color:#f59e0b;background:#fffbeb}
.cita-card.CONFIRMADA{border-left-color:#3b82f6;background:#eff6ff}
.cita-card.EN_PROCESO{border-left-color:#0891b2;background:#ecfeff}
.cita-card.COMPLETADA{border-left-color:#10b981;background:#f0fdf4}
.cita-card.CANCELADA{border-left-color:#ef4444;background:#fef2f2;opacity:.75}
.cita-card .hora{font-size:16px;font-weight:800;color:#4a1d4f;min-width:70px}
.cita-card .info{flex:1}
.cita-card .info h4{font-size:14px;color:#4a1d4f;margin-bottom:3px}
.cita-card .info p{font-size:11px;color:#7c6b8a}
.chip-producto{display:inline-flex;align-items:center;gap:8px;background:#ede9fe;padding:6px 12px;border-radius:20px;margin:4px 4px 4px 0;font-size:12px;font-weight:600;color:#5b21b6}
.chip-producto button{background:none;border:none;color:#dc2626;cursor:pointer;font-size:16px;line-height:1}
@media(max-width:768px){
    body{padding:8px}
    header{padding:18px 16px}
    .header-top{flex-direction:column;align-items:stretch}
    .user-info-text{display:none}
    .panel{padding:14px 15px}
    .form-grid{grid-template-columns:1fr}
    .form-group input,.form-group select{font-size:16px;padding:11px 12px}
    .form-actions{flex-direction:column}
    .form-actions .btn{width:100%;justify-content:center;padding:13px}
    .kpis{grid-template-columns:repeat(2,1fr)}
    .charts-grid{grid-template-columns:1fr}
    .table-wrapper{max-height:none;overflow:visible;border:none}
    #tablaCitas thead,#tablaClientes thead,#tablaProductos thead{display:none}
    #tablaCitas tbody tr,#tablaClientes tbody tr,#tablaProductos tbody tr{display:block;background:#fff;border:1px solid #e9d5ff;border-left:4px solid #7c3aed;border-radius:10px;padding:12px 14px;margin-bottom:10px}
    #tablaCitas tbody td,#tablaClientes tbody td,#tablaProductos tbody td{display:flex;justify-content:space-between;padding:7px 0;border-bottom:1px dashed #faf5ff;text-align:right!important;font-size:13px}
    #tablaCitas tbody td::before,#tablaClientes tbody td::before,#tablaProductos tbody td::before{content:attr(data-label);font-weight:700;font-size:10px;color:#7c6b8a;text-transform:uppercase;text-align:left}
    .toast{left:12px;right:12px;bottom:12px}
    .cita-card{flex-direction:column;align-items:stretch}
}
</style>
</head>
<body>
<div class="container">

<header>
    <div class="header-top">
        <div class="header-brand">
            <div class="logo-box">
                <img src="assets/logo.png" alt="<?=APP_NAME?>" style="width:100%;height:100%;object-fit:contain;padding:5px;"
                     onerror="this.replaceWith(document.createTextNode('💅'))">
            </div>
            <div>
                <span class="company-name"><?=APP_NAME?></span>
                <span class="dept-label">Salón · Manicure & Pedicure</span>
                <h1>💅 Sistema de Citas y Servicios v<?=APP_VERSION?></h1>
            </div>
        </div>
        <div class="header-meta">
            <span class="meta-tag" style="background:#10b981;border-color:#10b981;">🟢 En línea</span>
            <span class="meta-tag" id="fecha-hoy">📅 —</span>
            <div class="user-menu" onclick="toggleUserMenu(event)">
                <div class="user-avatar" id="userAvatar">?</div>
                <div class="user-info-text">
                    <span class="name" id="userNameHeader">—</span>
                    <span class="role" id="userRoleHeader">—</span>
                </div>
                <div class="user-dropdown" id="userDropdown" onclick="event.stopPropagation()">
                    <div class="user-dropdown-item" onclick="cambiarMiPassword()">🔑 Cambiar mi contraseña</div>
                    <?php if ($permisos['usuarios']): ?>
                        <div class="user-dropdown-item" onclick="abrirGestionUsuarios()">👥 Gestionar usuarios</div>
                        <div class="user-dropdown-item" onclick="verAuditoria()">📜 Ver auditoría</div>
                    <?php endif; ?>
                    <div class="user-dropdown-divider"></div>
                    <div class="user-dropdown-item danger" onclick="cerrarSesion()">🚪 Cerrar sesión</div>
                </div>
            </div>
        </div>
    </div>
    <div class="stats">
        <span id="statCitas">0 citas</span>
        <span id="statClientes">0 clientes</span>
        <span id="statHoy">0 hoy</span>
        <span id="statIngresos">$0.00</span>
    </div>
</header>

<?php if ($USER['rol'] === 'Administrador'): ?>
<div class="banner-rol admin">✅ Rol <strong>Administrador</strong>: acceso total.</div>
<?php elseif ($USER['rol'] === 'Recepcionista'): ?>
<div class="banner-rol recepcion">✅ Rol <strong>Recepcionista</strong>: crear y editar.</div>
<?php elseif ($USER['rol'] === 'Manicurista'): ?>
<div class="banner-rol manicurista">💅 Rol <strong>Manicurista</strong>: ver citas.</div>
<?php endif; ?>

<?php if ($permisos['crear']): ?>
<div class="panel">
    <h2><span class="title">➕ Registrar cita</span><span class="badge-count" id="modoEdicion" style="display:none">EDITANDO</span></h2>
    <form id="formCita" onsubmit="guardarCita(event)">
        <div class="form-grid">
            <div class="section-title">📋 Datos de la cita</div>
            <div class="form-group"><label>Fecha *</label><input type="date" id="cFecha" required></div>
            <div class="form-group"><label>Hora inicio *</label><input type="time" id="cHoraInicio" required></div>
            <div class="form-group"><label>Hora fin</label><input type="time" id="cHoraFin"></div>
            <div class="form-group"><label>⏱️ Duración</label><input type="text" id="cDuracion" readonly style="background:#ede9fe;color:#5b21b6;font-weight:700" value="—"></div>

            <div class="form-group">
                <label>👤 Cliente *</label>
                <input type="text" id="cClienteNombre" placeholder="Nombre" list="listaClientes" required>
                <datalist id="listaClientes"></datalist>
                <input type="hidden" id="cClienteId" value="">
                <small id="infoCliente" style="font-size:10px;color:#7c6b8a;"></small>
            </div>
            <div class="form-group"><label>📞 Teléfono</label><input type="text" id="cClienteTelefono"></div>

            <div class="form-group">
                <label>💅 Servicio *</label>
                <select id="cServicioId" required onchange="aplicarServicio()">
                    <option value="">-- Seleccionar --</option>
                </select>
            </div>
            <div class="form-group"><label>💵 Precio ($)</label><input type="number" id="cPrecio" step="0.01" min="0" value="0" oninput="recalcTotal()"></div>
            <div class="form-group"><label>🏷️ Descuento ($)</label><input type="number" id="cDescuento" step="0.01" min="0" value="0" oninput="recalcTotal()"></div>
            <div class="form-group"><label>💰 Total ($)</label><input type="text" id="cTotal" readonly style="background:#fce7f3;color:#be185d;font-weight:800" value="0.00"></div>

            <div class="form-group"><label>💁 Profesional</label><input type="text" id="cProfesional" list="listaProfesionales"></div>
            <datalist id="listaProfesionales"></datalist>

            <div class="form-group"><label>📌 Estado</label>
                <select id="cEstado">
                    <option value="PENDIENTE">⏳ Pendiente</option>
                    <option value="CONFIRMADA">✅ Confirmada</option>
                    <option value="EN_PROCESO">🔄 En proceso</option>
                    <option value="COMPLETADA">💅 Completada</option>
                    <option value="CANCELADA">❌ Cancelada</option>
                    <option value="NO_ASISTIO">👻 No asistió</option>
                </select>
            </div>
            <div class="form-group"><label>💳 Método pago</label>
                <select id="cMetodoPago">
                    <option value="">-- Sin especificar --</option>
                    <option value="EFECTIVO">💵 Efectivo</option>
                    <option value="PAGO_MOVIL">📱 Pago móvil</option>
                    <option value="TRANSFERENCIA">🏦 Transferencia</option>
                    <option value="PUNTO">💳 Punto</option>
                    <option value="ZELLE">💸 Zelle</option>
                    <option value="BINANCE">🪙 Binance</option>
                    <option value="OTRO">Otro</option>
                </select>
            </div>

            <div class="section-title">📝 Detalles</div>
            <div class="form-group full"><label>Productos / Notas del servicio</label><input type="text" id="cProductos"></div>
            <div class="form-group full"><label>Notas / Observaciones</label><input type="text" id="cNotas"></div>

            <div class="section-title">📦 Insumos utilizados</div>
            <div class="form-group full">
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <select id="cpProducto" style="flex:2;min-width:220px;padding:8px 10px;border:2px solid #e9d5ff;border-radius:8px;background:#faf5ff">
                        <option value="">-- Seleccionar producto --</option>
                    </select>
                    <input type="number" id="cpCantidad" value="1" step="0.01" min="0.01" style="width:90px;padding:8px 10px;border:2px solid #e9d5ff;border-radius:8px;background:#faf5ff">
                    <button type="button" class="btn btn-primary" onclick="agregarProductoACita()">➕ Agregar</button>
                </div>
                <div id="listaProductosCita" style="margin-top:10px"></div>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-success" id="btnGuardar">💾 Guardar cita</button>
            <button type="button" class="btn btn-outline" onclick="cancelarEdicion()" id="btnCancelar" style="display:none">✖ Cancelar</button>
            <button type="button" class="btn btn-outline" onclick="limpiarFormulario()">🧹 Limpiar</button>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="panel">
    <h2>
        <span class="title">📅 Agenda</span>
        <div class="header-actions">
            <input type="date" id="agendaFecha" onchange="renderAgenda()" style="padding:6px 12px;border:2px solid #e9d5ff;border-radius:8px">
            <button class="btn btn-outline btn-sm" onclick="cambiarDia(-1)">◀</button>
            <button class="btn btn-outline btn-sm" onclick="document.getElementById('agendaFecha').value=hoyISO();renderAgenda()">Hoy</button>
            <button class="btn btn-outline btn-sm" onclick="cambiarDia(1)">▶</button>
        </div>
    </h2>
    <div id="agendaContenedor"></div>
</div>

<?php if ($permisos['catalogo']): ?>
<div class="panel">
    <h2><span class="title">💅 Catálogo de servicios</span>
        <div class="header-actions">
            <button class="btn btn-primary btn-sm" onclick="abrirModalServicio()">➕ Nuevo</button>
        </div>
    </h2>
    <div class="table-wrapper" style="max-height:400px">
        <table id="tablaServicios">
            <thead><tr><th>Nombre</th><th>Categoría</th><th class="num">Precio</th><th class="num">Duración</th><th class="num">Repetir</th><th style="text-align:center">Acciones</th></tr></thead>
            <tbody id="tbodyServicios"></tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="panel">
    <h2><span class="title">📦 Inventario</span><span class="badge-count" id="countProductos">0</span>
        <div class="header-actions">
            <?php if ($permisos['catalogo']): ?>
                <button class="btn btn-primary btn-sm" onclick="abrirModalProducto()">➕ Nuevo</button>
            <?php endif; ?>
            <button class="btn btn-warning btn-sm" onclick="verProductosBajos()">⚠️ Bajo stock</button>
        </div>
    </h2>
    <input type="text" class="search-box" id="searchProductos" placeholder="🔍 Buscar producto..." oninput="renderProductos()">
    <div class="table-wrapper" style="max-height:500px">
        <table id="tablaProductos">
            <thead><tr><th>Producto</th><th>Categoría</th><th class="num">Stock</th><th class="num">Mín.</th><th class="num">Precio</th><th style="text-align:center">Acciones</th></tr></thead>
            <tbody id="tbodyProductos"></tbody>
        </table>
    </div>
</div>

<div class="panel">
    <h2><span class="title">💰 Cierre de caja</span>
        <div class="header-actions">
            <input type="date" id="cajaFecha" onchange="renderCajaDia()" style="padding:6px 12px;border:2px solid #e9d5ff;border-radius:8px">
            <button class="btn btn-outline btn-sm" onclick="document.getElementById('cajaFecha').value=hoyISO();renderCajaDia()">Hoy</button>
            <?php if ($permisos['editar']): ?>
                <button class="btn btn-success btn-sm" onclick="cerrarCajaDia()">🔒 Cerrar caja</button>
            <?php endif; ?>
            <button class="btn btn-pdf btn-sm" onclick="imprimirCajaDia()">🖨 Imprimir</button>
        </div>
    </h2>
    <div id="cajaResumen"></div>
</div>

<div class="panel">
    <h2><span class="title">📚 Historial de citas</span><span class="badge-count" id="countTabla">0</span></h2>
    <input type="text" class="search-box" id="searchDetalle" placeholder="🔍 Buscar...">
    <div class="table-wrapper">
        <table id="tablaCitas">
            <thead><tr>
                <th class="col-correlativo" style="text-align:center">#</th>
                <th>Fecha</th><th>Inicio</th><th>Fin</th><th>Dur.</th>
                <th>Cliente</th><th>📞</th><th>Servicio</th><th>Profesional</th>
                <th>Estado</th><th class="num">Total</th><th>Pago</th>
                <th style="text-align:center">Acciones</th>
            </tr></thead>
            <tbody id="tbodyCitas"></tbody>
        </table>
    </div>
</div>

<div class="panel">
    <h2>📊 Indicadores clave</h2>
    <div class="kpis" id="kpis"></div>
</div>

<div class="charts-grid">
    <div class="chart-box"><h3>Ingresos por día (30 días)</h3><div class="chart-container"><canvas id="chartIngresos"></canvas></div></div>
    <div class="chart-box"><h3>Servicios más solicitados</h3><div class="chart-container"><canvas id="chartServicios"></canvas></div></div>
</div>

<div class="panel">
    <h2><span class="title">👤 Clientes</span><span class="badge-count" id="countClientes">0</span>
        <div class="header-actions">
            <?php if ($permisos['crear']): ?>
                <button class="btn btn-primary btn-sm" onclick="abrirModalCliente()">➕ Nuevo</button>
            <?php endif; ?>
        </div>
    </h2>
    <input type="text" class="search-box" id="searchClientes" placeholder="🔍 Buscar..." oninput="renderClientes()">
    <div class="table-wrapper" style="max-height:400px">
        <table id="tablaClientes">
            <thead><tr>
                <th>Nombre</th><th>📞 Teléfono</th><th>Nivel</th>
                <th class="num">Puntos</th><th class="num">Citas</th><th class="num">Total</th>
                <th style="text-align:center">Acciones</th>
            </tr></thead>
            <tbody id="tbodyClientes"></tbody>
        </table>
    </div>
</div>

<footer>
    <div><strong><?=APP_NAME?></strong> · <span id="year"></span></div>
    <div style="margin-top:6px;font-size:11px;opacity:.75">v<?=APP_VERSION?></div>
</footer>
</div>

<div class="toast" id="toast"></div>

<div class="modal-overlay" id="modalConfirm">
    <div class="modal">
        <div class="modal-header"><h3 id="modalTitle">Confirmar</h3><button class="modal-close" onclick="cerrarModal()">×</button></div>
        <div class="modal-body"><p id="modalMensaje"></p></div>
        <div class="modal-footer">
            <button class="btn btn-outline" onclick="cerrarModal()">Cancelar</button>
            <button class="btn btn-danger" id="modalConfirmBtn">Confirmar</button>
        </div>
    </div>
</div>

<div class="modal-overlay" id="modalCliente">
    <div class="modal" style="max-width:520px">
        <div class="modal-header"><h3 id="modalClienteTitulo">Cliente</h3><button class="modal-close" onclick="cerrarModalCliente()">×</button></div>
        <div class="modal-body">
            <input type="hidden" id="cliId" value="">
            <div class="form-grid" style="grid-template-columns:1fr 1fr">
                <div class="form-group full"><label>Nombre *</label><input type="text" id="cliNombre"></div>
                <div class="form-group"><label>📞 Teléfono</label><input type="text" id="cliTelefono"></div>
                <div class="form-group"><label>📧 Email</label><input type="email" id="cliEmail"></div>
                <div class="form-group"><label>🎂 Nacimiento</label><input type="date" id="cliFechaNac"></div>
                <div class="form-group full"><label>⚠️ Alergias</label><input type="text" id="cliAlergias"></div>
                <div class="form-group full"><label>📝 Notas</label><input type="text" id="cliNotas"></div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-outline" onclick="cerrarModalCliente()">Cancelar</button>
            <button class="btn btn-primary" onclick="guardarClienteModal()">💾 Guardar</button>
        </div>
    </div>
</div>

<div class="modal-overlay" id="modalServicio">
    <div class="modal" style="max-width:520px">
        <div class="modal-header"><h3 id="modalServicioTitulo">Servicio</h3><button class="modal-close" onclick="cerrarModalServicio()">×</button></div>
        <div class="modal-body">
            <input type="hidden" id="srvId" value="">
            <div class="form-grid" style="grid-template-columns:1fr 1fr">
                <div class="form-group full"><label>Nombre *</label><input type="text" id="srvNombre"></div>
                <div class="form-group"><label>Categoría</label>
                    <select id="srvCategoria">
                        <option>Manicure</option><option>Pedicure</option><option>Acrílicas</option>
                        <option>Diseño</option><option>Spa</option><option>Otros</option>
                    </select>
                </div>
                <div class="form-group"><label>💵 Precio</label><input type="number" id="srvPrecio" step="0.01" value="0"></div>
                <div class="form-group"><label>⏱️ Duración (min)</label><input type="number" id="srvDuracion" value="60"></div>
                <div class="form-group"><label>🔁 Repetir cada (días)</label><input type="number" id="srvRepeticion" value="21"></div>
                <div class="form-group full"><label>Descripción</label><input type="text" id="srvDescripcion"></div>
                <div class="form-group full"><label><input type="checkbox" id="srvActivo" checked> Activo</label></div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-outline" onclick="cerrarModalServicio()">Cancelar</button>
            <button class="btn btn-primary" onclick="guardarServicioModal()">💾 Guardar</button>
        </div>
    </div>
</div>

<div class="modal-overlay" id="modalProducto">
    <div class="modal" style="max-width:520px">
        <div class="modal-header"><h3 id="modalProductoTitulo">Producto</h3><button class="modal-close" onclick="cerrarModalProducto()">×</button></div>
        <div class="modal-body">
            <input type="hidden" id="prodId">
            <div class="form-grid" style="grid-template-columns:1fr 1fr">
                <div class="form-group full"><label>Nombre *</label><input type="text" id="prodNombre"></div>
                <div class="form-group"><label>Categoría</label>
                    <select id="prodCategoria">
                        <option>Esmalte</option><option>Acrílico</option><option>Gel</option>
                        <option>Tips</option><option>Remover</option><option>Lima</option>
                        <option>Pincel</option><option>Decoración</option><option>Cuidado</option><option>Otro</option>
                    </select>
                </div>
                <div class="form-group"><label>Marca</label><input type="text" id="prodMarca"></div>
                <div class="form-group"><label>Unidad</label>
                    <select id="prodUnidad"><option>unidad</option><option>ml</option><option>g</option><option>par</option><option>kit</option></select>
                </div>
                <div class="form-group"><label>Stock</label><input type="number" id="prodStock" step="0.01" value="0"></div>
                <div class="form-group"><label>Stock mínimo</label><input type="number" id="prodStockMin" step="0.01" value="3"></div>
                <div class="form-group"><label>Costo</label><input type="number" id="prodCosto" step="0.01" value="0"></div>
                <div class="form-group"><label>Precio venta</label><input type="number" id="prodPrecio" step="0.01" value="0"></div>
                <div class="form-group full"><label><input type="checkbox" id="prodActivo" checked> Activo</label></div>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-outline" onclick="cerrarModalProducto()">Cancelar</button>
            <button class="btn btn-primary" onclick="guardarProductoModal()">💾 Guardar</button>
        </div>
    </div>
</div>

<script>
const USUARIO_ACTUAL = <?= json_encode($userSafe, JSON_UNESCAPED_UNICODE) ?>;
const CSRF_TOKEN     = <?= json_encode($csrf) ?>;
let   DATA           = <?= json_encode($citasIniciales, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
let   CLIENTES       = <?= json_encode($clientesIniciales, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
let   SERVICIOS      = <?= json_encode($serviciosIniciales, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
let   PRODUCTOS      = <?= json_encode($productosIniciales, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
const PERMISOS       = <?= json_encode($permisos, JSON_UNESCAPED_UNICODE) ?>;
const API = '<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>?api=1';

async function apiCall(action, payload = {}) {
    const r = await fetch(API, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action, csrf: CSRF_TOKEN, ...payload })
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok || j.error) throw new Error(j.error || ('HTTP ' + r.status));
    return j;
}
function esc(s){ return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function hoyISO(){ const d=new Date(); return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0'); }
function horaActual(){ const d=new Date(); return String(d.getHours()).padStart(2,'0')+':'+String(d.getMinutes()).padStart(2,'0'); }
function minutosDuracion(ini,fin){
    if(!ini||!fin) return 0;
    const [h1,m1]=ini.split(':').map(Number), [h2,m2]=fin.split(':').map(Number);
    let min=(h2*60+m2)-(h1*60+m1); if(min<0) min+=24*60; return min;
}
function calcularDuracion(ini,fin){ const m=minutosDuracion(ini,fin); return m===0?'':`${Math.floor(m/60)}h ${m%60}m`; }
function mostrarToast(msg,tipo='success'){
    const t=document.getElementById('toast'); t.textContent=msg;
    t.className='toast show '+(tipo!=='success'?tipo:'');
    setTimeout(()=>t.className='toast '+(tipo!=='success'?tipo:''),3000);
}
function abrirModal(t,m,cb){
    document.getElementById('modalTitle').textContent=t;
    document.getElementById('modalMensaje').textContent=m;
    document.getElementById('modalConfirmBtn').onclick=()=>{cerrarModal();cb();};
    document.getElementById('modalConfirm').classList.add('show');
}
function cerrarModal(){ document.getElementById('modalConfirm').classList.remove('show'); }
function toggleUserMenu(e){ e.stopPropagation(); document.getElementById('userDropdown').classList.toggle('show'); }
document.addEventListener('click', () => document.getElementById('userDropdown').classList.remove('show'));

const ESTADO_LABEL = {
    'PENDIENTE':'⏳ Pendiente','CONFIRMADA':'✅ Confirmada','EN_PROCESO':'🔄 En proceso',
    'COMPLETADA':'💅 Completada','CANCELADA':'❌ Cancelada','NO_ASISTIO':'👻 No asistió'
};
const METODO_LABEL = {'EFECTIVO':'💵','PAGO_MOVIL':'📱','TRANSFERENCIA':'🏦','PUNTO':'💳','ZELLE':'💸','BINANCE':'🪙','OTRO':'Otro'};

let editandoId = null;
let PRODUCTOS_CITA_TMP = [];
let charts = {};

function nivelClienteJS(puntos){
    if (puntos >= 1000) return {nivel:'Diamante', pct:15, color:'#06b6d4'};
    if (puntos >= 500) return {nivel:'Oro', pct:10, color:'#f59e0b'};
    if (puntos >= 200) return {nivel:'Plata', pct:5, color:'#94a3b8'};
    return {nivel:'Bronce', pct:0, color:'#a16207'};
}
function actualizarHeaderUsuario(){
    document.getElementById('userNameHeader').textContent = USUARIO_ACTUAL.nombre;
    document.getElementById('userRoleHeader').textContent = USUARIO_ACTUAL.rol;
    document.getElementById('userAvatar').textContent     = USUARIO_ACTUAL.nombre.charAt(0).toUpperCase();
}
function cerrarSesion(){
    abrirModal('Cerrar sesión','¿Está seguro?',()=>{ window.location = '<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>?action=logout'; });
}
async function cambiarMiPassword(){
    document.getElementById('userDropdown').classList.remove('show');
    const actual=prompt('Contraseña actual:'); if(!actual) return;
    const nueva=prompt('Nueva (mín. 6):'); if(!nueva||nueva.length<6) return mostrarToast('⚠ Corta','error');
    try{ await apiCall('user_change_my_password',{actual,nueva}); mostrarToast('✅ Actualizada'); }
    catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
async function abrirGestionUsuarios(){
    document.getElementById('userDropdown').classList.remove('show');
    if(!PERMISOS.usuarios) return mostrarToast('🚫 Solo admin','error');
    let users;
    try{ users=(await apiCall('users_list')).usuarios; }catch(e){ return mostrarToast('❌ '+e.message,'error'); }
    const lista=users.map(u=>`${u.activo==1?'✅':'🚫'} ${u.usuario} · ${u.nombre} · ${u.rol}`).join('\n');
    const op=prompt(`👥 USUARIOS\n\n${lista}\n\n[N] Nuevo · [C] Cambiar pass · [A] Activ/Desac · [E] Eliminar`);
    if(!op) return;
    const o=op.toUpperCase().trim();
    try{
        if(o==='N'){
            const u=prompt('Usuario:'); if(!u) return;
            const n=prompt('Nombre:')||u;
            const r=prompt('Rol (Administrador/Recepcionista/Manicurista):','Recepcionista')||'Recepcionista';
            const p=prompt('Contraseña:') ; if(!p||p.length<6) return;
            await apiCall('user_create',{usuario:u,nombre:n,rol:r,password:p});
            mostrarToast('✅ Creado');
        } else if(o==='C'){
            const u=prompt('Usuario:'); if(!u) return;
            const f=users.find(x=>x.usuario.toLowerCase()===u.toLowerCase()); if(!f) return;
            const p=prompt('Nueva contraseña:'); if(!p||p.length<6) return;
            await apiCall('user_change_password',{id:f.id,password:p}); mostrarToast('✅');
        } else if(o==='A'){
            const u=prompt('Usuario:'); if(!u) return;
            const f=users.find(x=>x.usuario.toLowerCase()===u.toLowerCase()); if(!f) return;
            const res=await apiCall('user_toggle',{id:f.id});
            mostrarToast(res.activo?'✅ Activado':'🚫 Desactivado');
        } else if(o==='E'){
            const u=prompt('Usuario:'); if(!u) return;
            const f=users.find(x=>x.usuario.toLowerCase()===u.toLowerCase()); if(!f) return;
            await apiCall('user_delete',{id:f.id}); mostrarToast('🗑');
        }
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
async function verAuditoria(){
    document.getElementById('userDropdown').classList.remove('show');
    if(!PERMISOS.usuarios) return mostrarToast('🚫','error');
    try{
        const {auditoria}=await apiCall('audit_list',{limit:300});
        const lineas = auditoria.map(a=>`${a.fecha} · ${a.usuario||'?'} · ${a.accion}`).join('\n');
        prompt('📜 AUDITORÍA:', lineas.slice(0, 6000));
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}

/* ── CITAS ── */
function recalcTotal(){
    const p = parseFloat(document.getElementById('cPrecio').value) || 0;
    const d = parseFloat(document.getElementById('cDescuento').value) || 0;
    document.getElementById('cTotal').value = Math.max(0, p - d).toFixed(2);
}
function aplicarServicio(){
    const id = parseInt(document.getElementById('cServicioId').value);
    const s = SERVICIOS.find(x => x.id === id);
    if (!s) return;
    document.getElementById('cPrecio').value = s.precio;
    const ini = document.getElementById('cHoraInicio').value;
    if (ini && s.duracionMin) {
        const [h,m] = ini.split(':').map(Number);
        const total = h*60 + m + s.duracionMin;
        document.getElementById('cHoraFin').value = String(Math.floor(total/60)%24).padStart(2,'0')+':'+String(total%60).padStart(2,'0');
    }
    recalcTotal();
    actualizarDuracionFormulario();
}
function actualizarDuracionFormulario(){
    const ini=document.getElementById('cHoraInicio').value, fin=document.getElementById('cHoraFin').value;
    document.getElementById('cDuracion').value=(ini&&fin)?(calcularDuracion(ini,fin)||'⚠'):'—';
}
function buscarClientePorNombre(nombre){
    if (!nombre) return null;
    return CLIENTES.find(c => c.nombre.toLowerCase() === nombre.trim().toLowerCase()) || null;
}
function autocompletarCliente(){
    const c = buscarClientePorNombre(document.getElementById('cClienteNombre').value);
    const info = document.getElementById('infoCliente');
    if (!c) { document.getElementById('cClienteId').value = ''; info.textContent = ''; return; }
    document.getElementById('cClienteId').value = c.id;
    document.getElementById('cClienteTelefono').value = c.telefono || '';
    const nv = nivelClienteJS(c.puntos||0);
    info.innerHTML = `✅ ${esc(c.nombre)} · ${nv.nivel} · ${c.puntos||0} pts`;
}
async function guardarCita(e){
    e.preventDefault();
    const c = {
        id: editandoId || 0,
        fecha: document.getElementById('cFecha').value,
        horaInicio: document.getElementById('cHoraInicio').value,
        horaFin: document.getElementById('cHoraFin').value || null,
        clienteId: parseInt(document.getElementById('cClienteId').value) || null,
        clienteNombre: document.getElementById('cClienteNombre').value.trim(),
        clienteTelefono: document.getElementById('cClienteTelefono').value.trim(),
        servicioId: parseInt(document.getElementById('cServicioId').value) || null,
        servicioNombre: (SERVICIOS.find(s => s.id === parseInt(document.getElementById('cServicioId').value))||{}).nombre || '',
        profesional: document.getElementById('cProfesional').value.trim(),
        precio: parseFloat(document.getElementById('cPrecio').value) || 0,
        descuento: parseFloat(document.getElementById('cDescuento').value) || 0,
        total: parseFloat(document.getElementById('cTotal').value) || 0,
        metodoPago: document.getElementById('cMetodoPago').value,
        estado: document.getElementById('cEstado').value,
        notas: document.getElementById('cNotas').value.trim(),
        productos: document.getElementById('cProductos').value.trim(),
        productosUsados: PRODUCTOS_CITA_TMP
    };
    if (!c.fecha || !c.horaInicio || !c.clienteNombre || !c.servicioNombre) {
        return mostrarToast('⚠ Complete campos','error');
    }
    try {
        const res = await apiCall('save', { cita: c });
        if (editandoId) {
            const idx = DATA.findIndex(x => x.id === editandoId);
            if (idx >= 0) DATA[idx] = res.cita;
            mostrarToast('✏️ Actualizada');
            cancelarEdicion();
        } else {
            DATA.unshift(res.cita);
            mostrarToast('✅ Guardada');
        }
        limpiarFormulario();
        PRODUCTOS = (await apiCall('productos_list',{soloActivos:false})).productos;
        renderTodo();
    } catch(err) { mostrarToast('❌ ' + err.message, 'error'); }
}
async function editarCita(id){
    const c = DATA.find(x => x.id === id); if (!c) return;
    const set=(i,v)=>{ const el=document.getElementById(i); if(el) el.value=v; };
    set('cFecha', c.fecha); set('cHoraInicio', c.horaInicio||''); set('cHoraFin', c.horaFin||'');
    set('cClienteId', c.clienteId||''); set('cClienteNombre', c.clienteNombre);
    set('cClienteTelefono', c.clienteTelefono||'');
    set('cServicioId', c.servicioId||'');
    set('cProfesional', c.profesional||'');
    set('cPrecio', c.precio); set('cDescuento', c.descuento);
    document.getElementById('cTotal').value = (c.total||0).toFixed(2);
    set('cMetodoPago', c.metodoPago||''); set('cEstado', c.estado||'PENDIENTE');
    set('cNotas', c.notas||''); set('cProductos', c.productos||'');
    actualizarDuracionFormulario();
    editandoId = id;
    document.getElementById('modoEdicion').style.display = 'inline-block';
    document.getElementById('btnGuardar').innerHTML = '💾 Actualizar';
    document.getElementById('btnCancelar').style.display = 'inline-flex';
    try {
        const r = await apiCall('cita_productos',{cita_id:id});
        PRODUCTOS_CITA_TMP = (r.items||[]).map(x=>({
            productoId: x.productoId, cantidad: parseFloat(x.cantidad),
            nombre: x.nombre, unidad: x.unidad
        }));
        renderProductosCita();
    } catch(e) {}
    document.querySelector('.panel').scrollIntoView({behavior:'smooth'});
}
function cancelarEdicion(){
    editandoId = null;
    PRODUCTOS_CITA_TMP = [];
    document.getElementById('modoEdicion').style.display = 'none';
    document.getElementById('btnGuardar').innerHTML = '💾 Guardar cita';
    document.getElementById('btnCancelar').style.display = 'none';
    limpiarFormulario();
}
function limpiarFormulario(){
    const form = document.getElementById('formCita');
    if (!form) return;
    form.reset();
    document.getElementById('cFecha').value = hoyISO();
    document.getElementById('cHoraInicio').value = horaActual();
    document.getElementById('cDuracion').value = '—';
    document.getElementById('cPrecio').value = 0;
    document.getElementById('cDescuento').value = 0;
    document.getElementById('cTotal').value = '0.00';
    document.getElementById('cClienteId').value = '';
    document.getElementById('infoCliente').textContent = '';
    PRODUCTOS_CITA_TMP = [];
    renderProductosCita();
}
function eliminarCita(id){
    abrirModal('Eliminar','¿Está seguro?',async()=>{
        try{
            await apiCall('delete',{id});
            DATA = DATA.filter(c => c.id !== id);
            PRODUCTOS = (await apiCall('productos_list',{soloActivos:false})).productos;
            renderTodo(); mostrarToast('🗑');
        }catch(e){ mostrarToast('❌ '+e.message,'error'); }
    });
}

/* ── INSUMOS ── */
function agregarProductoACita(){
    const pid = parseInt(document.getElementById('cpProducto').value);
    const cant = parseFloat(document.getElementById('cpCantidad').value);
    if(!pid || cant<=0) return mostrarToast('⚠ Selecciona producto','error');
    const p = PRODUCTOS.find(x=>x.id===pid); if(!p) return;
    const idx = PRODUCTOS_CITA_TMP.findIndex(x=>x.productoId===pid);
    if (idx >= 0) PRODUCTOS_CITA_TMP[idx].cantidad += cant;
    else PRODUCTOS_CITA_TMP.push({productoId:pid, cantidad:cant, nombre:p.nombre, unidad:p.unidad});
    document.getElementById('cpCantidad').value = 1;
    renderProductosCita();
}
function quitarProductoDeCita(i){ PRODUCTOS_CITA_TMP.splice(i,1); renderProductosCita(); }
function renderProductosCita(){
    const cont = document.getElementById('listaProductosCita'); if(!cont) return;
    cont.innerHTML = PRODUCTOS_CITA_TMP.map((it,i)=>`
        <span class="chip-producto">📦 ${esc(it.nombre)} · ${it.cantidad} ${esc(it.unidad)}
            <button type="button" onclick="quitarProductoDeCita(${i})">×</button>
        </span>`).join('');
}

/* ── INVENTARIO ── */
function renderProductos(){
    const tb = document.getElementById('tbodyProductos'); if(!tb) return;
    const q = (document.getElementById('searchProductos')?.value || '').toLowerCase();
    const lista = q ? PRODUCTOS.filter(p=>(p.nombre+' '+p.marca+' '+p.categoria).toLowerCase().includes(q)) : PRODUCTOS;
    document.getElementById('countProductos').textContent = PRODUCTOS.length;
    tb.innerHTML = lista.map(p=>`<tr class="${p.bajoStock?'bajo-stock':''}">
        <td data-label="Producto"><strong>${esc(p.nombre)}</strong></td>
        <td data-label="Categoría">${esc(p.categoria)}</td>
        <td class="num" data-label="Stock">${p.stock.toFixed(2)} ${esc(p.unidad)} ${p.bajoStock?'⚠️':''}</td>
        <td class="num" data-label="Mín.">${p.stockMin.toFixed(0)}</td>
        <td class="num" data-label="Precio">$${p.precio.toFixed(2)}</td>
        <td data-label="Acciones" style="text-align:center;white-space:nowrap">
            ${PERMISOS.catalogo?`
                <button class="btn btn-success btn-sm" onclick="entradaProducto(${p.id})">➕</button>
                <button class="btn btn-warning btn-sm" onclick="ajusteProducto(${p.id})">⚙️</button>
                <button class="btn btn-primary btn-sm" onclick="editarProducto(${p.id})">✏️</button>
                <button class="btn btn-danger btn-sm" onclick="eliminarProducto(${p.id})">🗑</button>
            `:''}
        </td></tr>`).join('') || '<tr><td colspan="6" class="empty">Sin productos</td></tr>';
}
function poblarSelectProductos(){
    const sel = document.getElementById('cpProducto'); if(!sel) return;
    sel.innerHTML = '<option value="">-- Seleccionar --</option>' +
        PRODUCTOS.filter(p=>p.activo==1).map(p=>`<option value="${p.id}">${esc(p.nombre)} (${p.stock.toFixed(2)} ${esc(p.unidad)})</option>`).join('');
}
function abrirModalProducto(){
    document.getElementById('prodId').value='';
    document.getElementById('prodNombre').value='';
    document.getElementById('prodStock').value=0;
    document.getElementById('prodStockMin').value=3;
    document.getElementById('prodCosto').value=0;
    document.getElementById('prodPrecio').value=0;
    document.getElementById('prodActivo').checked=true;
    document.getElementById('modalProductoTitulo').textContent='Nuevo producto';
    document.getElementById('modalProducto').classList.add('show');
}
function editarProducto(id){
    const p = PRODUCTOS.find(x=>x.id===id); if(!p) return;
    document.getElementById('prodId').value=p.id;
    document.getElementById('prodNombre').value=p.nombre;
    document.getElementById('prodCategoria').value=p.categoria;
    document.getElementById('prodMarca').value=p.marca||'';
    document.getElementById('prodUnidad').value=p.unidad;
    document.getElementById('prodStock').value=p.stock;
    document.getElementById('prodStockMin').value=p.stockMin;
    document.getElementById('prodCosto').value=p.costo;
    document.getElementById('prodPrecio').value=p.precio;
    document.getElementById('prodActivo').checked = p.activo==1;
    document.getElementById('modalProductoTitulo').textContent='Editar producto';
    document.getElementById('modalProducto').classList.add('show');
}
function cerrarModalProducto(){ document.getElementById('modalProducto').classList.remove('show'); }
async function guardarProductoModal(){
    const p = {
        id: parseInt(document.getElementById('prodId').value)||0,
        nombre: document.getElementById('prodNombre').value.trim(),
        categoria: document.getElementById('prodCategoria').value,
        marca: document.getElementById('prodMarca').value.trim(),
        unidad: document.getElementById('prodUnidad').value,
        stock: parseFloat(document.getElementById('prodStock').value)||0,
        stockMin: parseFloat(document.getElementById('prodStockMin').value)||0,
        costo: parseFloat(document.getElementById('prodCosto').value)||0,
        precio: parseFloat(document.getElementById('prodPrecio').value)||0,
        activo: document.getElementById('prodActivo').checked?1:0
    };
    if(!p.nombre) return mostrarToast('⚠ Nombre obligatorio','error');
    try{
        await apiCall('producto_save',{producto:p});
        mostrarToast('✅');
        cerrarModalProducto();
        PRODUCTOS = (await apiCall('productos_list',{soloActivos:false})).productos;
        renderProductos(); poblarSelectProductos();
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
function eliminarProducto(id){
    const p = PRODUCTOS.find(x=>x.id===id); if(!p) return;
    abrirModal('Eliminar producto',`¿Eliminar "${p.nombre}"?`,async()=>{
        try{ await apiCall('producto_delete',{id}); mostrarToast('🗑');
            PRODUCTOS=(await apiCall('productos_list',{soloActivos:false})).productos;
            renderProductos(); poblarSelectProductos();
        }catch(e){ mostrarToast('❌ '+e.message,'error'); }
    });
}
async function entradaProducto(id){
    const cant = parseFloat(prompt('Cantidad a ingresar:','1')); if(!cant||cant<=0) return;
    try{ await apiCall('producto_entrada',{id,cantidad:cant,motivo:'Compra'});
        PRODUCTOS=(await apiCall('productos_list',{soloActivos:false})).productos;
        renderProductos(); poblarSelectProductos(); mostrarToast('✅');
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
async function ajusteProducto(id){
    const p = PRODUCTOS.find(x=>x.id===id); if(!p) return;
    const stock = parseFloat(prompt('Nuevo stock:', p.stock)); if(isNaN(stock)) return;
    const motivo = prompt('Motivo:','Conteo físico')||'Ajuste';
    try{ await apiCall('producto_ajuste',{id,stock,motivo});
        PRODUCTOS=(await apiCall('productos_list',{soloActivos:false})).productos;
        renderProductos(); mostrarToast('✅');
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
function verProductosBajos(){
    const bajos = PRODUCTOS.filter(p=>p.bajoStock);
    if(!bajos.length) return mostrarToast('✅ Sin productos bajos','info');
    alert('⚠️ BAJO STOCK\n\n' + bajos.map(p=>`${p.nombre}: ${p.stock} ${p.unidad}`).join('\n'));
}

/* ── CAJA ── */
async function renderCajaDia(){
    const f = document.getElementById('cajaFecha').value || hoyISO();
    try{
        const r = await apiCall('caja_dia',{fecha:f});
        const t = r.totales;
        document.getElementById('cajaResumen').innerHTML = `
            <div class="kpis">
                <div class="kpi green"><span class="val">$${t.EFECTIVO.toFixed(2)}</span><span class="lbl">💵 Efectivo</span></div>
                <div class="kpi blue"><span class="val">$${t.PAGO_MOVIL.toFixed(2)}</span><span class="lbl">📱 P.Móvil</span></div>
                <div class="kpi teal"><span class="val">$${t.TRANSFERENCIA.toFixed(2)}</span><span class="lbl">🏦 Transf.</span></div>
                <div class="kpi orange"><span class="val">$${t.PUNTO.toFixed(2)}</span><span class="lbl">💳 Punto</span></div>
                <div class="kpi pink"><span class="val">$${t.ZELLE.toFixed(2)}</span><span class="lbl">💸 Zelle</span></div>
                <div class="kpi" style="background:linear-gradient(135deg,#be185d,#4a1d4f)"><span class="val">$${r.totalGeneral.toFixed(2)}</span><span class="lbl">💰 Total</span></div>
            </div>
            <div style="margin-top:14px;font-size:13px;color:#4a1d4f;display:flex;gap:20px;flex-wrap:wrap">
                <span>📋 <strong>${r.numCitas}</strong> citas</span>
                <span>👤 <strong>${r.numClientes}</strong> clientes</span>
                ${r.yaCerrado ? '<span style="color:#10b981;font-weight:700">✅ Cerrada</span>' : '<span style="color:#f59e0b;font-weight:700">⏳ Abierta</span>'}
            </div>`;
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
async function cerrarCajaDia(){
    const f = document.getElementById('cajaFecha').value || hoyISO();
    const nota = prompt('Nota del cierre:','')||'';
    abrirModal('Cerrar caja',`¿Cerrar caja del ${f}?`,async()=>{
        try{ await apiCall('caja_cerrar',{fecha:f,nota}); mostrarToast('✅ Caja cerrada'); renderCajaDia(); }
        catch(e){ mostrarToast('❌ '+e.message,'error'); }
    });
}
function imprimirCajaDia(){
    const f = document.getElementById('cajaFecha').value || hoyISO();
    const contenido = document.getElementById('cajaResumen').innerHTML;
    const html = `<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Arqueo ${f}</title>
    <style>body{font-family:'Segoe UI',sans-serif;padding:25px}
    h1{font-size:18px;color:#4a1d4f}
    .kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:15px 0}
    .kpi{padding:14px;border-radius:8px;text-align:center;color:#fff;background:#7c3aed}
    .kpi.green{background:#10b981}.kpi.blue{background:#3b82f6}.kpi.teal{background:#14b8a6}
    .kpi.pink{background:#ec4899}.kpi.orange{background:#f59e0b}
    .kpi .val{font-size:18px;font-weight:800;display:block}.kpi .lbl{font-size:10px;text-transform:uppercase}
    </style></head><body>
    <h1>💰 Arqueo de caja · ${f}</h1>
    ${contenido}
    <script>window.onload=function(){setTimeout(function(){window.print()},300)};<\/script>
    </body></html>`;
    const w = window.open('','_blank','width=800,height=900');
    if(w){w.document.write(html); w.document.close();}
}

/* ── CLIENTES ── */
function abrirModalCliente(){
    document.getElementById('cliId').value='';
    ['cliNombre','cliTelefono','cliEmail','cliFechaNac','cliAlergias','cliNotas'].forEach(id=>document.getElementById(id).value='');
    document.getElementById('modalClienteTitulo').textContent='Nuevo cliente';
    document.getElementById('modalCliente').classList.add('show');
}
function editarCliente(id){
    const c = CLIENTES.find(x => x.id === id); if(!c) return;
    document.getElementById('cliId').value = c.id;
    document.getElementById('cliNombre').value = c.nombre;
    document.getElementById('cliTelefono').value = c.telefono||'';
    document.getElementById('cliEmail').value = c.email||'';
    document.getElementById('cliFechaNac').value = c.fechaNacimiento||'';
    document.getElementById('cliAlergias').value = c.alergias||'';
    document.getElementById('cliNotas').value = c.notas||'';
    document.getElementById('modalClienteTitulo').textContent = 'Editar cliente';
    document.getElementById('modalCliente').classList.add('show');
}
function cerrarModalCliente(){ document.getElementById('modalCliente').classList.remove('show'); }
async function guardarClienteModal(){
    const c = {
        id: parseInt(document.getElementById('cliId').value) || 0,
        nombre: document.getElementById('cliNombre').value.trim(),
        telefono: document.getElementById('cliTelefono').value.trim(),
        email: document.getElementById('cliEmail').value.trim(),
        fechaNacimiento: document.getElementById('cliFechaNac').value || null,
        alergias: document.getElementById('cliAlergias').value.trim(),
        notas: document.getElementById('cliNotas').value.trim()
    };
    if(!c.nombre) return mostrarToast('⚠ Nombre obligatorio','error');
    try{
        await apiCall('cliente_save', { cliente: c });
        CLIENTES = (await apiCall('clientes_list')).clientes;
        mostrarToast('✅');
        cerrarModalCliente();
        renderTodo(); poblarDatalists();
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
function eliminarCliente(id){
    const c = CLIENTES.find(x => x.id === id); if(!c) return;
    abrirModal('Eliminar cliente',`¿Eliminar a "${c.nombre}"?`,async()=>{
        try{ await apiCall('cliente_delete', { id }); CLIENTES = CLIENTES.filter(x=>x.id!==id);
            mostrarToast('🗑'); renderTodo(); poblarDatalists(); }
        catch(e){ mostrarToast('❌ '+e.message,'error'); }
    });
}
async function setClientePass(id){
    const p = prompt('Contraseña del portal (mín. 4):'); if(!p||p.length<4) return;
    try{ await apiCall('cliente_set_password',{id,password:p}); mostrarToast('✅ Contraseña asignada'); }
    catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
async function verHistorialPuntos(id){
    try{
        const r = await apiCall('historial_puntos',{cliente_id:id});
        const lineas = r.historial.map(h=>`${h.fecha} · ${h.puntos>=0?'+':''}${h.puntos} pts · ${h.motivo}`).join('\n');
        prompt('🎁 Historial de puntos:', lineas.slice(0,6000) || 'Sin movimientos');
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}

/* ── SERVICIOS ── */
function abrirModalServicio(){
    document.getElementById('srvId').value='';
    document.getElementById('srvNombre').value='';
    document.getElementById('srvCategoria').value='Manicure';
    document.getElementById('srvPrecio').value=0;
    document.getElementById('srvDuracion').value=60;
    document.getElementById('srvRepeticion').value=21;
    document.getElementById('srvDescripcion').value='';
    document.getElementById('srvActivo').checked=true;
    document.getElementById('modalServicioTitulo').textContent='Nuevo servicio';
    document.getElementById('modalServicio').classList.add('show');
}
function editarServicio(id){
    const s = SERVICIOS.find(x => x.id === id); if(!s) return;
    document.getElementById('srvId').value=s.id;
    document.getElementById('srvNombre').value=s.nombre;
    document.getElementById('srvCategoria').value=s.categoria;
    document.getElementById('srvPrecio').value=s.precio;
    document.getElementById('srvDuracion').value=s.duracionMin;
    document.getElementById('srvRepeticion').value=s.repeticionDias||'';
    document.getElementById('srvDescripcion').value=s.descripcion||'';
    document.getElementById('srvActivo').checked = s.activo === 1;
    document.getElementById('modalServicioTitulo').textContent='Editar servicio';
    document.getElementById('modalServicio').classList.add('show');
}
function cerrarModalServicio(){ document.getElementById('modalServicio').classList.remove('show'); }
async function guardarServicioModal(){
    const s = {
        id: parseInt(document.getElementById('srvId').value) || 0,
        nombre: document.getElementById('srvNombre').value.trim(),
        categoria: document.getElementById('srvCategoria').value,
        precio: parseFloat(document.getElementById('srvPrecio').value) || 0,
        duracionMin: parseInt(document.getElementById('srvDuracion').value) || 60,
        repeticionDias: document.getElementById('srvRepeticion').value !== '' ? parseInt(document.getElementById('srvRepeticion').value) : null,
        descripcion: document.getElementById('srvDescripcion').value.trim(),
        activo: document.getElementById('srvActivo').checked ? 1 : 0
    };
    if(!s.nombre) return mostrarToast('⚠ Nombre obligatorio','error');
    try{
        await apiCall('servicio_save', { servicio: s });
        SERVICIOS = (await apiCall('servicios_list')).servicios;
        mostrarToast('✅');
        cerrarModalServicio();
        renderTodo(); poblarServiciosSelect();
    }catch(e){ mostrarToast('❌ '+e.message,'error'); }
}
function eliminarServicio(id){
    const s = SERVICIOS.find(x => x.id === id); if(!s) return;
    abrirModal('Eliminar servicio',`¿Eliminar "${s.nombre}"?`,async()=>{
        try{ await apiCall('servicio_delete', { id }); SERVICIOS = SERVICIOS.filter(x=>x.id!==id);
            mostrarToast('🗑'); renderTodo(); poblarServiciosSelect(); }
        catch(e){ mostrarToast('❌ '+e.message,'error'); }
    });
}

/* ── RENDER ── */
function poblarDatalists(){
    const dlC = document.getElementById('listaClientes');
    if (dlC) dlC.innerHTML = CLIENTES.map(c => `<option value="${esc(c.nombre)}">${esc(c.telefono||'')}</option>`).join('');
    const profes = [...new Set(DATA.map(c => c.profesional).filter(Boolean))].sort();
    const dlP = document.getElementById('listaProfesionales');
    if (dlP) dlP.innerHTML = profes.map(p => `<option value="${esc(p)}">`).join('');
}
function poblarServiciosSelect(){
    const sel = document.getElementById('cServicioId'); if (!sel) return;
    const val = sel.value;
    sel.innerHTML = '<option value="">-- Seleccionar --</option>' +
        SERVICIOS.filter(s => s.activo === 1).map(s =>
            `<option value="${s.id}">${esc(s.nombre)} — $${s.precio.toFixed(2)} (${s.duracionMin} min)</option>`
        ).join('');
    sel.value = val;
}
function renderServicios(){
    const tbody = document.getElementById('tbodyServicios'); if (!tbody) return;
    tbody.innerHTML = SERVICIOS.map(s => `
        <tr style="${s.activo? '':'opacity:.5'}">
            <td data-label="Nombre"><strong>${esc(s.nombre)}</strong></td>
            <td data-label="Categoría">${esc(s.categoria)}</td>
            <td class="num" data-label="Precio">$${s.precio.toFixed(2)}</td>
            <td class="num" data-label="Duración">${s.duracionMin} min</td>
            <td class="num" data-label="Repetir">${s.repeticionDias ? s.repeticionDias + ' d' : '—'}</td>
            <td data-label="Acciones" style="text-align:center;white-space:nowrap">
                <button class="btn btn-primary btn-sm" onclick="editarServicio(${s.id})">✏️</button>
                <button class="btn btn-danger btn-sm" onclick="eliminarServicio(${s.id})">🗑</button>
            </td>
        </tr>
    `).join('') || '<tr><td colspan="6" class="empty">Sin servicios</td></tr>';
}
function renderCitas(){
    const data = [...DATA].sort((a,b) => b.fecha.localeCompare(a.fecha) || (b.horaInicio||'').localeCompare(a.horaInicio||''));
    document.getElementById('countTabla').textContent = data.length;
    document.getElementById('tbodyCitas').innerHTML = data.map((c, idx) => {
        const dur = calcularDuracion(c.horaInicio, c.horaFin);
        const estadoTag = `<span class="tag ${c.estado.toLowerCase()}">${ESTADO_LABEL[c.estado] || c.estado}</span>`;
        const metodo = c.metodoPago ? (METODO_LABEL[c.metodoPago] || c.metodoPago) : '—';
        return `<tr>
            <td data-label="#" class="col-correlativo">${idx+1}</td>
            <td data-label="Fecha">${esc(c.fecha)}</td>
            <td data-label="Inicio"><span class="tag hora">${esc(c.horaInicio)||'—'}</span></td>
            <td data-label="Fin"><span class="tag hora">${esc(c.horaFin)||'—'}</span></td>
            <td data-label="Duración">${dur||'—'}</td>
            <td data-label="Cliente"><strong>${esc(c.clienteNombre)}</strong></td>
            <td data-label="Teléfono">${esc(c.clienteTelefono)||'—'}</td>
            <td data-label="Servicio"><span class="tag servicio">${esc(c.servicioNombre)}</span></td>
            <td data-label="Profesional">${c.profesional?`<span class="tag prof">${esc(c.profesional)}</span>`:'—'}</td>
            <td data-label="Estado">${estadoTag}</td>
            <td class="num" data-label="Total"><strong style="color:#be185d">$${(c.total||0).toFixed(2)}</strong></td>
            <td data-label="Pago">${metodo}</td>
            <td data-label="Acciones" style="text-align:center;white-space:nowrap">
                ${PERMISOS.editar?`
                    <button class="btn btn-primary btn-sm" onclick="editarCita(${c.id})">✏️</button>
                    <button class="btn btn-danger btn-sm" onclick="eliminarCita(${c.id})">🗑</button>
                `:''}
            </td>
        </tr>`;
    }).join('') || '<tr><td colspan="13" class="empty">Sin citas</td></tr>';
}
function renderAgenda(){
    const cont = document.getElementById('agendaContenedor'); if (!cont) return;
    const f = document.getElementById('agendaFecha').value || hoyISO();
    const citas = DATA.filter(c => c.fecha === f).sort((a,b) => (a.horaInicio||'').localeCompare(b.horaInicio||''));
    if (citas.length === 0) { cont.innerHTML = `<div class="empty">📭 Sin citas para el ${esc(f)}</div>`; return; }
    cont.innerHTML = citas.map(c => `
        <div class="cita-card ${c.estado}">
            <div class="hora">${esc(c.horaInicio)||'--:--'}</div>
            <div class="info">
                <h4>${esc(c.clienteNombre)} ${c.clienteTelefono ? '· ' + esc(c.clienteTelefono) : ''}</h4>
                <p>💅 ${esc(c.servicioNombre)} ${c.profesional ? '· 👩‍🎨 ' + esc(c.profesional) : ''} · 💰 $${(c.total||0).toFixed(2)}</p>
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap">
                <span class="tag ${c.estado.toLowerCase()}">${ESTADO_LABEL[c.estado]||c.estado}</span>
                ${PERMISOS.editar?`
                    <button class="btn btn-primary btn-sm" onclick="editarCita(${c.id})">✏️</button>
                    <button class="btn btn-danger btn-sm" onclick="eliminarCita(${c.id})">🗑</button>
                `:''}
            </div>
        </div>
    `).join('');
}
function cambiarDia(delta){
    const el = document.getElementById('agendaFecha');
    const d = new Date((el.value || hoyISO()) + 'T00:00:00');
    d.setDate(d.getDate() + delta);
    el.value = d.toISOString().split('T')[0];
    renderAgenda();
}
function renderClientes(){
    const search = (document.getElementById('searchClientes')?.value || '').toLowerCase();
    const lista = CLIENTES.filter(c => {
        if (!search) return true;
        return (c.nombre+' '+(c.telefono||'')+' '+(c.email||'')).toLowerCase().includes(search);
    });
    document.getElementById('countClientes').textContent = CLIENTES.length;
    document.getElementById('tbodyClientes').innerHTML = lista.map(c => {
        const citasCli = DATA.filter(x => x.clienteId === c.id);
        const completadas = citasCli.filter(x => x.estado === 'COMPLETADA');
        const totalGastado = completadas.reduce((s,x) => s + (x.total||0), 0);
        const nv = nivelClienteJS(c.puntos||0);
        return `<tr>
            <td data-label="Nombre"><strong>${esc(c.nombre)}</strong>${c.alergias?`<br><small style="color:#dc2626">⚠️ ${esc(c.alergias)}</small>`:''}</td>
            <td data-label="Teléfono">${esc(c.telefono)||'—'}</td>
            <td data-label="Nivel"><span style="background:${nv.color};color:#fff;padding:2px 8px;border-radius:8px;font-size:10px;font-weight:700">${nv.nivel}</span></td>
            <td class="num" data-label="Puntos"><strong>${c.puntos||0}</strong></td>
            <td class="num" data-label="Citas">${citasCli.length}</td>
            <td class="num" data-label="Total">$${totalGastado.toFixed(2)}</td>
            <td data-label="Acciones" style="text-align:center;white-space:nowrap">
                <button class="btn btn-warning btn-sm" onclick="verHistorialPuntos(${c.id})" title="Puntos">🎁</button>
                ${PERMISOS.editar?`
                    <button class="btn btn-success btn-sm" onclick="setClientePass(${c.id})" title="Contraseña">🔑</button>
                    <button class="btn btn-primary btn-sm" onclick="editarCliente(${c.id})">✏️</button>
                    <button class="btn btn-danger btn-sm" onclick="eliminarCliente(${c.id})">🗑</button>
                `:''}
            </td>
        </tr>`;
    }).join('') || '<tr><td colspan="7" class="empty">Sin clientes</td></tr>';
}
function renderKPIs(){
    const completadas = DATA.filter(c => c.estado === 'COMPLETADA');
    const ingresos = completadas.reduce((s,c) => s + (c.total||0), 0);
    const kpis = [
        {lbl:'Citas totales', val: DATA.length, cls:''},
        {lbl:'📅 Hoy', val: DATA.filter(c => c.fecha === hoyISO()).length, cls:'blue'},
        {lbl:'⏳ Pendientes', val: DATA.filter(c => c.estado === 'PENDIENTE').length, cls:'orange'},
        {lbl:'💅 Completadas', val: completadas.length, cls:'green'},
        {lbl:'💰 Ingresos', val: '$' + ingresos.toFixed(2), cls:'pink'},
        {lbl:'👤 Clientes', val: CLIENTES.length, cls:''},
        {lbl:'📦 Productos', val: PRODUCTOS.length, cls:'teal'},
        {lbl:'⚠️ Bajo stock', val: PRODUCTOS.filter(p=>p.bajoStock).length, cls:'red'},
    ];
    document.getElementById('kpis').innerHTML = kpis.map(k => `<div class="kpi ${k.cls}"><span class="val">${k.val}</span><span class="lbl">${k.lbl}</span></div>`).join('');
}
function renderCharts(){
    const hoy = new Date(); hoy.setHours(0,0,0,0);
    const map = {};
    for (let i=29;i>=0;i--) {
        const d = new Date(hoy); d.setDate(d.getDate() - i);
        map[d.toISOString().split('T')[0]] = 0;
    }
    DATA.filter(c => c.estado === 'COMPLETADA' && map[c.fecha] !== undefined)
        .forEach(c => { map[c.fecha] += (c.total || 0); });
    const labels = Object.keys(map).sort();
    if (charts.ingresos) charts.ingresos.destroy();
    charts.ingresos = new Chart(document.getElementById('chartIngresos'), {
        type: 'line',
        data: { labels: labels.map(l => l.slice(5)),
            datasets: [{ label:'Ingresos ($)', data: labels.map(l => map[l]),
                borderColor:'#7c3aed', backgroundColor:'rgba(124,58,237,.15)',
                tension:.3, fill:true }] },
        options: { responsive:true, maintainAspectRatio:false, plugins:{ legend:{ display:false } },
            scales:{ y:{ beginAtZero:true } } }
    });
    const porServ = {};
    DATA.forEach(c => { porServ[c.servicioNombre] = (porServ[c.servicioNombre]||0) + 1; });
    const topServ = Object.entries(porServ).sort((a,b) => b[1]-a[1]).slice(0, 8);
    if (charts.servicios) charts.servicios.destroy();
    charts.servicios = new Chart(document.getElementById('chartServicios'), {
        type: 'doughnut',
        data: { labels: topServ.map(x => x[0]),
            datasets: [{ data: topServ.map(x => x[1]),
                backgroundColor: ['#7c3aed','#ec4899','#8b5cf6','#f59e0b','#10b981','#3b82f6','#ef4444','#14b8a6'] }] },
        options: { responsive:true, maintainAspectRatio:false,
            plugins:{ legend:{ position:'right', labels:{ boxWidth:12, font:{ size:10 } } } } }
    });
}
function renderTodo(){
    renderCitas(); renderClientes(); renderKPIs(); renderCharts(); renderAgenda(); renderServicios(); renderProductos();
    document.getElementById('statCitas').textContent = DATA.length + ' citas';
    document.getElementById('statClientes').textContent = CLIENTES.length + ' clientes';
    document.getElementById('statHoy').textContent = DATA.filter(c => c.fecha === hoyISO()).length + ' hoy';
    const ingresos = DATA.filter(c => c.estado === 'COMPLETADA').reduce((s,c) => s + (c.total||0), 0);
    document.getElementById('statIngresos').textContent = '$' + ingresos.toFixed(2);
}

/* ── EVENTOS ── */
document.getElementById('cHoraInicio')?.addEventListener('change', actualizarDuracionFormulario);
document.getElementById('cHoraFin')?.addEventListener('change', actualizarDuracionFormulario);
document.getElementById('cClienteNombre')?.addEventListener('blur', autocompletarCliente);
document.getElementById('searchDetalle')?.addEventListener('input', e => {
    const f = e.target.value.toLowerCase();
    document.querySelectorAll('#tbodyCitas tr').forEach(tr => {
        tr.style.display = tr.textContent.toLowerCase().includes(f) ? '' : 'none';
    });
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        if (document.getElementById('modalCliente').classList.contains('show')) return cerrarModalCliente();
        if (document.getElementById('modalServicio').classList.contains('show')) return cerrarModalServicio();
        if (document.getElementById('modalProducto').classList.contains('show')) return cerrarModalProducto();
        cerrarModal();
    }
});

document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('fecha-hoy').textContent = '📅 ' + new Date().toLocaleDateString('es-VE');
    document.getElementById('year').textContent = new Date().getFullYear();
    document.getElementById('agendaFecha').value = hoyISO();
    if (document.getElementById('cFecha')) document.getElementById('cFecha').value = hoyISO();
    if (document.getElementById('cHoraInicio')) document.getElementById('cHoraInicio').value = horaActual();
    if (document.getElementById('cajaFecha')) document.getElementById('cajaFecha').value = hoyISO();
    actualizarHeaderUsuario();
    poblarDatalists();
    poblarServiciosSelect();
    poblarSelectProductos();
    renderTodo();
    renderCajaDia();
});
</script>
</body>
</html>