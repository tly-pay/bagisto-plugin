<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use InvalidArgumentException;

/**
 * Public release constants that `tools/package.sh` writes into `src/Config/release.json` of the
 * package archive: the standard site and limits from the shared `TLY_PAY_*` packaging variables, the
 * shared test site (`test_*_origin`) from the fixed `release/test-site.json` of the repository. The
 * current instance carries the Origins of the site chosen in Settings > Advanced (`SiteMode`), so
 * every API call, link and Widget URL follows that choice.
 *
 * The source tree has no release file. A missing or invalid file is an incomplete installation:
 * connection, checkout and notification processing stay unavailable (fail closed), and nothing falls
 * back to a default Origin.
 */
final class Release
{
    public const FILE = __DIR__ . '/Config/release.json';
    public const PLATFORM = 'bagisto';
    /** HTTPS Origins without a path: the standard site, then the shared test site. */
    public const ORIGINS = [
        'api_origin', 'console_origin', 'widget_origin',
        'test_api_origin', 'test_console_origin', 'test_widget_origin',
    ];
    /** Integer constants and their inclusive ranges, mirrored by tools/package.sh. */
    public const LIMITS = [
        'connection_ttl_secs' => [60, 3600],
        'payment_recovery_delay_secs' => [30, 86400],
        'widget_action_timeout_secs' => [5, 120],
    ];
    private const WIDGET_SCRIPT_PATH = '/widget/crypto-pay.js';

    private static ?string $file = null;
    /** @var array<string, string|int>|null The validated packaged values. */
    private static ?array $packaged = null;
    private static bool $loaded = false;
    /** @var (\Closure(): string)|null Reads the stored site; absent outside the host (CLI, verifiers). */
    private static ?\Closure $siteMode = null;

    private function __construct(
        public readonly string $apiOrigin,
        /** The registered TLY Pay app Origin: connection consent page and Payment links. */
        public readonly string $consoleOrigin,
        /** Checkout Origin: Widget script and Hosted Checkout page. */
        public readonly string $widgetOrigin,
        /** Lifetime of a pending account connection. */
        public readonly int $connectionTtlSecs,
        /** Age after which scheduled recovery replays a creating Payment intent. */
        public readonly int $paymentRecoveryDelaySecs,
        /** Deadline for loading and opening the Widget before the Hosted fallback. */
        public readonly int $widgetActionTimeoutSecs,
    ) {}

    /**
     * Returns the packaged release with the Origins of the stored site, or null for an incomplete
     * installation.
     */
    public static function current(): ?self
    {
        if (!self::$loaded) {
            self::$packaged = self::read(self::$file ?? self::FILE);
            self::$loaded = true;
        }
        if (self::$packaged === null) {
            return null;
        }
        $mode = self::$siteMode === null ? SiteMode::STANDARD : SiteMode::resolve((self::$siteMode)());
        return self::site(self::$packaged, $mode);
    }

    /** Sets how the stored site is read; the service provider passes the settings repository. */
    public static function useSiteMode(?callable $mode): void
    {
        self::$siteMode = $mode === null ? null : \Closure::fromCallable($mode);
    }

    /** Points the loader at another release file; tests use a fixture. */
    public static function useFile(?string $file): void
    {
        self::$file = $file;
        self::$loaded = false;
    }

    /** Validates a release file and returns its standard site; packaging checks the archive this way. */
    public static function load(string $file): ?self
    {
        $values = self::read($file);
        return $values === null ? null : self::site($values, SiteMode::STANDARD);
    }

    /** @param array<string, string|int> $values */
    private static function site(array $values, string $mode): self
    {
        $prefix = $mode === SiteMode::TEST ? 'test_' : '';
        return new self($values[$prefix . 'api_origin'], $values[$prefix . 'console_origin'], $values[$prefix . 'widget_origin'],
            $values['connection_ttl_secs'], $values['payment_recovery_delay_secs'], $values['widget_action_timeout_secs']);
    }

    /** @return array<string, string|int>|null */
    private static function read(string $file): ?array
    {
        $raw = is_file($file) ? file_get_contents($file) : false;
        $values = is_string($raw) ? json_decode($raw, true, 4) : null;
        $names = array_merge(self::ORIGINS, array_keys(self::LIMITS));
        if (!is_array($values) || array_is_list($values)) {
            return null;
        }
        $keys = array_keys($values);
        $expected = $names;
        sort($keys);
        sort($expected);
        if ($keys !== $expected) {
            return null;
        }
        foreach (self::ORIGINS as $name) {
            if (!self::origin($values[$name])) {
                return null;
            }
        }
        foreach (self::LIMITS as $name => [$min, $max]) {
            if (!is_int($values[$name]) || $values[$name] < $min || $values[$name] > $max) {
                return null;
            }
        }
        return $values;
    }

    /** The fixed Widget v1 script URL of this release. */
    public function widgetScriptUrl(): string
    {
        return $this->widgetOrigin . self::WIDGET_SCRIPT_PATH;
    }

    /** The exact Hosted Checkout URL `<widget origin>/#payment_id=<id>` of one Payment. */
    public function hostedCheckoutUrl(string $paymentId): string
    {
        return HostedCheckoutUrl::build($this->widgetOrigin, $paymentId);
    }

    /** The Payment detail URL in the merchant's TLY Pay. */
    public function consolePaymentUrl(string $paymentId): string
    {
        if (!Contract::paymentId($paymentId)) {
            throw new InvalidArgumentException('Invalid Payment ID');
        }
        return $this->consoleOrigin . '/payments/detail?resource=payments&ref=' . rawurlencode($paymentId);
    }

    /** The TLY Pay consent page of this platform. */
    public function connectUrl(): string
    {
        return $this->consoleOrigin . '/connect/' . self::PLATFORM;
    }

    /** An exact https Origin with a public host name and nothing after it. */
    private static function origin(mixed $value): bool
    {
        if (!is_string($value) || preg_match('#\Ahttps://[a-z0-9.-]+\z#D', $value) !== 1) {
            return false;
        }
        $host = substr($value, strlen('https://'));
        return filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && filter_var($host, FILTER_VALIDATE_IP) === false
            && str_contains($host, '.');
    }
}
