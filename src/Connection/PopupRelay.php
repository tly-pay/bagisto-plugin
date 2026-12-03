<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Connection;

/**
 * Names shared by the Connect popup, its result page and the admin page script that receives the
 * result through BroadcastChannel or localStorage.
 */
final class PopupRelay
{
    public const WINDOW_NAME = 'tlypay-bg-connect';
    public const CHANNEL = 'tlypay-bg-connect';
    public const STORAGE_KEY = 'tlypay-bg-connect-result';
    public const MESSAGE_TYPE = 'tlypay-bg-connect-result';
    public const FEATURES = 'popup,width=520,height=720';

    /** @return array<string, string> Settings of the admin page script. */
    public static function scriptConfig(): array
    {
        return ['windowName' => self::WINDOW_NAME, 'channel' => self::CHANNEL, 'storageKey' => self::STORAGE_KEY,
            'messageType' => self::MESSAGE_TYPE, 'features' => self::FEATURES];
    }

    /**
     * The result page data for one outcome URL. With an unknown window (a return without a pending
     * authorization) a tab that cannot close goes on to the outcome URL itself.
     *
     * @return array<string, mixed>
     */
    public static function resultPage(bool $saved, string $resultUrl, bool $unknownWindow = false): array
    {
        return ['saved' => $saved, 'result_url' => $resultUrl, 'channel_name' => self::CHANNEL, 'storage_key' => self::STORAGE_KEY,
            'unknown_window' => $unknownWindow, 'payload' => ['type' => self::MESSAGE_TYPE, 'url' => $resultUrl]];
    }
}
