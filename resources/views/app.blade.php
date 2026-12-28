<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <title>Attendly</title>
        <meta name="description" content="Attendance, leave, payslips and documents for employees.">
        <meta name="theme-color" content="#111827">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="Attendly">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="icon" type="image/svg+xml" href="/icons/icon.svg">
        <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
        <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
        {{-- Shown until the app starts, so it does not open on a blank page. --}}
        <style>
            .app-splash { min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 16px; background: #f8fafc; color: #111827; font: 600 1.25rem 'Segoe UI', Roboto, sans-serif; }
            .app-splash img { width: 84px; height: 84px; }
        </style>
        @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    </head>
    <body>
        <div id="root"><div class="app-splash"><img src="/icons/icon-192.png" alt=""><span>Attendly</span></div></div>
        <noscript>Attendly needs JavaScript. Please turn it on in your browser.</noscript>
    </body>
</html>
