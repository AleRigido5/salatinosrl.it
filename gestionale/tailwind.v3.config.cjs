// Config SOLO per la build CSS del gestionale (Tailwind 3, stessa versione del CDN
// usato finora, cosi' l'aspetto resta identico). Non usata da Vite/Tailwind 4.
module.exports = {
  content: [
    './resources/views/**/*.blade.php',
    './resources/js/**/*.js',
    './app/**/*.php',
  ],
  theme: { extend: {} },
  plugins: [],
};
