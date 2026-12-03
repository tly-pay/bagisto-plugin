<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Checkout;

use TlyPay\Bagisto\Connection\ConnectionService;
use TlyPay\Bagisto\Release;
use TlyPay\Bagisto\Storage\ConnectionRepository;
use TlyPay\Bagisto\Storage\SettingsRepository;
use TlyPay\Bagisto\Translator;

/**
 * What the Bagisto shop checkout shows for crypto payment: the title (Bagisto's own payment method
 * title, "Crypto payment" without a brand until the merchant changes it), the bundled icons of the
 * coins the merchant selected, the optional sentence naming those coins, and the Widget settings of
 * the embedded checkout.
 */
final class CheckoutView
{
    public const METHOD_CODE = 'tly_pay';
    /** The title of the payment method registration, used until the merchant sets another one. */
    public const DEFAULT_TITLE = 'Crypto payment';
    /** Longest title checkout shows, in characters. */
    public const TITLE_MAX_LENGTH = 40;
    /** Widget close outcomes that send the buyer to the order confirmation. */
    public const PAID_STATUSES = ['paid', 'overpaid'];
    private const ICON_DIR = __DIR__ . '/../Resources/assets/images/coins/';
    /** The payment method card's image: neutral coins, no brand, like the method title. */
    private const METHOD_IMAGE = __DIR__ . '/../Resources/assets/images/method.svg';

    public function __construct(
        private ConnectionRepository $connections,
        private ConnectionService $service,
        private SettingsRepository $settings,
        private Translator $text,
    ) {}

    /**
     * The checkout title for the value of Bagisto's payment method title setting: the merchant's
     * text as entered, within the length limit, or the translated default while the setting is
     * empty or still holds the default.
     */
    public function title(?string $configured = null): string
    {
        $title = self::plainTitle((string) $configured);
        $default = $this->text->get('app.checkout.title');
        return $title === '' || $title === self::DEFAULT_TITLE || $title === $default ? $default : $title;
    }

    /** One line of plain text of at most TITLE_MAX_LENGTH characters; output escapes it. */
    public static function plainTitle(string $title): string
    {
        $line = trim((string) preg_replace('/[\p{Cc}\s]+/u', ' ', mb_scrub($title, 'UTF-8')));
        return trim(mb_substr($line, 0, self::TITLE_MAX_LENGTH, 'UTF-8'));
    }

    /** Whether the Channel may offer crypto payment now: ready for Payments in the cart currency. */
    public function available(string $channelCode, string $currency): bool
    {
        return $this->service->paymentsReady($channelCode, $currency);
    }

    /**
     * The Channel's checkout icon marks: the saved selection, which may be empty, or every mark the
     * Store accepts while none was saved.
     *
     * @return list<string>
     */
    public function selection(string $channelCode): array
    {
        return $this->settings->checkoutIcons($channelCode) ?? CheckoutIcons::acceptedMarks($this->assets($channelCode));
    }

    /**
     * The checkout icons: every selected mark in option order, accepted by the Store or not, as
     * data URIs of the bundled artwork of the mark or the generic coin. `$marks` replaces the saved
     * selection for the preview.
     *
     * @param list<string>|null $marks
     * @return list<array{src: string, alt: string}>
     */
    public function icons(string $channelCode, ?array $marks = null): array
    {
        return array_map(static fn(array $icon): array => ['src' => self::iconUri($icon['mark']), 'alt' => $icon['label']],
            CheckoutIcons::shown($this->assets($channelCode), $marks ?? $this->selection($channelCode)));
    }

    /** Whether the coin names are shown under the title; off unless the merchant switched them on. */
    public function showsCoinNames(string $channelCode): bool
    {
        return $this->settings->checkoutCoinNames($channelCode);
    }

    /**
     * The sentence that names the coins under the title. It always agrees with the icons: the labels
     * of the icons shown, or of the coins the Store accepts while no icon is selected, and the
     * generic sentence while the Store accepts none either.
     *
     * @param list<string>|null $marks
     */
    public function coinNamesText(string $channelCode, ?array $marks = null): string
    {
        $labels = array_column($this->icons($channelCode, $marks), 'alt');
        if ($labels === []) {
            $labels = array_map('strtoupper', CheckoutIcons::acceptedMarks($this->assets($channelCode)));
        }
        return $labels === [] ? $this->text->get('app.checkout.describe-none')
            : $this->text->get('app.checkout.coin-names', ['coins' => $this->listText($labels)]);
    }

