<?php
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_path', '/');
    if (isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on' || $_SERVER['HTTPS'] === 1 || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https'))) {
        ini_set('session.cookie_secure', 1);
    }
    // SameSite support
    if (PHP_VERSION_ID >= 70300) {
        ini_set('session.cookie_samesite', 'Lax');
    }
    session_start();
}

/**
 * Valida el token CSRF para peticiones modificadoras de estado (POST, PUT, DELETE, etc.)
 */
function validateCsrf() {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        return;
    }
    
    $headers = function_exists('apache_request_headers') ? apache_request_headers() : [];
    $token = null;
    foreach (['X-CSRF-Token', 'x-csrf-token', 'X-Csrf-Token'] as $key) {
        if (isset($headers[$key])) {
            $token = $headers[$key];
            break;
        }
    }
    if (!$token) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    }
    
    if (!$token || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        header('HTTP/1.1 403 Forbidden');
        $errorMsg = 'Acceso denegado: Token CSRF inválido o ausente.';
        $errorMsg .= ' [DEBUG: Sent=' . ($token ? substr($token, 0, 8) . '...' : 'none') . 
                     ' | Session=' . (isset($_SESSION['csrf_token']) ? substr($_SESSION['csrf_token'], 0, 8) . '...' : 'none') . 
                     ' | PHPSESSID=' . ($_COOKIE['PHPSESSID'] ?? 'none') . ']';
        sendResponse('error', $errorMsg);
    }
}

/**
 * Envía una respuesta JSON y termina la ejecución
 */
function sendResponse($status, $message, $data = null) {
    header('Content-Type: application/json');
    echo json_encode([
        'status' => $status,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

/**
 * Verifica si el usuario está logueado
 */
function checkAuth() {
    if (!isset($_SESSION['user_id'])) {
        return false;
    }
    return true;
}

/**
 * Verifica si el usuario tiene un rol específico
 */
function hasRole($roles) {
    if (!checkAuth()) return false;
    if (is_array($roles)) {
        return in_array($_SESSION['role'], $roles);
    }
    return $_SESSION['role'] === $roles;
}

/**
 * Registra una acción en el log
 */
function logAction($pdo, $userId, $action) {
    $stmt = $pdo->prepare("INSERT INTO logs (user_id, action) VALUES (?, ?)");
    $stmt->execute([$userId, $action]);
}

/**
 * Limpia entradas de texto
 */
function cleanInput($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

/**
 * Calcula la distancia en metros entre dos puntos geográficos (Fórmula de Haversine)
 */
function calculateDistance($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371000; // Radio de la Tierra en metros

    $latFrom = deg2rad($lat1);
    $lonFrom = deg2rad($lon1);
    $latTo = deg2rad($lat2);
    $lonTo = deg2rad($lon2);

    $latDelta = $latTo - $latFrom;
    $lonDelta = $lonTo - $lonFrom;

    $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
        cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)));
    
    return $angle * $earthRadius;
}

/**
 * Genera un token aleatorio seguro de forma compatible y tolerante a fallos de entropía
 */
function generateSecureToken($length = 32) {
    try {
        return bin2hex(random_bytes($length));
    } catch (Throwable $e) {
        if (function_exists('openssl_random_pseudo_bytes')) {
            return bin2hex(openssl_random_pseudo_bytes($length));
        }
        return md5(uniqid(mt_rand(), true) . microtime(true));
    }
}

