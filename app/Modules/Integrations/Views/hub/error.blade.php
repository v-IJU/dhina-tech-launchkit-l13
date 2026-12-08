<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title ?? __('Connection problem') }}</title>
    <style>
        body {
            font-family: system-ui, sans-serif;
            background: #f4f6fb;
            color: #1f2937;
            display: grid;
            place-items: center;
            min-height: 100vh;
            margin: 0
        }

        main {
            background: #fff;
            border-radius: 14px;
            padding: 32px 36px;
            max-width: 480px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, .06)
        }

        h1 {
            font-size: 20px;
            margin: 0 0 10px
        }

        p {
            color: #4b5563;
            line-height: 1.6
        }
    </style>
</head>

<body>
    <main>
        <h1>{{ $title ?? __("We couldn't finish connecting") }}</h1>
        <p>{{ $message }}</p>
        @unless (isset($title))
            <p>{!! __('Close this tab, go back to the admin panel and click <strong>Connect</strong> again.') !!}</p>
        @endunless
    </main>
</body>

</html>
