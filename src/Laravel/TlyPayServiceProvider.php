<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use TlyPay\Bagisto\ApiClients;
use TlyPay\Bagisto\Connection\ChannelDirectory;
use TlyPay\Bagisto\Connection\PendingStore;
use TlyPay\Bagisto\Laravel\Console\MaintainCommand;
use TlyPay\Bagisto\Laravel\Http\Admin\ConnectController;
use TlyPay\Bagisto\Laravel\Http\Admin\PageController;
use TlyPay\Bagisto\Laravel\Http\CheckoutController;
use TlyPay\Bagisto\Laravel\Http\ConnectReturnController;
use TlyPay\Bagisto\Laravel\Http\PreviewController;
use TlyPay\Bagisto\Laravel\Http\WebhookController;
use TlyPay\Bagisto\Release;
use TlyPay\Bagisto\Routes;
use TlyPay\Bagisto\Storage\Cipher;
use TlyPay\Bagisto\Storage\Db;
use TlyPay\Bagisto\Storage\SettingsRepository;
use TlyPay\Bagisto\Sync\HostFacts;
use TlyPay\Bagisto\Sync\OrderCancellation;
use TlyPay\Bagisto\Sync\OrderGateway;
use TlyPay\Bagisto\Translator;
use Webkul\Core\Http\Middleware\NoCacheMiddleware;

/**
 * Registers TLY Pay in Bagisto 2.4 (Laravel 12) and 2.5 (Laravel 13): the `tly_pay` payment method and its configuration fields, the
 * Sales > TLY Pay admin menu with ACL, the package tables, views and translations, the public
 * registry routes `/tly-pay/webhook` and `/tly-pay/connect/return`, the shop checkout routes, the
 * admin-only checkout preview, the checkout templates on Bagisto view render events, the
 * cancellation of open Payments when Bagisto cancels an Order and the scheduled maintenance run.
 */
class TlyPayServiceProvider extends ServiceProvider
{
    /** View render events and the package templates they render. */
    public const TEMPLATES = [
        'bagisto.shop.layout.body.after' => 'tlypay_bg::shop.checkout-script',
        'bagisto.shop.checkout.onepage.payment-method.description.before' => 'tlypay_bg::shop.payment-description',
        'bagisto.shop.checkout.onepage.payment-method.description.after' => 'tlypay_bg::shop.payment-icons',
        'bagisto.admin.dashboard.overall_details.before' => 'tlypay_bg::admin.banner',
    ];
    /** Fired by Bagisto's OrderRepository after an Order is cancelled, with the Order. */
    public const ORDER_CANCELLED = 'sales.order.cancel.after';

    public function register(): void
    {
        $config = dirname(__DIR__) . '/Config/';
        $this->mergeConfigFrom($config . 'payment-methods.php', 'payment_methods');
        $this->mergeConfigFrom($config . 'system.php', 'core');
        $this->mergeConfigFrom($config . 'menu.php', 'menu.admin');
        $this->mergeConfigFrom($config . 'acl.php', 'acl');

        $this->app->singleton(Db::class, fn($app) => new LaravelDb($app->make('db')->connection()));
        $this->app->singleton(Cipher::class, fn($app) => new LaravelCipher($app->make('encrypter')));
        $this->app->singleton(PendingStore::class, fn($app) => new CachePendingStore($app->make('cache')->store()));
        $this->app->singleton(ChannelDirectory::class, BagistoChannels::class);
        $this->app->singleton(OrderGateway::class, BagistoOrders::class);
        $this->app->singleton(HostFacts::class, BagistoHost::class);
        $this->app->singleton(ApiClients::class, fn() => new ApiClients());
        $this->app->singleton(Translator::class, fn() => new Translator(
            static fn(string $key, array $params): string => (string) trans('tlypay_bg::' . $key, $params)));
    }

