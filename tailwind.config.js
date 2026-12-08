/**
 * Tailwind build for the CodeIgniter 3 application (production).
 *
 * WHY: `assets/js/tailwind.js` is the browser JIT compiler — 451 KB that has to
 * be parsed and executed on every page load, then generate CSS in the browser,
 * before the page looks right. This config compiles the same utilities ONCE into
 * `assets/css/tailwind.build.css` (~20 KB), which every screen links instead.
 *
 * The two palettes below are the two the application already declares at runtime:
 *   • `accent` — a BUSINESS's colour, read from the CSS variables that
 *     `views/includes/theme_tokens.php` writes. It stays a variable so changing
 *     `site_setting.primary_color` needs no rebuild.
 *   • `brand` / `ink` — the software's own marketing palette
 *     (`views/marketing/_tokens.php`), fixed colours, so they compile in.
 *
 * Rebuild after touching a view:
 *     bash tools/build-css.sh
 *
 * SAFELIST: the browser JIT saw every class in the live DOM, including classes
 * added later by JavaScript. A compiled file only contains literal class names it
 * can read in the files below. Anything built by concatenation must be listed in
 * `safelist` or it will silently not exist. (Audited 2026-12-08: no Tailwind class
 * in this codebase is assembled from variables or concatenation — controllers and
 * our own JS contain none.)
 */
module.exports = {
    content: [
        './application/views/**/*.php',
        './application/controllers/**/*.php',
        './application/helpers/**/*.php',
        './application/language/**/*.php',
        // Our own scripts only — never the vendored/minified libraries, which
        // would add noise (and minutes) without contributing a class.
        './assets/js/kyahi.js',
        './assets/js/csrf.js',
        './assets/js/pos-offline.js',
        './assets/js/custom.js',
        './assets/js/chart-data.js',
    ],
    safelist: [
        // Animation + state classes toggled from JS/Alpine.
        'hidden', 'block', 'flex', 'inline-flex', 'sr-only',
        'rotate-180', 'opacity-0', 'opacity-50', 'opacity-60', 'opacity-100',
        // Status colours: emerald = good, amber = waiting, red = bad (AGENTS.md §3.1).
        'text-emerald-600', 'text-emerald-700', 'text-emerald-800', 'bg-emerald-50', 'border-emerald-200',
        'text-amber-600', 'text-amber-700', 'text-amber-800', 'bg-amber-50', 'border-amber-200',
        'text-red-600', 'text-red-700', 'text-red-800', 'bg-red-50', 'border-red-200',
        // The accent, in the four forms views use it.
        'bg-accent', 'bg-accent-dark', 'bg-accent-soft',
        'text-accent', 'text-accent-dark',
        'border-accent', 'ring-accent',
        'hover:bg-accent', 'hover:bg-accent-dark', 'hover:bg-accent/90',
        'hover:text-accent', 'hover:text-accent-dark',
        'focus:border-accent', 'focus:ring-accent',
    ],
    theme: {
        extend: {
            colors: {
                accent: {
                    DEFAULT: 'var(--accent)',
                    dark: 'var(--accent-dark)',
                    soft: 'var(--accent-soft)',
                },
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
