<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title') · Clipton</title>
    <link rel="icon" href="/images/logo.svg">
    @vite('resources/css/app.css')
</head>
<body class="@yield('body')">
<header>
    <a class="brand" href="/"><img src="/images/logo.svg" width="34" alt="">Clipton</a>
    @auth
        <nav>
            <a href="/" @if(request()->routeIs('dashboard')) aria-current="page" @endif>Review</a>
            <a href="/streams" @if(request()->routeIs('streams', 'streams.show')) aria-current="page" @endif>Streams</a>
            <a href="/queue" @if(request()->routeIs('queue')) aria-current="page" @endif>Queue</a>
            <a href="/statistics" @if(request()->routeIs('statistics')) aria-current="page" @endif>Stats</a>
            <a href="/settings" @if(request()->routeIs('settings')) aria-current="page" @endif>Settings</a>
        </nav>
        <form action="/logout" method="post">@csrf<button class="quiet">Sign out</button></form>
    @endauth
</header>
<main>
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @yield('content')
</main>
</body>
</html>
