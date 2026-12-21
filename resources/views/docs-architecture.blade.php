<!DOCTYPE html>
<html lang="it" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KESTREL — Lead & Audit B2B Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen font-sans">
    <div class="max-w-7xl mx-auto px-4 py-8 space-y-8">
        @include('partials.top-header')
        @include('partials.top-header')

        <div class="flex flex-wrap items-center justify-between gap-3 bg-slate-900 border border-slate-800 rounded-xl px-5 py-3.5">
            <div class="flex items-center gap-2.5 text-xs text-slate-300">
                <i class="fa-solid fa-book-open text-amber-400"></i>
                <span>Manuale Tecnico &amp; Logica Applicativa (PIPELINE_ARCHITECTURE.md)</span>
            </div>
            <a href="/docs/api" target="_blank" class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-white text-xs font-bold shadow transition">
                <i class="fa-solid fa-code"></i> Apri OpenAPI / Swagger (/docs/api)
            </a>
        </div>

        <article class="bg-slate-900 border border-slate-800 rounded-xl p-6 md:p-8 shadow-xl space-y-4 text-sm text-slate-300 leading-relaxed [&_h1]:text-2xl [&_h1]:font-extrabold [&_h1]:text-emerald-400 [&_h1]:mb-4 [&_h2]:text-lg [&_h2]:font-bold [&_h2]:text-cyan-400 [&_h2]:mt-6 [&_h2]:mb-2 [&_h2]:border-b [&_h2]:border-slate-800 [&_h2]:pb-1.5 [&_h3]:text-base [&_h3]:font-bold [&_h3]:text-amber-300 [&_h3]:mt-4 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:space-y-1.5 [&_ol]:list-decimal [&_ol]:pl-5 [&_ol]:space-y-1.5 [&_strong]:text-white [&_code]:bg-slate-950 [&_code]:text-emerald-300 [&_code]:px-1.5 [&_code]:py-0.5 [&_code]:rounded [&_hr]:border-slate-800 [&_hr]:my-6">
            {!! $htmlContent !!}
        </article>
    </div>
</body>
</html>