    public function boot(): void
    {
        $resources = dirname(__DIR__) . '/Resources/';
        // Every Origin follows the site chosen in Settings > Advanced.
        Release::useSiteMode(fn(): string => $this->app->make(SettingsRepository::class)->siteMode());
        $this->loadMigrationsFrom(dirname(__DIR__) . '/Database/Migrations');
        $this->loadTranslationsFrom($resources . 'lang', 'tlypay_bg');
        $this->loadViewsFrom($resources . 'views', 'tlypay_bg');
        $this->routes($this->app->make('router'), (string) $this->app->make('config')->get('app.admin_url', 'admin'));

        $views = $this->app->make('view');
        $views->composer('tlypay_bg::shop.payment-description', fn($view) => $view->with('hidden', $this->app->make(ViewData::class)->descriptionHidden()));
        $views->composer('tlypay_bg::shop.payment-icons', fn($view) => $view->with('icons', $this->app->make(ViewData::class)->icons()));
        $views->composer('tlypay_bg::shop.checkout-script', fn($view) => $view->with('config', $this->app->make(ViewData::class)->checkoutConfig()));
        $views->composer('tlypay_bg::admin.banner', fn($view) => $view->with('banner', $this->app->make(ViewData::class)->banner()));

        $events = $this->app->make('events');
        foreach (self::TEMPLATES as $event => $template) {
            $events->listen($event, static fn($manager) => $manager->addTemplate($template));
        }
        $events->listen(self::ORDER_CANCELLED, function ($order): void {
            $this->cancelPayments($order);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([MaintainCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('tlypay-bg:maintain')->everyMinute()->withoutOverlapping();
        });
    }

    /**
     * Cancels the open TLY Pay Payments of an Order Bagisto cancelled. Every outcome is logged; a
     * failure never stops Bagisto, and the merchant can still cancel the Payment in TLY Pay.
     */
    public function cancelPayments(mixed $order): void
    {
        $orderId = is_object($order) ? (int) ($order->id ?? 0) : 0;
        if ($orderId < 1) {
            return;
        }
        $log = $this->app->make('log');
        try {
            $outcomes = $this->app->make(OrderCancellation::class)->cancelForOrder($orderId);
        } catch (\Throwable $err) {
            $log->warning('TLY Pay Payments of cancelled Order ' . $orderId . ' were not cancelled: ' . $err->getMessage());
            return;
        }
        foreach ($outcomes as $paymentId => $outcome) {
            $message = 'TLY Pay Payment ' . $paymentId . ' of cancelled Order ' . $orderId . ': ' . $outcome;
            str_contains($outcome, 'failed') ? $log->warning($message) : $log->info($message);
        }
    }

    /**
     * The Webhook and the connection callback carry their own proof (HMAC, PKCE-bound state) and run
     * without session or CSRF middleware; shop routes use Bagisto's shop stack, admin routes its
     * authenticated admin stack with ACL. The checkout preview is a shop route, so it renders with
     * the shop theme, behind the same admin middleware and ACL; as a POST it carries the CSRF token.
     */
    public function routes(Router $router, string $adminPrefix): void
    {
        $router->post(ltrim(Routes::WEBHOOK_PATH, '/'), WebhookController::class)->name('tlypay_bg.webhook');
        $router->get(ltrim(Routes::CALLBACK_PATH, '/'), ConnectReturnController::class)->name('tlypay_bg.connect.return');

        $router->group(['middleware' => ['web', 'shop']], static function (Router $router): void {
            $router->match(['GET', 'POST'], ltrim(Routes::CHECKOUT_START_PATH, '/'), [CheckoutController::class, 'start'])
                ->name('tlypay_bg.checkout.start');
            $router->get(ltrim(Routes::CHECKOUT_RETURN_PATH, '/'), [CheckoutController::class, 'return'])
                ->name('tlypay_bg.checkout.return');
        });

        $router->group(['middleware' => ['web', 'shop', 'admin', NoCacheMiddleware::class]], static function (Router $router): void {
            $router->post(ltrim(Routes::CHECKOUT_PREVIEW_PATH, '/'), PreviewController::class)->name('tlypay_bg.checkout.preview');
        });

        $router->group(['middleware' => ['web', 'admin', NoCacheMiddleware::class], 'prefix' => $adminPrefix . '/tly-pay'], static function (Router $router): void {
            $router->get('', [PageController::class, 'index'])->name('admin.tlypay_bg.index');
            $router->post('checkout-mode', [PageController::class, 'mode'])->name('admin.tlypay_bg.mode');
            $router->post('checkout-icons', [PageController::class, 'icons'])->name('admin.tlypay_bg.icons');
            $router->post('checkout-icons/sync', [PageController::class, 'iconsSync'])->name('admin.tlypay_bg.icons.sync');
            $router->post('site', [PageController::class, 'site'])->name('admin.tlypay_bg.site');
            $router->post('reconcile', [PageController::class, 'reconcile'])->name('admin.tlypay_bg.reconcile');
            $router->post('connect', [ConnectController::class, 'start'])->name('admin.tlypay_bg.connect.start');
            $router->get('connect/complete', [ConnectController::class, 'complete'])->name('admin.tlypay_bg.connect.complete');
            $router->post('connect/retry', [ConnectController::class, 'retry'])->name('admin.tlypay_bg.connect.retry');
            $router->post('disconnect', [ConnectController::class, 'disconnect'])->name('admin.tlypay_bg.disconnect');
        });
    }
}
