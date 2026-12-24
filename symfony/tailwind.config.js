/**
 * Tailwind build config for the Symfony application.
 *
 * `accent` reads CSS variables (set per business on <html>), so one compiled
 * stylesheet serves every tenant and a colour change costs no rebuild.
 *
 * SAFELIST: Tailwind's scanner only sees literal class names. Anything built by
 * string concatenation at runtime (or emitted by a JSON payload) must be listed
 * here or it will simply not exist in the compiled CSS.
 */
module.exports = {
    content: [
        './templates/**/*.twig',
        './public/assets/js/**/*.js',
        './src/**/*.php',
    ],
    safelist: [
        'bg-accent', 'bg-accent-dark', 'bg-accent-soft',
        'text-accent', 'text-accent-dark',
        'border-accent', 'ring-accent',
        'hover:bg-accent', 'hover:bg-accent-dark', 'hover:text-accent', 'hover:text-accent-dark',
        'focus:border-accent', 'focus:ring-accent',
    ],
    theme: {
        extend: {
            colors: {
                accent: {
                    DEFAULT: 'rgb(var(--accent) / <alpha-value>)',
                    dark: 'rgb(var(--accent-dark) / <alpha-value>)',
                    soft: 'var(--accent-soft)',
                },
                /*
                 * The SOFTWARE's own palette, for the public marketing page on
                 * the apex host only (templates/marketing/home.html.twig) —
                 * AGENTS.md §7.6: the brand teal, never a tenant's accent. The
                 * scale is the legacy `tailwind.config.js` one, verbatim, so the
                 * ported page looks exactly as it did.
                 */
                brand: {
                    50: '#f0fdfa', 100: '#ccfbf1', 200: '#99f6e4', 300: '#5eead4',
                    400: '#2dd4bf', 500: '#14b8a6', 600: '#0d9488', 700: '#0f766e',
                    800: '#115e59', 900: '#134e4a', 950: '#042f2e',
                },
                ink: { 950: '#060A12', 900: '#0A0F1B', 800: '#111A2B', 700: '#1B2740' },
            },
        },
    },
    plugins: [],
};
