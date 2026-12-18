@php
    // Percorso del CSS compilato. Override manuale: TAILWIND_CSS_URL nel .env
    // (es. /public/css/tailwind.css). Altrimenti: se il sito e' servito dalla cartella
    // del progetto (come in produzione su Hostinger) il file sta sotto /public/, mentre
    // con la cartella public come radice (php artisan serve) sta sotto /css/.
    $twCss = config('app.tailwind_css_url');
    if (!$twCss) {
        $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
        $servedFromProjectRoot = $docRoot !== '' && rtrim($docRoot, '/\\') === rtrim(realpath(base_path()) ?: '', '/\\');
        $twCss = asset(($servedFromProjectRoot ? 'public/' : '') . 'css/tailwind.css');
    }
@endphp
<link rel="stylesheet" href="{{ $twCss }}?v={{ @filemtime(public_path('css/tailwind.css')) }}">
