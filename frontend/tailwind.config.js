/** @type {import('tailwindcss').Config} */
export default {
  content: [
    './index.html',
    './src/**/*.{vue,js,ts,jsx,tsx}',
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ['"Plus Jakarta Sans"', 'ui-sans-serif', 'system-ui', 'sans-serif'],
        serif: ['"Newsreader"', 'Georgia', 'serif'],
      },
      colors: {
        papel: 'rgb(var(--color-papel-rgb) / <alpha-value>)',
        superficie: 'rgb(var(--color-superficie-rgb) / <alpha-value>)',
        borde: 'rgb(var(--color-borde-rgb) / <alpha-value>)',
        'borde-fuerte': 'rgb(var(--color-borde-fuerte-rgb) / <alpha-value>)',
        hover: 'rgb(var(--color-hover-rgb) / <alpha-value>)',
        tinta: 'rgb(var(--color-tinta-rgb) / <alpha-value>)',
        secundario: 'rgb(var(--color-secundario-rgb) / <alpha-value>)',
        biblioteca: {
          DEFAULT: 'rgb(var(--color-biblioteca-rgb) / <alpha-value>)',
          hover: 'rgb(var(--color-biblioteca-hover-rgb) / <alpha-value>)',
          suave: 'rgb(var(--color-biblioteca-suave-rgb) / <alpha-value>)',
          'suave-hover': 'rgb(var(--color-biblioteca-suave-hover-rgb) / <alpha-value>)',
          borde: 'rgb(var(--color-biblioteca-borde-rgb) / <alpha-value>)',
        },
        lectura: {
          DEFAULT: 'rgb(var(--color-lectura-rgb) / <alpha-value>)',
          hover: 'rgb(var(--color-lectura-hover-rgb) / <alpha-value>)',
          fondo: 'rgb(var(--color-lectura-fondo-rgb) / <alpha-value>)',
          borde: 'rgb(var(--color-lectura-borde-rgb) / <alpha-value>)',
        },
        exito: {
          DEFAULT: 'rgb(var(--color-exito-rgb) / <alpha-value>)',
          fondo: 'rgb(var(--color-exito-fondo-rgb) / <alpha-value>)',
          borde: 'rgb(var(--color-exito-borde-rgb) / <alpha-value>)',
        },
        alerta: {
          DEFAULT: 'rgb(var(--color-alerta-rgb) / <alpha-value>)',
          hover: 'rgb(var(--color-alerta-hover-rgb) / <alpha-value>)',
          fondo: 'rgb(var(--color-alerta-fondo-rgb) / <alpha-value>)',
          'fondo-hover': 'rgb(var(--color-alerta-fondo-hover-rgb) / <alpha-value>)',
          borde: 'rgb(var(--color-alerta-borde-rgb) / <alpha-value>)',
        },
      },
      boxShadow: {
        editorial: 'var(--shadow-editorial)',
        elevada: 'var(--shadow-elevada)',
      },
    },
  },
  plugins: [],
}
