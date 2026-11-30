<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 28mm 20mm 24mm 20mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5pt; line-height: 1.6; color: #1c1a15; }
        header { border-bottom: 2px solid #c2a068; padding-bottom: 10px; margin-bottom: 18px; }
        .company { font-size: 9pt; letter-spacing: 1.5px; text-transform: uppercase; color: #8c6b3b; margin: 0; }
        h1.title { font-size: 22pt; margin: 4px 0 6px; color: #0b1017; }
        .meta { font-size: 9pt; color: #5c5548; margin: 0; }
        .content h1 { font-size: 15pt; color: #0b1017; margin: 20px 0 8px; }
        .content h2 { font-size: 13pt; color: #0b1017; margin: 18px 0 6px; }
        .content h3 { font-size: 11.5pt; color: #0b1017; margin: 14px 0 4px; }
        .content p { margin: 0 0 9px; }
        .content ul, .content ol { margin: 0 0 10px 18px; padding: 0; }
        .content li { margin-bottom: 4px; }
        .content a { color: #8c6b3b; }
        .content blockquote { margin: 10px 0; padding: 6px 12px; border-left: 3px solid #c2a068; background: #faf9f6; color: #454037; }
        .content table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        .content th, .content td { border: 1px solid #e6e2d6; padding: 5px 7px; text-align: left; }
        .content hr { border: 0; border-top: 1px solid #e6e2d6; margin: 16px 0; }
        footer { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 8pt; color: #7f7763; border-top: 1px solid #e6e2d6; padding-top: 4px; }
    </style>
</head>
<body>
    <footer>
        {{ $companyName }} · {{ $title }}@if($version) · Version {{ $version }}@endif · {{ $sourceUrl }}
    </footer>

    <header>
        <p class="company">{{ $companyName }}</p>
        <h1 class="title">{{ $title }}</h1>
        <p class="meta">
            @if($version)Version {{ $version }}@endif
            @if($version && $effectiveDate) · @endif
            @if($effectiveDate)Effective {{ $effectiveDate }}@endif
        </p>
    </header>

    <div class="content">
        {!! $html !!}
    </div>
</body>
</html>
