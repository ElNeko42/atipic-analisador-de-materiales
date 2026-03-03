import axios from 'axios'
import { installCsrfInterceptor, refreshCsrfToken, startPeriodicCsrfRefresh } from './Utils/csrf'

window.axios = axios
axios.defaults.withCredentials = true
axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest'

// Configuración de XSRF (Laravel los reconoce automáticamente desde la cookie)
axios.defaults.xsrfCookieName = 'XSRF-TOKEN'
axios.defaults.xsrfHeaderName = 'X-XSRF-TOKEN'

// Interceptor: ante un 419 refresca el token y reintenta la petición automáticamente
installCsrfInterceptor()

// Obtener cookie CSRF inicial
refreshCsrfToken().catch(err => {
    console.error('Error inicializando CSRF cookie de Sanctum:', err)
})

// Refrescar el token cada 15 minutos y al volver a la pestaña
startPeriodicCsrfRefresh(15)
