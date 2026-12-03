<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $status }} · {{ $message }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font: 1rem/1.5 system-ui, sans-serif; color: #0f172a; }
        main { max-width: 30rem; padding: 1.5rem; text-align: center; }
        h1 { font-size: 1.25rem; margin: 0 0 .5rem; }
        p { margin: 0; }
    </style>
</head>
<body>
<main>
    <h1>{{ $status }}</h1>
    <p>{{ $message }}</p>
</main>
</body>
</html>
