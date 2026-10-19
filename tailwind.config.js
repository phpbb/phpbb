/** @type {import('tailwindcss').Config} */
export default {
	darkMode: [ 'class' ],
	content: [ './phpBB/styles/neptune/**/*.{html,js,html.twig}' ],
	prefix: '',
	theme: {
		container: {
			center: true,
			padding: '2rem',
			screens: {
				'2xl': '1400px',
			},
		},
		extend: {
			/*
			 * Open Sans, bundled with the style (theme/fonts/open-sans, loaded by the @font-face
			 * rules in theme/main.css). The system UI font shows while it loads and for scripts
			 * Open Sans does not cover.
			 */
			fontFamily: {
				sans: [ '"Open Sans"', 'system-ui', '-apple-system', '"Segoe UI"', 'Roboto', '"Helvetica Neue"', 'Arial', 'sans-serif', '"Apple Color Emoji"', '"Segoe UI Emoji"', '"Segoe UI Symbol"', '"Noto Color Emoji"' ],
			},
			/*
			 * The label step (DESIGN.md `label`, 0.6875rem). A rem value, so it scales with the reader's
			 * font-size setting; a size without a line height, so it renders as text-[11px] did.
			 */
			fontSize: {
				'2xs': '0.6875rem',
			},
			colors: {
				/*
				 * Brand ramp.
				 *
				 * Each step resolves through a CSS custom property, so redefining --brand-*
				 * after the compiled stylesheet re-colours the style without rebuilding it.
				 * The values themselves live in styles/neptune/theme/main.css; the fallback
				 * after the comma repeats them so the style still renders if the properties
				 * are ever absent.
				 */
				brand: {
					50: 'hsl(var(--brand-50, 210 66.7% 96.5%) / <alpha-value>)',
					100: 'hsl(var(--brand-100, 208.7 65.7% 93.1%) / <alpha-value>)',
					200: 'hsl(var(--brand-200, 208.8 68.6% 86.3%) / <alpha-value>)',
					300: 'hsl(var(--brand-300, 208.6 71.2% 76.9%) / <alpha-value>)',
					400: 'hsl(var(--brand-400, 208.5 70.2% 67.1%) / <alpha-value>)',
					500: 'hsl(var(--brand-500, 210.9 58.1% 54.1%) / <alpha-value>)',
					600: 'hsl(var(--brand-600, 211.8 56% 45.5%) / <alpha-value>)',
					700: 'hsl(var(--brand-700, 212 60% 36%) / <alpha-value>)',
					800: 'hsl(var(--brand-800, 213.2 60.3% 27.6%) / <alpha-value>)',
					900: 'hsl(var(--brand-900, 213 61% 21%) / <alpha-value>)',
					950: 'hsl(var(--brand-950, 214.1 64.9% 11.2%) / <alpha-value>)',
				},
			},
			borderRadius: {
				lg: 'var(--radius)',
				md: 'calc(var(--radius) - 2px)',
				sm: 'calc(var(--radius) - 4px)',
			},
		},
	},
	plugins: [],
};
