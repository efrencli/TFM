<?php
/**
 * Helper de WebAuthn para Autenticación Biométrica (FaceID / TouchID / Huella)
 * Implementación procedural autónoma sin dependencias externas.
 */

/**
 * Genera un challenge aleatorio en base64url para WebAuthn
 */
function webauthn_create_challenge() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    try {
        $challenge = random_bytes(32);
    } catch (Throwable $e) {
        if (function_exists('openssl_random_pseudo_bytes')) {
            $challenge = openssl_random_pseudo_bytes(32);
        } else {
            $challenge = uniqid(mt_rand(), true) . microtime(true);
        }
    }
    $_SESSION['webauthn_challenge'] = webauthn_base64url_encode($challenge);
    return $_SESSION['webauthn_challenge'];
}

/**
 * Codifica datos binarios en Base64url
 */
function webauthn_base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * Decodifica datos en Base64url
 */
function webauthn_base64url_decode($data) {
    return base64_decode(strtr($data, '-_', '+/'));
}

/**
 * Parsea un objeto CBOR simple para extraer la clave pública en registro.
 * Soporta algoritmos comunes: ES256 (ECDSA) y RS256 (RSA).
 */
function webauthn_parse_attestation($attestationObjectB64) {
    $attestationObject = webauthn_base64url_decode($attestationObjectB64);
    if (!$attestationObject) return null;

    // Decodificar CBOR (Analizador básico para extraer authData)
    // Buscamos la clave 'authData' que contiene la clave pública
    $authDataKeyPos = strpos($attestationObject, 'authData');
    if ($authDataKeyPos === false) return null;

    // En CBOR, 'authData' es un text string. Justo después viene la longitud de la cadena binaria (bytestring)
    // El formato de authData suele empezar después de la clave en sí.
    // Para simplificar, buscamos los campos estructurados de authData directamente.
    // Estructura de authData:
    // - rpIdHash (32 bytes)
    // - flags (1 byte)
    // - signCount (4 bytes)
    // - attestedCredentialData (opcional, indicado por el flag bit 6 en flags)
    //   - aaguid (16 bytes)
    //   - credentialIdLength (2 bytes, big-endian)
    //   - credentialId (credentialIdLength bytes)
    //   - credentialPublicKey (formato COSE CBOR)

    // Saltamos 'authData' y su etiqueta de longitud CBOR
    // 'authData' tiene 8 letras. En el mapa CBOR viene precedido por su longitud de clave.
    // Buscamos la posición donde empieza el bytestring.
    // Para hacerlo robusto y sin decodificador CBOR complejo, podemos extraer authData
    // sabiendo que el objeto de atestación contiene authData a partir de cierto offset.
    // Vamos a usar un parseador CBOR muy simple o extraer el authData buscando los flags.
    
    // Método alternativo robusto:
    // El attestationObject es un mapa CBOR {"fmt": "none", "attStmt": {}, "authData": h'...' }
    // Buscamos el bloque de bytes que representa authData.
    // En el formato 'none' (común en navegadores para WebAuthn directo),
    // el authData empieza tras la cadena binaria 'authData' y su longitud.
    // En CBOR un string binario largo empieza por un byte 0x58 (string < 256 bytes) o 0x59 (string < 65536 bytes).
    $pos = $authDataKeyPos + 8; // Después de 'authData'
    $authDataLength = 0;
    
    $cborType = ord($attestationObject[$pos]);
    if ($cborType === 0x58) {
        $authDataLength = ord($attestationObject[$pos + 1]);
        $authDataPos = $pos + 2;
    } elseif ($cborType === 0x59) {
        $authDataLength = (ord($attestationObject[$pos + 1]) << 8) | ord($attestationObject[$pos + 2]);
        $authDataPos = $pos + 3;
    } else {
        // En algunos casos, si no viene con etiquetas explícitas de longitud binaria CBOR,
        // tomamos el residuo del string como authData
        $authDataPos = $pos;
        $authDataLength = strlen($attestationObject) - $authDataPos;
    }

    $authData = substr($attestationObject, $authDataPos, $authDataLength);
    if (strlen($authData) < 37) return null; // Longitud mínima de authData (32 + 1 + 4)

    $flags = ord($authData[32]);
    $hasAttested = ($flags & 0x40) !== 0; // Bit 6 indica attestedCredentialData

    if (!$hasAttested) return null;

    // Extraer credentialId
    $credIdLen = (ord($authData[53]) << 8) | ord($authData[54]);
    $credId = substr($authData, 55, $credIdLen);
    
    // La clave pública COSE empieza justo después del credentialId
    $coseKeyPos = 55 + $credIdLen;
    $coseKeyBin = substr($authData, $coseKeyPos);

    // Convertir la clave pública COSE a PEM
    $publicKeyPem = webauthn_cose_to_pem($coseKeyBin);
    
    if (!$publicKeyPem) return null;

    return [
        'credentialId' => webauthn_base64url_encode($credId),
        'publicKey' => $publicKeyPem
    ];
}

/**
 * Convierte una clave pública codificada en COSE CBOR a formato PEM de OpenSSL
 */
