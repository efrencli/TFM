document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    initSimulatedClock();
    initSimulator();
    initScrollAnimations();
});

/* ==========================================================================
   Gestión de Temas (Claro / Oscuro)
   ========================================================================== */
function initTheme() {
    const themeBtn = document.getElementById('theme-toggle');
    const themeIcon = themeBtn.querySelector('svg');
    
    const sunIcon = `<circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.07" x2="5.64" y2="17.66"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>`;
    const moonIcon = `<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>`;

    const currentTheme = localStorage.getItem('landing-theme') || 'dark';
    
    if (currentTheme === 'light') {
        document.body.classList.add('light-theme');
        themeIcon.innerHTML = moonIcon;
    } else {
        document.body.classList.remove('light-theme');
        themeIcon.innerHTML = sunIcon;
    }

    themeBtn.addEventListener('click', () => {
        document.body.classList.toggle('light-theme');
        const isLight = document.body.classList.contains('light-theme');
        if (isLight) {
            localStorage.setItem('landing-theme', 'light');
            themeIcon.innerHTML = moonIcon;
        } else {
            localStorage.setItem('landing-theme', 'dark');
            themeIcon.innerHTML = sunIcon;
        }
    });
}

/* ==========================================================================
   Reloj Simulado del Dispositivo Móvil
   ========================================================================== */
function initSimulatedClock() {
    const clockEl = document.getElementById('sim-phone-time');
    const dateEl = document.getElementById('sim-phone-date');
    
    const updateTime = () => {
        const now = new Date();
        const hrs = String(now.getHours()).padStart(2, '0');
        const mins = String(now.getMinutes()).padStart(2, '0');
        const secs = String(now.getSeconds()).padStart(2, '0');
        if (clockEl) clockEl.textContent = `${hrs}:${mins}:${secs}`;
    };
    
    const options = { weekday: 'long', day: 'numeric', month: 'short' };
    const dateStr = new Date().toLocaleDateString('es-ES', options);
    if (dateEl) {
        dateEl.textContent = dateStr.charAt(0).toUpperCase() + dateStr.slice(1);
    }
    
    updateTime();
    setInterval(updateTime, 1000);
}

/* ==========================================================================
   Simulador Interactivo de Fichaje con Cortesía Horaria
   ========================================================================== */
function initSimulator() {
    const clockBtn = document.getElementById('phone-clock-btn');
    const btnLabel = document.getElementById('phone-btn-label');
    const btnSub = document.getElementById('phone-btn-sub');
    const toast = document.getElementById('phone-toast');
    const toastIcon = toast.querySelector('.phone-toast-icon');
    const toastText = document.getElementById('phone-toast-text');
    
    const mandatorySelect = document.getElementById('sim-mandatory-time');
    const graceSelect = document.getElementById('sim-grace-minutes');
    const offsetSelect = document.getElementById('sim-clock-time');
    
    let isInside = false;

    if (!clockBtn) return;

    clockBtn.addEventListener('click', () => {
        if (!isInside) {
            // --- SIMULACIÓN DE ENTRADA ---
            const mandatoryTime = mandatorySelect.value;
            const graceMinutes = parseInt(graceSelect.value, 10);
            const offsetMinutes = parseInt(offsetSelect.value, 10); // relativo a la hora obligatoria

            const [mHrs, mMins] = mandatoryTime.split(':').map(Number);
            const mandatoryTotal = mHrs * 60 + mMins;
            const clockTotal = mandatoryTotal + offsetMinutes;

            const realHrs = String(Math.floor(clockTotal / 60) % 24).padStart(2, '0');
            const realMins = String(clockTotal % 60).padStart(2, '0');
            const realTimeStr = `${realHrs}:${realMins}`;

            let status, message;

            if (offsetMinutes < 0) {
                // --- TEMPRANO: se auto-ajusta a la hora obligatoria ---
                status = 'warning';
                message = `⏰ Entrada temprana a las ${realTimeStr}. Registro auto-ajustado a las ${mandatoryTime}. Sin incidencia generada.`;
            } else if (offsetMinutes === 0) {
                // --- PUNTUAL ---
                status = 'success';
                message = `✅ Entrada registrada correctamente a las ${mandatoryTime} en punto. ¡Puntual!`;
            } else if (offsetMinutes > 0 && offsetMinutes <= graceMinutes) {
                // --- DENTRO DE CORTESÍA: sin incidencia, se ajusta a hora obligatoria ---
                status = 'grace';
                message = `🕐 Fichaje tardío a las ${realTimeStr} dentro del margen de cortesía (${graceMinutes} min). Entrada ajustada a ${mandatoryTime}. Sin incidencia.`;
            } else {
                // --- FUERA DE CORTESÍA: se genera incidencia de retraso ---
                status = 'danger';
                const minsLate = offsetMinutes;
                message = `⚠️ ¡Retraso de ${minsLate} min! Fichaje registrado a las ${realTimeStr}. Incidencia generada. El responsable recibirá notificación.`;
            }

            isInside = true;
            clockBtn.classList.add('inside');
            btnLabel.textContent = 'SALIDA';
            btnSub.textContent = 'Fichar Fin';

            showToast(status, message);

        } else {
            // --- SIMULACIÓN DE SALIDA ---
            isInside = false;
            clockBtn.classList.remove('inside');
            btnLabel.textContent = 'ENTRADA';
            btnSub.textContent = 'Fichar Inicio';
            showToast('success', '✅ Salida registrada correctamente. Fin de jornada guardado.');
        }
    });

    function showToast(type, text) {
        toast.className = 'phone-toast';

        const icons = {
            success: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>`,
            warning: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>`,
            grace:   `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>`,
            danger:  `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>`
        };

        toast.classList.add(type === 'grace' ? 'grace' : type);
        toastIcon.innerHTML = icons[type] || icons.success;
        toastText.textContent = text;
        toast.classList.add('show');

        setTimeout(() => {
            toast.classList.remove('show');
        }, 5000);
    }
}

/* ==========================================================================
   Animaciones al hacer scroll (Aparición de secciones)
   ========================================================================== */
function initScrollAnimations() {
    const fadeElements = document.querySelectorAll('.feature-card, .stat-card, .tech-card, .security-section, .interface-row, .interfaces-section');
    
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                    observer.unobserve(entry.target);
                }
            });
        }, {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        });
        
        fadeElements.forEach(el => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(20px)';
            el.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
            observer.observe(el);
        });
    } else {
        fadeElements.forEach(el => {
            el.style.opacity = '1';
            el.style.transform = 'translateY(0)';
        });
    }
}
