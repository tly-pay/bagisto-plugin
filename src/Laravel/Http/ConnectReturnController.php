<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * `GET /tly-pay/connect/return` on the Channel website: forwards `state` and `code` into the admin,
 * where the signed-in administrator's pending authorization completes. It holds no session itself.
 */
final class ConnectReturnController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $state = $request->query('state');
        $code = $request->query('code');
        return redirect()->route('admin.tlypay_bg.connect.complete', [
            'state' => is_string($state) ? substr($state, 0, 64) : '',
            'code' => is_string($code) ? substr($code, 0, 600) : '',
        ]);
    }
}
