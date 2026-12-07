<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PDF Preview | Bookli</title>
    <style>
        body { margin: 0; background: #eef1f5; color: #182231; font: 1rem system-ui, sans-serif; }
        main { max-width: 76rem; margin: auto; padding: 1rem; text-align: center; }
        canvas { display: block; width: 100%; height: auto; margin: 0.75rem auto; background: white; }
        [hidden] { display: none !important; }
    </style>
    @vite('resources/js/pdf-preview.js')
</head>
<body>
    <main id="pdf-preview" data-pdf-url="{{ route('pdf-preview.data', $id, false) }}">
        <p id="pdf-status" role="status">Loading PDF…</p>
        <div id="pdf-pages"></div>
        <noscript>Enable JavaScript to view the PDF on this page.</noscript>
    </main>
</body>
</html>
