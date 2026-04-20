<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Installation') — {{ config('app.name', 'MRSS Ingest') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { font-family: ui-sans-serif, system-ui, sans-serif; margin: 0; line-height: 1.5; background: #0f0f0f; color: #e5e5e5; min-height: 100vh; }
        .wrap { max-width: 36rem; margin: 0 auto; padding: 2rem 1.25rem 4rem; }
        h1 { font-size: 1.5rem; font-weight: 600; margin: 0 0 0.5rem; }
        p.sub { color: #a3a3a3; font-size: 0.9rem; margin: 0 0 1.5rem; }
        .card { background: #171717; border: 1px solid #262626; border-radius: 0.75rem; padding: 1.25rem 1.5rem; }
        label { display: block; font-size: 0.8rem; font-weight: 500; color: #a3a3a3; margin-bottom: 0.35rem; }
        input, select { width: 100%; box-sizing: border-box; padding: 0.5rem 0.65rem; border-radius: 0.375rem; border: 1px solid #404040; background: #0a0a0a; color: #fafafa; font-size: 0.95rem; margin-bottom: 1rem; }
        input:focus, select:focus { outline: 2px solid #d97706; border-color: #d97706; }
        .btn { display: inline-block; padding: 0.55rem 1.1rem; border-radius: 0.375rem; border: none; background: #d97706; color: #0a0a0a; font-weight: 600; font-size: 0.95rem; cursor: pointer; text-decoration: none; }
        .btn:hover { background: #f59e0b; }
        .btn-secondary { background: #262626; color: #e5e5e5; }
        .btn-secondary:hover { background: #404040; }
        .err { background: #450a0a; border: 1px solid #7f1d1d; color: #fecaca; padding: 0.75rem 1rem; border-radius: 0.375rem; margin-bottom: 1rem; font-size: 0.9rem; }
        .steps { display: flex; gap: 0.5rem; margin-bottom: 1.5rem; font-size: 0.8rem; color: #737373; }
        .steps span.on { color: #d97706; font-weight: 600; }
        ul.req { list-style: none; padding: 0; margin: 0; }
        ul.req li { display: flex; justify-content: space-between; padding: 0.35rem 0; border-bottom: 1px solid #262626; font-size: 0.9rem; }
        ul.req li.ok span:last-child { color: #22c55e; }
        ul.req li.bad span:last-child { color: #ef4444; }
        .actions { display: flex; gap: 0.75rem; align-items: center; margin-top: 1rem; flex-wrap: wrap; }
    </style>
    @stack('head')
</head>
<body>
    <div class="wrap">
        @yield('content')
    </div>
</body>
</html>
