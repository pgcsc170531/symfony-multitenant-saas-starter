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
            },
        },
    },
    plugins: [],
};
