<?php
/**
 * SCRIPT DE PARCHE AUTOMÁTICO - TRASIEGO
 * Aplica los cambios del menú de superadministrador directamente en el servidor.
 * ELIMINAR ESTE ARCHIVO DESPUÉS DE EJECUTARLO.
 */

$errors = [];
$success = [];

// =============================================
// PARCHE 1: app/assets/js/app.js
// =============================================
$appJsPath = __DIR__ . '/assets/js/app.js';
if (file_exists($appJsPath)) {
    $content = file_get_contents($appJsPath);

    // Parche showApp(): añadir is-super-admin si solo tiene MANAGER
    if (strpos($content, "this.user.role === 'SUPER_MANAGER'") !== false && strpos($content, "is-super-admin") !== false) {
        $success[] = "app.js [showApp]: Ya tiene el parche de is-super-admin. OK.";
    } else {
        // Variante 1: solo MANAGER
        $old1 = "const isAdmin = this.user.role === 'MANAGER';\n        document.body.classList.toggle('is-admin', isAdmin);";
        $new1 = "const isAdmin = this.user.role === 'MANAGER' || this.user.role === 'SUPER_MANAGER';\n        document.body.classList.toggle('is-admin', isAdmin);\n        const isSuperAdmin = this.user.role === 'SUPER_MANAGER';\n        document.body.classList.toggle('is-super-admin', isSuperAdmin);";
        if (strpos($content, $old1) !== false) {
            $content = str_replace($old1, $new1, $content);
            $success[] = "app.js [showApp]: Parche v1 aplicado.";
        } else {
            // Variante 2: MANAGER || SUPER_MANAGER pero sin is-super-admin toggle
            $old2 = "const isAdmin = this.user.role === 'MANAGER' || this.user.role === 'SUPER_MANAGER';\n        document.body.classList.toggle('is-admin', isAdmin);\n\n        // Solicitar";
            if (strpos($content, "const isAdmin = this.user.role === 'MANAGER' || this.user.role === 'SUPER_MANAGER'") !== false) {
                // Insertar isSuperAdmin después del toggle de is-admin
                $content = preg_replace(
                    "/(document\.body\.classList\.toggle\('is-admin', isAdmin\);)(\s*\n\s*\/\/ Solicitar)/",
                    "$1\n        const isSuperAdmin = this.user.role === 'SUPER_MANAGER';\n        document.body.classList.toggle('is-super-admin', isSuperAdmin);$2",
                    $content
                );
                $success[] = "app.js [showApp]: Parche v2 (is-super-admin toggle) aplicado.";
            } else {
                $errors[] = "app.js [showApp]: No se pudo localizar el punto exacto. Verificar manualmente.";
            }
        }
    }

    // Parche renderLogin(): limpiar is-super-admin
    if (strpos($content, "classList.remove('is-super-admin')") !== false) {
        $success[] = "app.js [renderLogin]: Ya limpia is-super-admin. OK.";
    } else {
        $old = "document.body.classList.remove('is-admin');";
        $new = "document.body.classList.remove('is-admin');\n        document.body.classList.remove('is-super-admin');";
        $pos = strpos($content, $old);
        if ($pos !== false) {
            $content = substr_replace($content, $new, $pos, strlen($old));
            $success[] = "app.js [renderLogin]: Parche de limpieza is-super-admin aplicado.";
        } else {
            $errors[] = "app.js [renderLogin]: No se encontró el punto de limpieza.";
        }
    }

    file_put_contents($appJsPath, $content);
} else {
    $errors[] = "app.js: No encontrado en $appJsPath";
}