    /** The text under the title at checkout: the coin names when the merchant shows them, nothing otherwise. */
    public function description(string $channelCode): string
    {
        return $this->showsCoinNames($channelCode) ? $this->coinNamesText($channelCode) : '';
    }

    /**
     * The payment method row as checkout renders it, for the settings panel and its preview: the
     * method image, the title, the icons and the text under the title ('' when the coin names are
     * off). `$marks` and `$names` replace the saved settings; nothing is saved.
     *
     * @param list<string>|null $marks
     * @return array{image: string, title: string, icons: list<array{src: string, alt: string}>, description: string}
     */
    public function row(string $channelCode, string $configuredTitle, ?array $marks = null, ?bool $names = null): array
    {
        return [
            'image' => self::methodImageUri(),
            'title' => $this->title($configuredTitle),
            'icons' => $this->icons($channelCode, $marks),
            'description' => ($names ?? $this->showsCoinNames($channelCode)) ? $this->coinNamesText($channelCode, $marks) : '',
        ];
    }

    /**
     * The row for a preview request, or null when the request is not one the settings panel sends.
     * `$marks` is the comma separated selection ('' for none) and `$names` is `1` or `0`; a missing
     * value keeps the saved setting.
     *
     * @return array{image: string, title: string, icons: list<array{src: string, alt: string}>, description: string}|null
     */
    public function previewRow(string $channelCode, string $configuredTitle, mixed $marks, mixed $names): ?array
    {
        $selection = null;
        if ($marks !== null) {
            $selection = is_string($marks) ? CheckoutIcons::sanitize($marks === '' ? [] : explode(',', $marks)) : null;
            if ($selection === null) {
                return null;
            }
        }
        if (!in_array($names, [null, '0', '1'], true)) {
            return null;
        }
        return $this->row($channelCode, $configuredTitle, $selection, $names === null ? null : $names === '1');
    }

    /**
     * The joiners of a list of coins in this language ("USDT and USDC", "USDT, USDC, and DAI"); the
     * settings panel script joins with the same ones.
     *
     * @return array{between: string, betweenLastTwo: string, betweenOnlyTwo: string}
     */
    public function listJoiners(): array
    {
        return [
            'between' => $this->text->get('app.checkout.list.between'),
            'betweenLastTwo' => $this->text->get('app.checkout.list.between-last-two'),
            'betweenOnlyTwo' => $this->text->get('app.checkout.list.between-only-two'),
        ];
    }

    /** @param list<string> $items */
    public function listText(array $items): string
    {
        $joiners = $this->listJoiners();
        if (count($items) < 3) {
            return implode($joiners['betweenOnlyTwo'], $items);
        }
        $last = array_pop($items);
        return implode($joiners['between'], $items) . $joiners['betweenLastTwo'] . $last;
    }

    /** The payment method card's image as a data URI. */
    public static function methodImageUri(): string
    {
        return 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents(self::METHOD_IMAGE));
    }

    /** The bundled icon of a mark as a data URI; unknown marks get the generic coin. */
    public static function iconUri(string $mark): string
    {
        $file = self::ICON_DIR . (preg_match('/\A[a-z0-9_]{1,32}\z/D', $mark) === 1 && is_file(self::ICON_DIR . $mark . '.svg')
            ? $mark : 'coin') . '.svg';
        return 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents($file));
    }

    /** @return list<array{symbol: string, name: string, networks: list<string>}> */
    private function assets(string $channelCode): array
    {
        return $this->connections->get($channelCode)['payment_assets'];
    }

    /**
     * The embedded checkout settings for the page script, or null when the Channel uses the hosted
     * page or the installation is incomplete.
     *
     * @return array<string, mixed>|null
     */
    public function widgetConfig(string $channelCode, string $startUrl, string $placeOrderUrl): ?array
    {
        $release = Release::current();
        if ($release === null || $this->settings->checkoutMode($channelCode) !== SettingsRepository::MODE_EMBEDDED) {
            return null;
        }
        return [
            'widgetScript' => $release->widgetScriptUrl(),
            'timeoutMs' => $release->widgetActionTimeoutSecs * 1000,
            'paidStatuses' => self::PAID_STATUSES,
            'startUrl' => $startUrl,
            'placeOrderUrl' => $placeOrderUrl,
            'text' => [
                'closed' => $this->text->get('app.checkout.closed'),
                'continue' => $this->text->get('app.checkout.continue'),
                'hosted' => $this->text->get('app.checkout.hosted-link'),
                'failed' => $this->text->get('app.checkout.start-failed'),
            ],
        ];
    }
}
