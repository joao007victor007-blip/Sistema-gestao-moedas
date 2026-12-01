{{--
    Layout das páginas de erro (S-02). CSS embutido de propósito: a página precisa
    funcionar mesmo se a compilação do CSS (Vite) falhar, como num erro 500.
    Nunca mostra detalhes técnicos. Linguagem simples: colaboradores também veem.
--}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · Moedas Horizonte</title>
    <style>
        body { margin: 0; font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; background: #f4f4f5; color: #18181b; font-size: 18px; }
        .box { max-width: 480px; margin: 12vh auto; padding: 40px 32px; background: #ffffff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0, 0, 0, .1); text-align: center; }
        .box img { height: 56px; width: auto; }
        .code { margin-top: 24px; font-size: 14px; color: #71717a; }
        h1 { margin: 8px 0 12px; font-size: 24px; }
        p { margin: 0 0 28px; line-height: 1.5; color: #3f3f46; }
        .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; box-sizing: border-box; padding: 12px 24px; background: #18181b; color: #ffffff; border-radius: 8px; text-decoration: none; font-size: 18px; font-weight: 600; }
        .btn:hover { background: #3f3f46; }
        .btn:focus-visible { outline: 3px solid #6366f1; outline-offset: 2px; }
        @media (max-width: 520px) { .box { margin: 8vh 16px; padding: 32px 20px; } }
    </style>
</head>
<body>
    <main class="box">
        <img src="{{ asset('images/logo.svg') }}" alt="Construtora Horizonte">
        <div class="code">Erro @yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a class="btn" href="{{ url('/') }}">@yield('button', 'Voltar ao início')</a>
    </main>
</body>
</html>
