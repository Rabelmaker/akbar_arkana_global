<!doctype html>
<html lang="id" class="light-style">
<head><link rel="icon" type="image/svg+xml" href="/branding/rejify/icon.svg"><link rel="apple-touch-icon" href="/branding/rejify/icon-192.png">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>rejify</title>
    <meta name="robots" content="noindex,nofollow">
    <script>
        (() => {
            const dark = localStorage.getItem('kasiraja.theme') === 'dark';
            document.documentElement.classList.replace('light-style', dark ? 'dark-style' : 'light-style');
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
            document.documentElement.lang = localStorage.getItem('kasiraja.locale') === 'en' ? 'en' : 'id';
        })();
    </script>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap">
    <link rel="stylesheet" href="/materialize/fonts/remixicon/remixicon.css">
    <link rel="stylesheet" href="/materialize/libs/apex-charts/apex-charts.css">
    <script defer id="materialize-apexcharts" src="/materialize/libs/apex-charts/apexcharts.js"></script>
    @vite('resources/js/app.ts')
</head>
<body><div id="app"></div></body>
</html>

