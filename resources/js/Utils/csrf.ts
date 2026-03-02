import axios from 'axios';

/**
 * Utilidad centralizada para gestión de tokens CSRF.
 *
 * Problemas que resuelve:
 * - El meta tag csrf-token sólo se genera en el render inicial del servidor
 *   y nunca se actualiza en SPAs (Inertia).
 * - La cookie XSRF-TOKEN puede expirar junto con la sesión cuando el usuario
 *   permanece mucho tiempo en la misma página.
 * - Los componentes que leen el token del meta tag una sola vez acaban usando
 *   un token caduco.
 *
 * Estrategia:
 * 1. Interceptor de respuesta axios: ante un 419 refresca el token y reintenta
 *    la petición original una vez (transparente para el código consumidor).
 * 2. Refresco periódico cada N minutos para mantener la cookie y la sesión
 *    vivas mientras haya actividad o la pestaña esté abierta.
 * 3. Función pública `refreshCsrfToken()` que cualquier componente puede
 *    llamar manualmente si lo necesita.
 */

let isRefreshing = false;
let refreshPromise: Promise<void> | null = null;

/**
 * Llama a /sanctum/csrf-cookie para obtener una cookie XSRF-TOKEN fresca.
 * También actualiza el meta tag csrf-token en el DOM para que componentes
 * legados lo lean correctamente.
 *
 * Gestiona concurrencia: si ya hay un refresh en curso reutiliza la misma
 * promesa para evitar múltiples llamadas simultáneas.
 */
export async function refreshCsrfToken(): Promise<void> {
    if (isRefreshing && refreshPromise) {
        return refreshPromise;
    }

    isRefreshing = true;

    refreshPromise = axios
        .get('/sanctum/csrf-cookie', {
            // Marcamos la petición para que el interceptor no intente
            // refrescar de forma recursiva si esta misma petición falla.
            headers: { 'X-CSRF-Refresh': '1' },
        })
        .then(() => {
            // La cookie XSRF-TOKEN ya fue actualizada por el navegador.
            // Sincronizamos el meta tag para componentes que lo lean.
            updateMetaTag();
        })
        .catch((err) => {
            console.error('[CSRF] Error refrescando token:', err);
            throw err;
        })
        .finally(() => {
            isRefreshing = false;
            refreshPromise = null;
        });

    return refreshPromise;
}

/**
 * Lee la cookie XSRF-TOKEN y actualiza el meta tag csrf-token del DOM.
 */
function updateMetaTag(): void {
    const xsrfCookie = getXsrfTokenFromCookie();
    if (!xsrfCookie) return;

    let meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
    if (meta) {
        meta.setAttribute('content', decodeURIComponent(xsrfCookie));
    }
}

/**
 * Extrae el valor de la cookie XSRF-TOKEN.
 */
function getXsrfTokenFromCookie(): string | null {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? match[1] : null;
}

// ─────────────────────────────────────────────────────────
// Interceptor de respuesta: retry automático en 419
// ─────────────────────────────────────────────────────────

/**
 * Instala un interceptor de respuesta en la instancia global de axios que:
 * - Detecta respuestas 419 (CSRF token mismatch).
 * - Refresca el token llamando a /sanctum/csrf-cookie.
 * - Reintenta la petición original UNA sola vez con el token actualizado.
 *
 * Debe llamarse una sola vez (desde bootstrap.js).
 */
export function installCsrfInterceptor(): void {
    axios.interceptors.response.use(
        (response) => response,
        async (error) => {
            const originalRequest = error.config;

            // Sólo actuar en 419 y si no es un retry ni la propia petición de refresh
            if (
                error.response?.status === 419 &&
                !originalRequest._csrfRetry &&
                !originalRequest.headers?.['X-CSRF-Refresh']
            ) {
                originalRequest._csrfRetry = true;

                try {
                    await refreshCsrfToken();
                    // Retry: axios releerá automáticamente la cookie XSRF-TOKEN
                    return axios(originalRequest);
                } catch (refreshError) {
                    // Si el refresh también falla, no podemos hacer más
                    return Promise.reject(refreshError);
                }
            }

            return Promise.reject(error);
        }
    );
}

// ─────────────────────────────────────────────────────────
// Refresco periódico
// ─────────────────────────────────────────────────────────

let periodicTimer: ReturnType<typeof setInterval> | null = null;

/**
 * Inicia un refresco periódico del token CSRF.
 * @param intervalMinutes - Intervalo en minutos (por defecto 15).
 *
 * El refresco se pausa automáticamente cuando la pestaña no está visible
 * y se reanuda al volver, ejecutando un refresco inmediato al reactivarse.
 */
export function startPeriodicCsrfRefresh(intervalMinutes = 15): void {
    const intervalMs = intervalMinutes * 60 * 1000;

    // Limpiar timer previo si existe
    if (periodicTimer) {
        clearInterval(periodicTimer);
    }

    periodicTimer = setInterval(() => {
        if (!document.hidden) {
            refreshCsrfToken().catch(() => {
                // Silenciar: el error ya se loguea en refreshCsrfToken
            });
        }
    }, intervalMs);

    // Al recuperar el foco de la pestaña, refrescar inmediatamente
    document.addEventListener('visibilitychange', onVisibilityChange);
}

function onVisibilityChange(): void {
    if (!document.hidden) {
        refreshCsrfToken().catch(() => {});
    }
}

/**
 * Detiene el refresco periódico (usar en cleanup/tests).
 */
export function stopPeriodicCsrfRefresh(): void {
    if (periodicTimer) {
        clearInterval(periodicTimer);
        periodicTimer = null;
    }
    document.removeEventListener('visibilitychange', onVisibilityChange);
}
