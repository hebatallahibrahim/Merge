<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $attachment->original_name }}</title>
    @if ($favicon = filament()->getPanel('crs')->getFavicon())
        <link rel="icon" href="{{ $favicon }}">
    @endif
    <style>
        body {
            display: flex;
            flex-direction: column;
            height: 100vh;
            height: 100dvh;
            margin: 0;
            color: #171717;
            background: #f7f7f7;
            font: 0.875rem system-ui, sans-serif;
        }

        header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.625rem 1rem;
            border-bottom: 1px solid #e5e5e5;
            background: #fff;
        }

        header strong {
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
        }

        header a {
            flex: none;
            color: #594500;
        }

        iframe {
            flex: 1;
            width: 100%;
            min-height: 0;
            border: 0;
        }
    </style>
    @if ($kind === 'excel')
        @vite('resources/js/crs/attachment-workbook.js')
    @endif
</head>
<body>
    <header>
        <strong title="{{ $attachment->original_name }}">{{ $attachment->original_name }}</strong>
        <a href="{{ $attachment->downloadUrl() }}">Download {{ $kind === 'pdf' ? 'PDF' : 'Excel' }}</a>
    </header>
    @if ($kind === 'pdf')
        <iframe src="{{ $attachment->previewUrl() }}" title="Preview of {{ $attachment->original_name }}"></iframe>
    @else
        @include('crs.program-comments.spreadsheet-preview')
    @endif
</body>
</html>