// =============================================
// PARCHE 2: app/assets/css/style.css
// =============================================
$cssPath = __DIR__ . '/assets/css/style.css';
if (file_exists($cssPath)) {
    $content = file_get_contents($cssPath);
    $cssChanged = false;

    // 2a. Bloque de ocultar super-admin-only-desktop por defecto
    if (strpos($content, 'super-admin-only-desktop') === false) {
        // Buscar el bloque de ocultar elementos admin
        $patterns = [
            "#nav-admin,\n.admin-only-desktop {\n    display: none;\n}",
            "#nav-admin,\r\n.admin-only-desktop {\r\n    display: none;\r\n}",
        ];
        $replaced = false;
        foreach ($patterns as $pat) {
            if (strpos($content, $pat) !== false) {
                $content = str_replace($pat, "#nav-admin,\n.admin-only-desktop,\n.super-admin-only-desktop {\n    display: none;\n}", $content);
                $success[] = "style.css: super-admin-only-desktop añadido al bloque de ocultar.";
                $replaced = true;
                $cssChanged = true;
                break;
            }
        }
        if (!$replaced) {
            $content .= "\n.super-admin-only-desktop { display: none; }\n";
            $success[] = "style.css: Añadida regla de ocultar super-admin-only-desktop (fallback).";
            $cssChanged = true;
        }
    } else {
        $success[] = "style.css [hide rule]: Ya existe. OK.";
    }

    // 2b. #nav-admin visible para is-super-admin
    if (strpos($content, 'is-super-admin #nav-admin') === false) {
        $old = "body.is-admin #nav-admin {\n    display: flex;\n}";
        $new = "body.is-admin #nav-admin,\nbody.is-super-admin #nav-admin {\n    display: flex;\n}";
        if (strpos($content, $old) !== false) {
            $content = str_replace($old, $new, $content);
            $success[] = "style.css [#nav-admin]: Regla is-super-admin añadida.";
            $cssChanged = true;
        } else {
            $content .= "\nbody.is-super-admin #nav-admin { display: flex; }\n";
            $success[] = "style.css [#nav-admin]: Regla añadida al final (fallback).";
            $cssChanged = true;
        }
    } else {
        $success[] = "style.css [#nav-admin]: Ya existe. OK.";
    }

    // 2c. Reglas del @media desktop
    if (strpos($content, 'is-admin .admin-only-desktop') === false) {
        // Buscar el media query de 768px e inyectar
        if (preg_match('/@media \(min-width: 768px\) \{/', $content, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][1] + strlen($m[0][0]);
            $inject = "\n\n    /* Visibilidad menú por rol - Desktop */\n    body.is-admin .admin-only-desktop { display: flex; }\n    body.is-super-admin .super-admin-only-desktop { display: flex; }\n    body.is-admin .nav-item[data-page=\"requests\"],\n    body.is-admin .nav-item[data-page=\"absences\"],\n    body.is-admin .nav-item[data-page=\"history\"] { display: none !important; }\n    .mobile-only-admin-grid { display: none !important; }\n";
            $content = substr($content, 0, $pos) . $inject . substr($content, $pos);
            $success[] = "style.css [@media desktop]: Reglas de visibilidad admin inyectadas.";
            $cssChanged = true;
        } else {
            $content .= "\n@media (min-width: 768px) {\n    body.is-admin .admin-only-desktop { display: flex; }\n    body.is-super-admin .super-admin-only-desktop { display: flex; }\n    body.is-admin .nav-item[data-page=\"requests\"],\n    body.is-admin .nav-item[data-page=\"absences\"],\n    body.is-admin .nav-item[data-page=\"history\"] { display: none !important; }\n    .mobile-only-admin-grid { display: none !important; }\n}\n";
            $success[] = "style.css [@media desktop]: Bloque añadido al final (fallback).";
            $cssChanged = true;
        }
    } else {
        if (strpos($content, 'is-super-admin .super-admin-only-desktop') === false) {
            $old = "body.is-admin .admin-only-desktop {\n        display: flex;\n    }";
            $new = "body.is-admin .admin-only-desktop {\n        display: flex;\n    }\n\n    body.is-super-admin .super-admin-only-desktop {\n        display: flex;\n    }";
            if (strpos($content, $old) !== false) {
                $content = str_replace($old, $new, $content);
                $success[] = "style.css [super-admin-only-desktop show]: Regla desktop añadida.";
                $cssChanged = true;
            }
        } else {
            $success[] = "style.css [desktop rules]: Ya existen. OK.";
        }
    }

    if ($cssChanged) file_put_contents($cssPath, $content);
} else {
    $errors[] = "style.css: No encontrado en $cssPath";
}

// =============================================
// PARCHE 3: app/index.php - Añadir sidebar links
// =============================================
$indexPath = __DIR__ . '/index.php';
if (file_exists($indexPath)) {
    $content = file_get_contents($indexPath);

    if (strpos($content, 'super-admin-only-desktop') !== false) {
        $success[] = "index.php: Ya tiene los enlaces de superadmin. OK.";
    } else {
        $newLinks = '        <a href="#" class="nav-item super-admin-only-desktop" data-page="admin_centers">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path></svg>
            <span>Centros</span>
        </a>
        <a href="#" class="nav-item super-admin-only-desktop" data-page="admin_areas">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path></svg>
            <span>&Aacute;reas</span>
        </a>
        <a href="#" class="nav-item super-admin-only-desktop" data-page="admin_backups">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
            <span>Backups</span>
        </a>
        <a href="#" class="nav-item super-admin-only-desktop" data-page="admin_logs">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
            <span>Logs</span>
        </a>
    </nav>';

        // Reemplazar el último </nav> del sidebar
        $lastNavPos = strrpos($content, '    </nav>');
        if ($lastNavPos !== false) {
            $content = substr($content, 0, $lastNavPos) . $newLinks . substr($content, $lastNavPos + strlen('    </nav>'));
            $success[] = "index.php: Enlaces de superadmin añadidos al sidebar.";
        } else {
            $errors[] = "index.php: No se encontró el cierre </nav>.";
        }
        file_put_contents($indexPath, $content);
    }
} else {
    $errors[] = "index.php: No encontrado en $indexPath";
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Parche Superadmin</title>
    <style>
        body { font-family: monospace; background: #0d1117; color: #c9d1d9; padding: 40px; max-width: 800px; margin: auto; }
        h1 { color: #58a6ff; }
        .ok { color: #3fb950; margin: 5px 0; }
        .err { color: #f85149; margin: 5px 0; }
        .section { margin: 20px 0; padding: 20px; background: #161b22; border-radius: 8px; border: 1px solid #30363d; }
        .btn { display: inline-block; margin-top: 20px; padding: 12px 24px; background: #238636; color: white; border-radius: 6px; text-decoration: none; }
        .warn { color: #e3b341; }
    </style>
</head>
<body>
    <h1>🔧 Parche Menú Superadministrador</h1>
    <div class="section">
        <h2>Resultado:</h2>
        <?php foreach ($success as $m): ?><p class="ok">✔ <?= htmlspecialchars($m) ?></p><?php endforeach; ?>
        <?php foreach ($errors as $m): ?><p class="err">✘ <?= htmlspecialchars($m) ?></p><?php endforeach; ?>
    </div>
    <div class="section">
        <p class="warn">⚠️ <strong>IMPORTANTE:</strong> Elimina este archivo del servidor después de ejecutarlo.</p>
        <p>Cierra sesión y vuelve a entrar como <strong>superadmin</strong> para ver el menú corregido.</p>
    </div>
    <a class="btn" href="index.php">← Ir a la aplicación</a>
</body>
</html>