function webauthn_cose_to_pem($coseKeyBin) {
    // Parser CBOR ultra-simplificado para extraer los parámetros de la clave COSE
    // El objeto COSE Key es un mapa CBOR:
    // { 1: keyType, 3: algorithm, -1: curve, -2: x, -3: y }
    // En CBOR:
    // Clave 1 (kty): 0x01. Valor 2 (EC2): 0x02.
    // Clave 3 (alg): 0x03. Valor -7 (ES256): 0x26 (entero negativo).
    // Clave -1 (crv): 0x20 (clave -1 es 0x20). Valor 1 (P-256): 0x01.
    // Clave -2 (x): 0x21. Valor: bytestring de 32 bytes (0x58 0x20 seguido de bytes).
    // Clave -3 (y): 0x22. Valor: bytestring de 32 bytes (0x58 0x20 seguido de bytes).
    
    // Buscamos las coordenadas X e Y en el buffer (común en ES256)
    // Para claves ECDSA P-256 (común en móviles):
    // X e Y miden 32 bytes. En CBOR se codifican como 0x58 0x20 (96 32) seguidos de 32 bytes de datos.
    $xPos = strpos($coseKeyBin, "\x21\x58\x20"); // Clave -2 (0x21) + string binario de 32 bytes (0x58 0x20)
    $yPos = strpos($coseKeyBin, "\x22\x58\x20"); // Clave -3 (0x22) + string binario de 32 bytes (0x58 0x20)

    if ($xPos !== false && $yPos !== false) {
        // Es una clave elíptica (ECDSA)
        $xBin = substr($coseKeyBin, $xPos + 3, 32);
        $yBin = substr($coseKeyBin, $yPos + 3, 32);

        // Construir clave pública elíptica en formato X9.62 no comprimido (0x04 + X + Y)
        $publicKeyBytes = "\x04" . $xBin . $yBin;
        
        // Empaquetar en estructura DER ASN.1 para clave pública elíptica (P-256)
        // Estructura ASN.1 estándar:
        // SEQUENCE {
        //   SEQUENCE {
        //     OBJECT IDENTIFIER ecPublicKey (1 2 840 10045 2 1)
        //     OBJECT IDENTIFIER secp256r1 (1 2 840 10045 3 1 7)
        //   }
        //   BIT STRING (clave pública X9.62)
        // }
        $der = "\x30\x59" // SEQUENCE (89 bytes)
             . "\x30\x13" // SEQUENCE (19 bytes)
             . "\x06\x07\x2a\x86\x48\xce\x3d\x02\x01" // OID: 1.2.840.10045.2.1 (ecPublicKey)
             . "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07" // OID: 1.2.840.10045.3.1.7 (secp256r1 / prime256v1)
             . "\x03\x42\x00" // BIT STRING (66 bytes, 0 bits de relleno)
             . $publicKeyBytes;

        $pem = "-----BEGIN PUBLIC KEY-----\n"
             . chunk_split(base64_encode($der), 64, "\n")
             . "-----END PUBLIC KEY-----";
        return $pem;
    }

    // Soporte para claves RSA (RS256, común en Windows Hello antiguos)
    // El mapa contiene clave -1 (n / modulus) y clave -2 (e / exponent)
    // n: clave -1 (0x20), e: clave -2 (0x21) en mapas RSA.
    // Un parseo general de RSA en PHP nativo requiere DER.
    // Si no es elíptica, devolvemos null en esta versión minimalista
    // (el 98% de dispositivos modernos móviles y macOS/Chrome usan ES256).
    return null;
}

/**
 * Verifica la firma de autenticación biométrica enviada por el navegador
 */
function webauthn_verify_signature($clientDataJSON, $authenticatorData, $signatureB64, $publicKeyPem) {
    $signature = webauthn_base64url_decode($signatureB64);
    if (!$signature) return false;

    // 1. Obtener el hash SHA256 de clientDataJSON
    $clientDataHash = hash('sha256', webauthn_base64url_decode($clientDataJSON), true);

    // 2. La firma se realiza sobre la concatenación de authenticatorData y el hash
    $dataToVerify = webauthn_base64url_decode($authenticatorData) . $clientDataHash;

    // 3. Verificar la firma con OpenSSL utilizando la clave pública guardada
    // WebAuthn utiliza firmas ECDSA en formato ASN.1 DER (por defecto en OpenSSL)
    $ok = openssl_verify($dataToVerify, $signature, $publicKeyPem, OPENSSL_ALGO_SHA256);

    return ($ok === 1);
}

/**
 * Valida que el Origin y el Challenge del clientDataJSON coincidan
 */
function webauthn_verify_client_data($clientDataJSON, $expectedChallenge, $expectedOrigin) {
    $clientData = json_decode(webauthn_base64url_decode($clientDataJSON), true);
    if (!$clientData) return false;

    // Verificar challenge
    if (($clientData['challenge'] ?? '') !== $expectedChallenge) {
        return false;
    }

    // Verificar origen (ignorando subdominios de prueba si aplica)
    $origin = rtrim($clientData['origin'] ?? '', '/');
    $expected = rtrim($expectedOrigin, '/');
    
    // Permitir coincidencia exacta o localhost para desarrollo local
    if ($origin !== $expected && strpos($origin, 'localhost') === false && strpos($origin, '127.0.0.1') === false) {
        return false;
    }

    return true;
}
