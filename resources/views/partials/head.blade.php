{{-- Cabecera común de todas las plantillas: título, tema claro/oscuro y recursos de Vite. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">

<title>{{ !empty($titulo) ? $titulo.' · ' : '' }}{{ config('app.name', 'MesaViva') }}</title>

{{-- Sin elección guardada, el sitio sigue el tema del dispositivo. --}}
<meta name="color-scheme" content="light dark">
{{-- Debe ir aquí, antes de pintar nada, para que no parpadee el tema equivocado (el resto está en resources/js/theme.js). --}}
<script>
    try {
        var tema = localStorage.getItem('color-scheme');
        if (tema === 'light' || tema === 'dark') document.querySelector('meta[name="color-scheme"]').content = tema;
    } catch (e) {}
</script>

@vite(['resources/css/app.css', 'resources/js/app.js'])
