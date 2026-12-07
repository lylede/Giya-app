{{--
    The Pilgrim Certificate (App\Support\Certificate): one landscape sheet.
    Pilgrims print it or save it as a PDF from the browser; the admin sees
    the same page with sample details as the template preview.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $c['heading'] }}: {{ $c['name'] }}</title>
<style>
@include('rewards.certificate-style')
</style>
</head>
<body @class(['is-embed' => request()->boolean('embed')])>
    @unless (request()->boolean('embed'))
    <div class="bar">
        <button type="button" onclick="window.print()">{{ __('giya.cert.print') }}</button>
        <a href="{{ $preview ? route('admin.certificate') : route('profile.stamps') }}">{{ $preview ? 'Back to the template' : __('giya.cert.back') }}</a>
        <p class="note">{{ __('giya.cert.hint') }}</p>
    </div>
    @endunless
    <div class="wrap">
        @include('rewards.certificate-sheet')
    </div>
</body>
</html>
