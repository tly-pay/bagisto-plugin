<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel\Http\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use TlyPay\Bagisto\Connection\ChannelDirectory;
use TlyPay\Bagisto\Connection\ConnectFlow;
use TlyPay\Bagisto\Connection\ConnectionError;
use TlyPay\Bagisto\Connection\PopupRelay;

/**
 * Start, completion, Retry and Disconnect of the account connection. A flow that runs in the popup
 * the admin page opened (the Settings tab or the page header) ends on a small page that relays the
 * result to that tab and closes. A return without a pending authorization does not know its window:
 * it ends on the same page, and a tab that cannot close goes on to the result itself, so a popup never
 * shows the admin page.
 */
final class ConnectController extends Controller
{
    public function start(Request $request, ConnectFlow $flow, ChannelDirectory $channels): RedirectResponse|View
    {
        $channel = (string) $request->input('channel');
        $popup = $request->input('popup') === '1';
        try {
            return redirect()->away($flow->start($channel, self::admin(), $popup, time()));
        } catch (ConnectionError $err) {
            return self::finish(['result' => $err->publicCode, 'retry' => '', 'popup' => $popup,
                'channel' => array_key_exists($channel, $channels->all()) ? $channel : '']);
        }
    }

    public function complete(Request $request, ConnectFlow $flow): RedirectResponse|View
    {
        $state = $request->query('state');
        $code = $request->query('code');
        return self::finish($flow->complete(is_string($state) ? $state : '', is_string($code) ? $code : '', self::admin(), time()));
    }

    public function retry(Request $request, ConnectFlow $flow): RedirectResponse|View
    {
        $state = $request->input('state');
        return self::finish($flow->retry(is_string($state) ? $state : '', self::admin(), time()));
    }

    public function disconnect(Request $request, ConnectFlow $flow, ChannelDirectory $channels): RedirectResponse
    {
        $channel = (string) $request->input('channel');
        if (!array_key_exists($channel, $channels->all())) {
            return PageController::back('', 'channel_unavailable', ['tab' => 'settings']);
        }
        if ($request->input('confirm') !== '1') {
            return PageController::back($channel, 'disconnect_unconfirmed', ['tab' => 'settings']);
        }
        $flow->disconnect($channel);
        return PageController::back($channel, 'disconnected', ['tab' => 'settings']);
    }

    /** @param array{result: string, retry: string, popup: bool|null, channel: string} $outcome */
    private static function finish(array $outcome): RedirectResponse|View
    {
        $url = route('admin.tlypay_bg.index', array_filter(['channel' => $outcome['channel'], 'tab' => 'settings',
            'result' => $outcome['result'], 'retry' => $outcome['retry']], static fn(string $v): bool => $v !== ''));
        if ($outcome['popup'] === false) {
            return redirect()->to($url);
        }
        return view('tlypay_bg::admin.popup', ['popup' => PopupRelay::resultPage($outcome['result'] === 'saved', $url,
            $outcome['popup'] === null)]);
    }

    private static function admin(): int
    {
        return (int) auth()->guard('admin')->id();
    }
}
