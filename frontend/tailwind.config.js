/** @type {import('tailwindcss').Config} */
export default {
  content: [
    "./index.html",
    "./src/**/*.{js,ts,jsx,tsx}",
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ['"Public Sans"', 'system-ui', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
        body: ['"Public Sans"', 'system-ui', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
        serif: ['"Public Sans"', 'system-ui', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
        display: ['"Public Sans"', 'system-ui', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
      },
      colors: {
        primary: {
          DEFAULT: '#0A1E42', 
          dark: '#061530',   
        },
        secondary: {
          DEFAULT: '#B8901F',
          fixed: '#E8C766',
          dim: '#E8C766',
        },
        gold: {
          DEFAULT: '#B8901F',
          light: '#E8C766',
        },
        paper: '#F8F6F1',     
        ink: '#22262E',       
        neutral: {
          white: '#FFFFFF',
          light: '#F8F6F1',   
          dark: '#22262E',   
        },
        'primary-container': '#0A1E42',
        'on-primary': '#FFFFFF',
        'surface-white': '#FFFFFF',
        'surface-container-low': '#F8F6F1',
        'on-surface': '#22262E',
        'text-primary': '#22262E',
        'border-subtle': '#E5E0D8',
        'surface-container-lowest': '#FFFFFF',
        'on-primary-fixed-variant': '#35466c',
        'on-primary-fixed': '#051a3e',
        'surface': '#F8F6F1',
        'background': '#F8F6F1',
      },
      borderRadius: {
        'DEFAULT': '0.75rem',
        'lg': '0.75rem',
        'xl': '0.75rem',
        '2xl': '1rem',
        'full': '9999px',
      },
      spacing: {
        'container-max': '1280px',
        'margin-desktop': '64px',
        'component-gap': '24px',
        'section-gap': '96px',
        'margin-mobile': '16px',
        'gutter': '24px',
      },
      backgroundImage: {
        'batik-pattern': 'radial-gradient(circle at 50% 50%, #B8901F 1px, transparent 1px)'
      }
    },
  },
  plugins: [],
}
