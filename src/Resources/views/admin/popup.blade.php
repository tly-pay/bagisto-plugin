<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('tlypay_bg::app.admin.popup.title') }}</title>
</head>
<body style="font-family: system-ui, sans-serif; margin: 40px; color: #1f2937;">
    <p>{{ $popup['saved'] ? __('tlypay_bg::app.admin.popup.saved') : __('tlypay_bg::app.admin.popup.failed') }}</p>
    <p><a href="{{ $popup['result_url'] }}">{{ __('tlypay_bg::app.admin.popup.return') }}</a></p>
    <p>{{ __('tlypay_bg::app.admin.popup.close') }}</p>
    <script type="application/json" id="tlypay-bg-popup-result">{!! \TlyPay\Bagisto\Assets::json($popup) !!}</script>
    <script>
        (function () {
            var popup = JSON.parse(document.getElementById('tlypay-bg-popup-result').textContent);
            try { new BroadcastChannel(popup.channel_name).postMessage(popup.payload); } catch (e) {}
            try { localStorage.setItem(popup.storage_key, JSON.stringify(Object.assign({ at: Date.now() }, popup.payload))); } catch (e) {}
            try { window.close(); } catch (e) {}
            @if ($popup['unknown_window'])
            setTimeout(function () { window.location.replace(popup.result_url); }, 400);
            @endif
        }());
    </script>
</body>
</html>
