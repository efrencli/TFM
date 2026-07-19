<?php require_once 'includes/functions.php'; ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Control de Horas | Asistencia</title>
    <link rel="stylesheet" href="assets/css/style.css?v=20260719c">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#2d3436">
    <link rel="apple-touch-icon" href="assets/img/icon-192.png">
</head>
<body>

    <nav class="top-nav">
        <a href="#" onclick="App.navigate('home')" style="display:flex; align-items:center; gap:10px; text-decoration:none;">
            <img src="assets/img/logo.png" alt="Logo" style="width:30px; height:30px; border-radius:8px; object-fit:cover;">
            <span class="logo" style="color:var(--primary); font-weight:800; font-size:1.1rem;">Control de Horas</span>
        </a>
        <div style="display:flex; align-items:center; gap:15px;">
            <div id="connection-status" style="display:flex; align-items:center; gap:5px; font-size:0.7rem; color:var(--text-light);">
                <span id="status-dot" style="width:8px; height:8px; background:#00b894; border-radius:50%"></span>
                <span id="status-text">ONLINE</span>
            </div>
            
            <button id="notifications-btn" onclick="App.navigate('notifications')" style="display:none; background:none; border:none; color:var(--text-light); cursor:pointer; padding:5px; position:relative;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                <span id="notif-badge" style="display:none; position:absolute; top:2px; right:2px; width:8px; height:8px; background:var(--danger); border-radius:50%; border:2px solid var(--nav-bg);"></span>
            </button>

            <button id="theme-toggle-btn" onclick="App.toggleTheme()" style="background:none; border:none; color:var(--text-light); cursor:pointer; padding:5px; display:flex;">
                <svg id="theme-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.07" x2="5.64" y2="17.66"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>
            </button>
            <button id="global-logout-btn" onclick="App.handleLogout()" style="display:none; background:none; border:none; color:var(--text-light); cursor:pointer; padding:5px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
            </button>
        </div>
    </nav>

    <div id="app" class="container">
        <!-- El contenido se cargará dinámicamente mediante app.js -->
        <div id="loader" style="display: flex; justify-content: center; align-items: center; height: 100vh;">
            <div class="card">Cargando Control de Horas...</div>
        </div>
    </div>

    <!-- Navegación Inferior (Solo visible si está logueado) -->
    <nav id="bottom-nav" class="navbar" style="display: none;">
        <div class="sidebar-brand-container" style="display: none;">
            <span class="sidebar-logo-t">T</span>
            <span class="sidebar-brand-name">Trasiego</span>
        </div>
        <a href="#" class="nav-item active" data-page="home">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
            <span>Inicio</span>
        </a>
        <a href="#" class="nav-item" data-page="history">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
            <span>Historial</span>
        </a>
        <a href="#" class="nav-item" data-page="requests">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
            <span>Solicitudes</span>
        </a>
        <a href="#" class="nav-item" data-page="absences">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
            <span>Vacaciones</span>
        </a>
        <a href="#" class="nav-item" id="nav-admin" data-page="admin">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
            <span>Panel</span>
        </a>

        <!-- Enlaces administrativos expandidos exclusivos para la barra lateral en Desktop -->
        <a href="#" class="nav-item admin-only-desktop" data-page="admin_workers">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
            <span>Equipo</span>
        </a>
        <a href="#" class="nav-item admin-only-desktop" data-page="admin_clocks">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            <span>Fichajes</span>
        </a>
        <a href="#" class="nav-item admin-only-desktop" data-page="admin_incidents">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
            <span>Incidencias</span>
        </a>
        <a href="#" class="nav-item admin-only-desktop" data-page="admin_requests">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
            <span>Peticiones</span>
        </a>
        <a href="#" class="nav-item admin-only-desktop" data-page="admin_absences">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
            <span>Vacaciones</span>
        </a>
        <a href="#" class="nav-item admin-only-desktop" data-page="admin_reports">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
            <span>Informes</span>
        </a>
        <a href="#" class="nav-item admin-only-desktop" data-page="admin_map">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2a8 8 0 0 0-8 8c0 5.25 8 12 8 12s8-6.75 8-12a8 8 0 0 0-8-8z"></path><circle cx="12" cy="10" r="3"></circle></svg>
            <span>Mapa GPS</span>
        </a>
        <a href="#" class="nav-item admin-only-desktop" data-page="admin_ai">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9.813 15.904L9 21L8.188 15.904L3 15L8.188 14.096L9 9L9.813 14.096L15 15L9.813 15.904Z"></path><path d="M19 7l-.8 2.2-.2.8.2.8.8.2 2.2.8-2.2.8-.2.8.2.8.8.2 2.2.8-2.2.8-.2.8.2.8.8.2 2.2.8"></path></svg>
            <span>Análisis IA</span>
        </a>
        <a href="#" class="nav-item super-admin-only-desktop" data-page="admin_centers">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path></svg>
            <span>Centros</span>
        </a>
        <a href="#" class="nav-item super-admin-only-desktop" data-page="admin_areas">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path></svg>
            <span>Áreas</span>
        </a>
        <a href="#" class="nav-item super-admin-only-desktop" data-page="admin_backups">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
            <span>Backups</span>
        </a>
        <a href="#" class="nav-item super-admin-only-desktop" data-page="admin_logs">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
            <span>Logs</span>
        </a>
    </nav>

    <!-- Definición de gradientes SVG ocultos para uso en la interfaz -->
    <svg style="width:0; height:0; position:absolute;" aria-hidden="true" focusable="false">
        <defs>
            <linearGradient id="blue-purple-gradient" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#00d2ff" stop-opacity="0.9"/>
                <stop offset="100%" stop-color="#bd00ff" stop-opacity="0.9"/>
            </linearGradient>
            <linearGradient id="cyan-green-gradient" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#00d2ff" stop-opacity="0.9"/>
                <stop offset="100%" stop-color="#00e676" stop-opacity="0.9"/>
            </linearGradient>
        </defs>
    </svg>

    <!-- Librerías para Informes -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>

    <script src="assets/js/api.js?v=20260719c"></script>
    <script src="assets/js/app.js?v=20260719c"></script>
    <script src="assets/js/sw-register.js"></script>
</body>
</html>
