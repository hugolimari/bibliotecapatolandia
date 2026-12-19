import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/authStore'
import { useCajaStore } from '../stores/cajaStore'
import {
  TOKEN_STORAGE_KEY,
  setForbiddenHandler,
  setUnauthorizedHandler,
} from '../services/api'

export function rutaInicioPorRol(rol) {
  if (rol === 'gerente') return '/admin/reportes'
  if (rol === 'cajero') return '/pos'
  return '/catalogo'
}

const router = createRouter({
  history: createWebHistory(),
  scrollBehavior(to, _from, savedPosition) {
    if (savedPosition) {
      return savedPosition
    }
    if (to.hash) {
      return {
        el: to.hash,
        behavior: 'smooth',
      }
    }
    return { top: 0 }
  },
  routes: [
    {
      path: '/',
      name: 'inicio',
      component: () => import('../views/public/CatalogoView.vue'),
    },
    {
      path: '/catalogo',
      name: 'catalogo',
      component: () => import('../views/public/CatalogoView.vue'),
    },
    {
      path: '/libros/:id',
      name: 'libro-detalle',
      component: () => import('../views/public/LibroDetalleView.vue'),
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('../views/public/LoginView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/registro',
      name: 'registro',
      component: () => import('../views/public/RegistroView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/caja',
      name: 'caja',
      component: () => import('../views/operacion/CajaView.vue'),
      meta: { requiresAuth: true, roles: ['cajero', 'gerente'] },
    },
    {
      path: '/pos',
      name: 'pos',
      component: () => import('../views/operacion/PosVentaView.vue'),
      meta: { requiresAuth: true, roles: ['cajero', 'gerente'] },
    },
    {
      path: '/pases',
      name: 'pases',
      component: () => import('../views/operacion/PasesView.vue'),
      meta: { requiresAuth: true, roles: ['cajero', 'gerente'] },
    },
    {
      path: '/mis-turnos',
      name: 'mis-turnos',
      component: () => import('../views/operacion/MisTurnosView.vue'),
      meta: { requiresAuth: true, roles: ['cajero', 'gerente'] },
    },
    {
      path: '/admin/libros',
      name: 'admin-libros',
      component: () => import('../views/admin/LibrosAdminView.vue'),
      meta: { requiresAuth: true, roles: ['gerente'] },
    },
    {
      path: '/admin/auditoria',
      name: 'admin-auditoria',
      component: () => import('../views/admin/AuditoriaInventarioView.vue'),
      meta: { requiresAuth: true, roles: ['gerente'] },
    },
    {
      path: '/admin/usuarios',
      name: 'admin-usuarios',
      component: () => import('../views/admin/UsuariosTurnosView.vue'),
      meta: { requiresAuth: true, roles: ['gerente'], tabInicial: 'usuarios' },
    },
    {
      path: '/admin/turnos',
      name: 'admin-turnos',
      component: () => import('../views/admin/UsuariosTurnosView.vue'),
      meta: { requiresAuth: true, roles: ['gerente'], tabInicial: 'turnos' },
    },
    {
      path: '/admin/reportes',
      name: 'admin-reportes',
      component: () => import('../views/admin/ReportesView.vue'),
      meta: { requiresAuth: true, roles: ['gerente'] },
    },
    {
      path: '/admin/predicciones',
      name: 'admin-predicciones',
      component: () => import('../views/admin/PrediccionesView.vue'),
      meta: { requiresAuth: true, roles: ['gerente'] },
    },
    {
      path: '/:pathMatch(.*)*',
      redirect: '/catalogo',
    },
  ],
})

let handlerRegistrado = false
let redirigiendoLogin = false

function registrarHandlersGlobales(authStore, cajaStore) {
  if (handlerRegistrado) return
  handlerRegistrado = true

  const redirigirALoginSiProtegida = async () => {
    if (redirigiendoLogin) return
    const rutaActual = router.currentRoute.value
    if (rutaActual.meta?.requiresAuth && rutaActual.name !== 'login') {
      redirigiendoLogin = true
      try {
        await router.replace({
          name: 'login',
          query: { redirect: rutaActual.fullPath },
        })
      } finally {
        redirigiendoLogin = false
      }
    }
  }

  setUnauthorizedHandler(async () => {
    authStore.limpiarSesion()
    cajaStore.limpiar()
    await redirigirALoginSiProtegida()
  })

  setForbiddenHandler(async (error) => {
    const mensaje = String(error?.response?.data?.message || '').toLowerCase()
    if (mensaje.includes('inactiva')) {
      authStore.limpiarSesion()
      cajaStore.limpiar()
      await redirigirALoginSiProtegida()
      return
    }

    const rutaActual = router.currentRoute.value
    if (rutaActual.meta?.roles && authStore.rol && !rutaActual.meta.roles.includes(authStore.rol)) {
      await router.replace(rutaInicioPorRol(authStore.rol))
    }
  })

  if (typeof window !== 'undefined') {
    window.addEventListener('storage', (event) => {
      if (event.key !== TOKEN_STORAGE_KEY) return
      if (!event.newValue) {
        authStore.limpiarSesion()
        cajaStore.limpiar()
        redirigirALoginSiProtegida()
      } else if (event.newValue !== authStore.token) {
        authStore.token = event.newValue
        authStore.inicializado = false
        authStore.fetchMe()
      }
    })
  }
}

router.beforeEach(async (to) => {
  const authStore = useAuthStore()
  const cajaStore = useCajaStore()

  registrarHandlersGlobales(authStore, cajaStore)

  if (authStore.token && !authStore.inicializado) {
    await authStore.fetchMe()
  }

  if (authStore.estaAutenticado && authStore.esPersonalOperativo && !cajaStore.inicializada && !cajaStore.cargando) {
    cajaStore.cargarCajaActual()
  }

  if (to.meta.guestOnly && authStore.estaAutenticado) {
    return rutaInicioPorRol(authStore.rol)
  }

  if (to.meta.requiresAuth && !authStore.estaAutenticado) {
    return {
      name: 'login',
      query: { redirect: to.fullPath },
    }
  }

  if (to.meta.roles && !to.meta.roles.includes(authStore.rol)) {
    return '/catalogo'
  }

  return true
})

export default router
