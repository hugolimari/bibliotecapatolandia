/** @type {import('tailwindcss').Config} */
export default {
  content: [
    './index.html',
    './src/**/*.{vue,js,ts,jsx,tsx}',
  ],
  theme: {
    extend: {
      fontFamily: {
        serif: ['"Cormorant Garamond"', 'Georgia', 'serif'],
        sans: ['"Plus Jakarta Sans"', 'ui-sans-serif', 'system-ui', 'sans-serif'],
        mono: ['"JetBrains Mono"', 'ui-monospace', 'SFMono-Regular', 'monospace'],
      },
      colors: {
        midnight: {
          DEFAULT: 'rgb(var(--color-midnight-rgb) / <alpha-value>)',
          elevated: 'rgb(var(--color-midnight-elevated-rgb) / <alpha-value>)',
        },
        espresso: 'rgb(var(--color-espresso-rgb) / <alpha-value>)',
        parchment: 'rgb(var(--color-parchment-rgb) / <alpha-value>)',
        leather: {
          DEFAULT: 'rgb(var(--color-leather-rgb) / <alpha-value>)',
          hover: 'rgb(var(--color-leather-hover-rgb) / <alpha-value>)',
        },
        mist: 'rgb(var(--color-mist-rgb) / <alpha-value>)',

        /* Superficies y alias semánticos */
        papel: {
          DEFAULT: 'rgb(var(--color-papel-rgb) / <alpha-value>)',
          alt: 'rgb(var(--color-papel-alt-rgb) / <alpha-value>)',
        },
        superficie: 'rgb(var(--color-superficie-rgb) / <alpha-value>)',
        hover: 'rgb(var(--color-papel-alt-rgb) / <alpha-value>)',
        tinta: 'rgb(var(--color-espresso-rgb) / <alpha-value>)',
        secundario: 'rgb(var(--color-mist-rgb) / <alpha-value>)',
        borde: {
          DEFAULT: 'rgba(42, 27, 21, 0.14)',
          fuerte: 'rgba(42, 27, 21, 0.28)',
          oscuro: 'rgba(205, 181, 142, 0.22)',
        },

        /* Alias de marca (compatibilidad con módulos existentes) */
        biblioteca: {
          DEFAULT: 'rgb(var(--color-midnight-rgb) / <alpha-value>)',
          hover: 'rgb(var(--color-midnight-elevated-rgb) / <alpha-value>)',
          suave: 'rgb(var(--color-papel-alt-rgb) / <alpha-value>)',
          borde: 'rgba(17, 27, 47, 0.22)',
        },
        lectura: {
          DEFAULT: 'rgb(var(--color-leather-rgb) / <alpha-value>)',
          hover: 'rgb(var(--color-leather-hover-rgb) / <alpha-value>)',
          fondo: 'rgb(var(--color-advertencia-fondo-rgb) / <alpha-value>)',
          borde: 'rgb(var(--color-advertencia-borde-rgb) / <alpha-value>)',
        },

        /* Estados semánticos sobrios */
        exito: {
          DEFAULT: 'rgb(var(--color-exito-rgb) / <alpha-value>)',
          fondo: 'rgb(var(--color-exito-fondo-rgb) / <alpha-value>)',
          borde: 'rgb(var(--color-exito-borde-rgb) / <alpha-value>)',
        },
        advertencia: {
          DEFAULT: 'rgb(var(--color-advertencia-rgb) / <alpha-value>)',
          fondo: 'rgb(var(--color-advertencia-fondo-rgb) / <alpha-value>)',
          borde: 'rgb(var(--color-advertencia-borde-rgb) / <alpha-value>)',
        },
        alerta: {
          DEFAULT: 'rgb(var(--color-peligro-rgb) / <alpha-value>)',
          hover: 'rgb(var(--color-peligro-hover-rgb) / <alpha-value>)',
          fondo: 'rgb(var(--color-peligro-fondo-rgb) / <alpha-value>)',
          borde: 'rgb(var(--color-peligro-borde-rgb) / <alpha-value>)',
        },
      },
      borderRadius: {
        editorial: '2px',
        control: '4px',
      },
    },
  },
  plugins: [],
}
