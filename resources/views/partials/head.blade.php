<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ isset($title) ? $title.' · ' : '' }}Messaging Hub</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='%234f46e5'/><path d='M8 11h16v9H14l-5 4v-4H8z' fill='white'/></svg>">
{{-- Tema guardado (claro/oscuro/sistema) aplicado antes de pintar, igual que en el CRM --}}
<script>
    (() => {
        try {
            const theme = localStorage.getItem('theme') ?? 'system'
            if (theme === 'dark' || (theme === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark')
            }
        } catch {}
    })()
</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
