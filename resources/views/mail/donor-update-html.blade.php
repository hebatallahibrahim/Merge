<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:24px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.55;color:#1f2328;">
    {{-- Cleaned in DonorEmailBody::toHtml before it gets here. --}}
    {!! $html !!}
    @if ($links !== [])
        <p>
            @foreach ($links as $link)
                <a href="{{ $link['url'] }}">{{ $link['name'] }}</a><br>
            @endforeach
        </p>
    @endif
</body>
</html>
