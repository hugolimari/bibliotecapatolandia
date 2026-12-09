import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/authStore'
import { useCajaStore } from '../stores/cajaStore'
import { setUnauthorizedHandler } from '../services/api'

import CatalogoView from '../views/public/CatalogoView.vue'
import LibroDetalleView from '../views/public/LibroDetalleView.vue'
import LoginView from '../views/public/LoginView.vue'
import RegistroView from '../views/public/RegistroView.vue'

import CajaView from '../views/operacion/CajaView.vue'
import PosVentaView from '../views/operacion/PosVentaView.vue'
import PasesView from '../views/operacion/PasesView.vue'
import MisTurnosView from '../views/operacion/MisTurnosView.vue'

import LibrosAdminView from '../views/admin/LibrosAdminView.vue'
import UsuariosTurnosView from '../views/admin/UsuariosTurnosView.vue'
import ReportesView from '../views/admin/ReportesView.vue'
import PrediccionesView from '../views/admin/PrediccionesView.vue'

export function rutaInicioPorRol(rol) {
  if (rol === 'gerente') return '/admin/reportes'
  if (rol === 'cajero') return '/pos'
  return '/catalogo'
}

const router = createRouter({
  history: createWebHistory(),
  scrollBehavior() {
    return { top: 0 }
  },
  routes: [
    {
      path: '/',
      name: 'inicio',
      component: CatalogoView,
    },
    {
      path: '/catalogo',
      name: 'catalogo',
      component: CatalogoView,
    },
    {
      path: '/libros/:id',
      name: 'libro-detalle',
      component: LibroDetalleView,
      props: true,
    },
    {
      path: '/login',
      name: 'login',
      component: LoginView,
      meta: { guestOnly: true },
    },
    {
      path: '/registro',
      name: 'registro',
      component: RegistroView,
      meta: { guestOnly: true },
    },
    {
      path: '/caja',
      name: 'caja',
      component: CajaView,
      meta: { requiresAuth: true, roles: ['cajero', 'gerente'] },
    },
    {
      path: '/pos',
      name: 'pos',
      component: PosVentaView,
      meta: { requiresAuth: true, roles: ['cajero', 'gerente'] },
    },
    {
      path: '/pases',
      name: 'pases',
      component: PasesView,
      meta: { requiresAuth: true, roles: ['cajero', 'gerente'] },
    },
    {
      path: '/mis-turnos',
      name: 'mis-turnos',
      component: MisTurnosView,
      meta: { requiresAuth: true, roles: ['cajero', 'gerente'] },
    },
    {
      path: '/admin/libros',
      name: 'admin-libros',
      component: LibrosAdminView,
      meta: { requiresAuth: true, roles: ['gerente'] },
    },
    {
      path: '/admin/usuarios',
      name: 'admin-usuarios',
      component: UsuariosTurnosView,
      meta: { requiresAuth: true, roles: ['gerente'], tabInicial: 'usuarios' },
    },
    {
      path: '/admin/turnos',
      name: 'admin-turnos',
      component: UsuariosTurnosView,
      meta: { requiresAuth: true, roles: ['gerente'], tabInicial: 'turnos' },
    },
    {
      path: '/admin/reportes',
      name: 'admin-reportes',
      component: ReportesView,
      meta: { requiresAuth: true, roles: ['gerente'] },
    },
    {
      path: '/admin/predicciones',
      name: 'admin-predicciones',
      component: PrediccionesView,
      meta: { requiresAuth: true, roles: ['gerente'] },
    },
    {
      path: '/:pathMatch(.*)*',
      redirect: '/catalogo',
    },
  ],
})

let handlerRegistrado = false

router.beforeEach(async (to) => {
  const authStore = useAuthStore()
  const cajaStore = useCajaStore()

  if (!handlerRegistrado) {
    handlerRegistrado = true
    setUnauthorizedHandler(() => {
      authStore.limpiarSesion()
      cajaStore.limpiar()
      if (router.currentRoute.value.meta?.requiresAuth) {
        router.push({
          name: 'login',
          query: { redirect: router.currentRoute.value.fullPath },
        })
      }
    })
  }

  if (authStore.token && !authStore.inicializado) {
    await authStore.fetchMe()
  }

  if (authStore.estaAutenticado && authStore.esPersonalOperativo && cajaStore.cajaActual === null && !cajaStore.cargando) {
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
