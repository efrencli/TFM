<?php
require_once '../config/db.php';
require_once '../includes/functions.php';

$input = json_decode(file_get_contents('php://input'), true);
$action = $input['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'login':
        $username = cleanInput($input['username'] ?? '');
        $password = $input['password'] ?? '';
        $remember = $input['remember'] ?? false;

        $stmt = $pdo->prepare("SELECT u.id, u.name, u.username, u.password, u.role, u.status, u.avatar, u.dni, c.name as center_name, a.name as area_name 
                               FROM users u 
                               LEFT JOIN centers c ON u.center_id = c.id 
                               LEFT JOIN areas a ON u.area_id = a.id 
                               WHERE u.username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['status'] !== 'ACTIVE') {
                sendResponse('error', 'Usuario inactivo');
            }

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['avatar'] = $user['avatar'];
            $_SESSION['dni'] = $user['dni'];
            $_SESSION['center_name'] = $user['center_name'];
            $_SESSION['area_name'] = $user['area_name'];

            $token = null;
            if ($remember) {
                $token = generateSecureToken(32);
                $stmt = $pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?");
                $stmt->execute([$token, $user['id']]);
            }

            $_SESSION['csrf_token'] = generateSecureToken(32);

            logAction($pdo, $user['id'], 'Inicio de sesión');

            sendResponse('success', 'Bienvenido', [
                'id' => $user['id'],
                'name' => $user['name'],
                'role' => $user['role'],
                'avatar' => $user['avatar'],
                'dni' => $user['dni'],
                'center_name' => $user['center_name'],
                'area_name' => $user['area_name'],
                'token' => $token,
                'csrf_token' => $_SESSION['csrf_token']
            ]);
        } else {
            sendResponse('error', 'Usuario o contraseña incorrectos');
        }
        break;

    case 'logout':
        if (isset($_SESSION['user_id'])) {
            logAction($pdo, $_SESSION['user_id'], 'Cierre de sesión');
        }
        session_destroy();
        sendResponse('success', 'Sesión cerrada');
        break;

    case 'check':
        $token = $input['token'] ?? null;
        if (checkAuth()) {
            $stmt = $pdo->prepare("SELECT u.id, u.name, u.role, u.status, u.avatar, u.dni, c.name as center_name, a.name as area_name 
                                   FROM users u 
                                   LEFT JOIN centers c ON u.center_id = c.id 
                                   LEFT JOIN areas a ON u.area_id = a.id 
                                   WHERE u.id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch();
            if ($user && $user['status'] === 'ACTIVE') {
                $_SESSION['name'] = $user['name'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['avatar'] = $user['avatar'];
                $_SESSION['dni'] = $user['dni'];
                $_SESSION['center_name'] = $user['center_name'];
                $_SESSION['area_name'] = $user['area_name'];
                
                $_SESSION['csrf_token'] = $_SESSION['csrf_token'] ?? generateSecureToken(32);

                sendResponse('success', 'Sesión activa', [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'role' => $user['role'],
                    'avatar' => $user['avatar'],
                    'dni' => $user['dni'],
                    'center_name' => $user['center_name'],
                    'area_name' => $user['area_name'],
                    'csrf_token' => $_SESSION['csrf_token']
                ]);
            } else {
                session_destroy();
                sendResponse('error', 'Unauthorized');
            }
        } else if ($token) {
            $stmt = $pdo->prepare("SELECT u.id, u.name, u.role, u.status, u.avatar, u.dni, c.name as center_name, a.name as area_name 
                                   FROM users u 
                                   LEFT JOIN centers c ON u.center_id = c.id 
                                   LEFT JOIN areas a ON u.area_id = a.id 
                                   WHERE u.remember_token = ? AND u.remember_token IS NOT NULL");
            $stmt->execute([$token]);
            $user = $stmt->fetch();

            if ($user && $user['status'] === 'ACTIVE') {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['name'] = $user['name'];
                $_SESSION['avatar'] = $user['avatar'];
                $_SESSION['dni'] = $user['dni'];
                $_SESSION['center_name'] = $user['center_name'];
                $_SESSION['area_name'] = $user['area_name'];
                
                $_SESSION['csrf_token'] = generateSecureToken(32);

                sendResponse('success', 'Sesión restaurada', [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'role' => $user['role'],
                    'avatar' => $user['avatar'],
                    'dni' => $user['dni'],
                    'center_name' => $user['center_name'],
                    'area_name' => $user['area_name'],
                    'csrf_token' => $_SESSION['csrf_token']
                ]);
            } else {
                sendResponse('error', 'Unauthorized');
            }
        } else {
            sendResponse('error', 'Unauthorized');
        }
        break;

    case 'get_notifications':
        if (!checkAuth()) {
            sendResponse('error', 'Unauthorized');
        }
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 20");
        $stmt->execute([$_SESSION['user_id']]);
        sendResponse('success', 'Notifications', $stmt->fetchAll());
        break;

    case 'mark_notifications_read':
        if (!checkAuth()) {
            sendResponse('error', 'Unauthorized');
        }
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        sendResponse('success', 'Notifications marked as read');
        break;

    case 'save_request':
        if (!checkAuth()) {
            sendResponse('error', 'Unauthorized');
        }
        $date = cleanInput($input['date'] ?? '');
        $start_time = cleanInput($input['start_time'] ?? '');
        $end_time = cleanInput($input['end_time'] ?? '');
        $type = cleanInput($input['type'] ?? '');
        $reason = cleanInput($input['reason'] ?? '');
        
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("INSERT INTO requests (user_id, date, start_time, end_time, type, reason) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $date, $start_time, $end_time, $type, $reason]);
            
            // Notificar a todos los Administradores y Managers
            $workerName = $_SESSION['name'];
            $msg = "Nueva solicitud de fichaje de: $workerName";
            
            $stmtWorker = $pdo->prepare("SELECT center_id, area_id FROM users WHERE id = ?");
            $stmtWorker->execute([$_SESSION['user_id']]);
            $workerInfo = $stmtWorker->fetch();

            $admins = $pdo->query("SELECT id, role, center_id, area_id FROM users WHERE role IN ('SUPER_MANAGER', 'MANAGER') AND status = 'ACTIVE'")->fetchAll();
            foreach ($admins as $admin) {
                $shouldNotify = false;
                if ($admin['role'] === 'SUPER_MANAGER') {
                    $shouldNotify = true;
                } else if ($admin['role'] === 'MANAGER') {
                    $match = true;
                    if ($admin['center_id'] && intval($admin['center_id']) !== intval($workerInfo['center_id'])) {
                        $match = false;
                    }
                    if ($admin['area_id'] && intval($admin['area_id']) !== intval($workerInfo['area_id'])) {
                        $match = false;
                    }
                    if ($match) {
                        $shouldNotify = true;
                    }
                }
                
                if ($shouldNotify) {
                    $notif = $pdo->prepare("INSERT INTO notifications (user_id, message, type) VALUES (?, ?, 'WARNING')");
                    $notif->execute([$admin['id'], $msg]);
                }
            }

            $pdo->commit();
            ob_clean();
            sendResponse('success', 'Solicitud enviada correctamente', [
                'admins_found' => count($admins),
                'worker_name' => $workerName
            ]);
        } catch (Exception $e) {
            $pdo->rollBack();
            sendResponse('error', 'Error al guardar: ' . $e->getMessage());
        }
        break;

    case 'request_password':
        $name = cleanInput($input['name'] ?? '');
        if (empty($name)) {
            sendResponse('error', 'El nombre es obligatorio');
        }

        $stmt = $pdo->prepare("INSERT INTO password_requests (worker_name) VALUES (?)");
        $stmt->execute([$name]);

        sendResponse('success', 'Solicitud enviada. Por favor, contacta con tu responsable para recibir tu nueva clave.');
        break;

    case 'webauthn_register_options':
        if (!checkAuth()) {
            sendResponse('error', 'Unauthorized');
        }
        require_once '../includes/webauthn_helper.php';
        
        $userId = $_SESSION['user_id'];
        $stmt = $pdo->prepare("SELECT id, name, username FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        
        if (!$user) {
            sendResponse('error', 'Usuario no encontrado');
        }
        
        $challenge = webauthn_create_challenge();
        
        sendResponse('success', 'Register options', [
            'challenge' => $challenge,
            'rp' => [
                'name' => 'Control de Horas (Trasiego)',
                'id' => $_SERVER['HTTP_HOST']
            ],
            'user' => [
                'id' => webauthn_base64url_encode((string)$userId),
                'name' => $user['username'],
                'displayName' => $user['name']
            ],
            'pubKeyCredParams' => [
                ['type' => 'public-key', 'alg' => -7], // ES256
                ['type' => 'public-key', 'alg' => -257] // RS256
            ],
            'timeout' => 60000,
            'authenticatorSelection' => [
                'authenticatorAttachment' => 'platform', // Fuerza lector local (FaceID/TouchID/huella)
                'userVerification' => 'required'
            ]
        ]);
        break;

    case 'webauthn_register_verify':
        if (!checkAuth()) {
            sendResponse('error', 'Unauthorized');
        }
        require_once '../includes/webauthn_helper.php';
        
        $userId = $_SESSION['user_id'];
        $attestationObject = $input['attestationObject'] ?? '';
        $clientDataJSON = $input['clientDataJSON'] ?? '';
        
        $challenge = $_SESSION['webauthn_challenge'] ?? '';
        $origin = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
        
        if (!webauthn_verify_client_data($clientDataJSON, $challenge, $origin)) {
            sendResponse('error', 'El desafío de seguridad o el origen no coinciden.');
        }
        
        $parsed = webauthn_parse_attestation($attestationObject);
        if (!$parsed) {
            sendResponse('error', 'No se pudo verificar la firma o el algoritmo no es soportado.');
        }
        
        $credentialId = $parsed['credentialId'];
        $publicKey = $parsed['publicKey'];
        
        try {
            $stmt = $pdo->prepare("INSERT INTO user_credentials (id, user_id, public_key, sign_count) VALUES (?, ?, ?, 0)");
            $stmt->execute([$credentialId, $userId, $publicKey]);
            
            logAction($pdo, $userId, 'Registró dispositivo biométrico');
            sendResponse('success', 'Dispositivo biométrico registrado con éxito.');
        } catch (PDOException $e) {
            sendResponse('error', 'Este dispositivo ya está registrado o hubo un error.');
        }
        break;

    case 'webauthn_login_options':
        require_once '../includes/webauthn_helper.php';
        
        $username = cleanInput($input['username'] ?? '');
        $allowCredentials = [];
        
        if (!empty($username)) {
            $stmt = $pdo->prepare("
                SELECT uc.id 
                FROM user_credentials uc 
                JOIN users u ON uc.user_id = u.id 
                WHERE u.username = ? AND u.status = 'ACTIVE'
            ");
            $stmt->execute([$username]);
            $credentials = $stmt->fetchAll(PDO::FETCH_COLUMN);
            foreach ($credentials as $credId) {
                $allowCredentials[] = [
                    'type' => 'public-key',
                    'id' => $credId
                ];
            }
            if (empty($allowCredentials)) {
                sendResponse('error', 'El usuario no tiene registrada autenticación biométrica en este equipo.');
            }
        }
        
        $challenge = webauthn_create_challenge();
        
        sendResponse('success', 'Login options', [
            'challenge' => $challenge,
            'rpId' => $_SERVER['HTTP_HOST'],
            'allowCredentials' => $allowCredentials,
            'userVerification' => 'required',
            'timeout' => 60000
        ]);
        break;

    case 'webauthn_login_verify':
        require_once '../includes/webauthn_helper.php';
        
        $credentialId = $input['id'] ?? '';
        $clientDataJSON = $input['clientDataJSON'] ?? '';
        $authenticatorData = $input['authenticatorData'] ?? '';
        $signature = $input['signature'] ?? '';
        
        $stmt = $pdo->prepare("SELECT uc.*, u.name, u.username, u.role, u.status, u.avatar, u.dni, c.name as center_name, a.name as area_name 
                               FROM user_credentials uc 
                               JOIN users u ON uc.user_id = u.id 
                               LEFT JOIN centers c ON u.center_id = c.id 
                               LEFT JOIN areas a ON u.area_id = a.id 
                               WHERE uc.id = ?");
        $stmt->execute([$credentialId]);
        $cred = $stmt->fetch();
        
        if (!$cred || $cred['status'] !== 'ACTIVE') {
            sendResponse('error', 'Dispositivo biométrico o usuario no activo.');
        }
        
        $challenge = $_SESSION['webauthn_challenge'] ?? '';
        $origin = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
        
        if (!webauthn_verify_client_data($clientDataJSON, $challenge, $origin)) {
            sendResponse('error', 'Desafío de seguridad inválido o caducado.');
        }
        
        $verified = webauthn_verify_signature($clientDataJSON, $authenticatorData, $signature, $cred['public_key']);
        if (!$verified) {
            sendResponse('error', 'Firma biométrica inválida.');
        }
        
        $_SESSION['user_id'] = $cred['user_id'];
        $_SESSION['role'] = $cred['role'];
        $_SESSION['name'] = $cred['name'];
        $_SESSION['avatar'] = $cred['avatar'];
        $_SESSION['dni'] = $cred['dni'];
        $_SESSION['center_name'] = $cred['center_name'];
        $_SESSION['area_name'] = $cred['area_name'];
        
        $_SESSION['csrf_token'] = generateSecureToken(32);

        logAction($pdo, $cred['user_id'], 'Inicio de sesión biométrico');
        
        sendResponse('success', 'Bienvenido', [
            'id' => $cred['user_id'],
            'name' => $cred['name'],
            'role' => $cred['role'],
            'avatar' => $cred['avatar'],
            'dni' => $cred['dni'],
            'center_name' => $cred['center_name'],
            'area_name' => $cred['area_name'],
            'token' => null,
            'csrf_token' => $_SESSION['csrf_token']
        ]);
        break;

    default:
        sendResponse('error', 'Acción no válida');
}
?>
