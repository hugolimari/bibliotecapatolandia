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
        papel: '#FAF8F5',
        superficie: '#FFFFFF',
        borde: '#E7E2D8',
        hover: '#F5F2EB',
        tinta: '#1C1917',
        secundario: '#57534E',
        biblioteca: {
          DEFAULT: '#1B4332',
          hover: '#143326',
        },
        lectura: {
          DEFAULT: '#B45309',
          fondo: '#FEF3C7',
        },
        exito: '#166534',
        alerta: '#991B1B',
      },
    },
  },
  plugins: [],
}
