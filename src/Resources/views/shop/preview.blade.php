{{-- Checkout appearance preview: the tly_pay card of the onepage checkout (shop::checkout.onepage.payment, class lists of Bagisto 2.4 and 2.5 together) in the shop layout, without header, services and footer. The frame runs no script, so the card is plain markup; v-pre keeps it out of the shop Vue app wherever the page is opened directly. --}}
@push('meta')
    <meta name="robots" content="noindex, nofollow">
@endpush

@push('styles')
    <style>{!! \TlyPay\Bagisto\Assets::text('checkout.css') !!} html, body { overflow: hidden !important; }</style>
@endpush

<x-shop::layouts :has-header="false" :has-feature="false" :has-footer="false">
    <x-slot:title>{{ __('tlypay_bg::app.admin.appearance.preview-title') }}</x-slot>

    <div id="tlypay-bg-preview" v-pre style="box-sizing:border-box;max-width:720px;margin:0 auto;padding:16px;">
        <div class="flex flex-wrap gap-7 max-md:gap-4 max-sm:gap-2.5">
            <div class="relative cursor-pointer max-md:max-w-full max-md:flex-auto">
                <input type="radio" name="payment[method]" id="{{ \TlyPay\Bagisto\Checkout\CheckoutView::METHOD_CODE }}" class="peer hidden sr-only" checked>
                <label for="{{ \TlyPay\Bagisto\Checkout\CheckoutView::METHOD_CODE }}" class="icon-radio-unselect peer-checked:icon-radio-select absolute top-5 cursor-pointer text-2xl text-navyBlue ltr:right-5 rtl:left-5"></label>
                <label for="{{ \TlyPay\Bagisto\Checkout\CheckoutView::METHOD_CODE }}" class="block w-[190px] w-47.5 cursor-pointer rounded-xl border border-zinc-200 p-5 max-md:flex max-md:w-full max-md:gap-5 max-md:rounded-lg max-md:ltr:pr-12 max-md:rtl:pl-12 max-sm:gap-4 max-sm:px-4 max-sm:py-2.5 max-sm:ltr:pr-12 max-sm:rtl:pl-12">
                    <img class="max-h-11 max-w-14" src="{{ $row['image'] }}" width="55" height="55" alt="{{ $row['title'] }}" title="{{ $row['title'] }}">
                    <div>
                        <p class="mt-1.5 text-sm font-semibold max-md:mt-1 max-sm:mt-0">{{ $row['title'] }}</p>
                        @if ($row['description'] !== '')
                            <p class="mt-2.5 text-xs font-medium text-zinc-500 max-md:mt-1 max-sm:mt-0">{{ $row['description'] }}</p>
                        @endif
                        @if ($row['icons'] !== [])
                            <div class="tlypay-bg-asset-icons">
                                <span>
                                    @foreach ($row['icons'] as $icon)
                                        <img src="{{ $icon['src'] }}" alt="{{ $icon['alt'] }}" title="{{ $icon['alt'] }}" width="20" height="20">
                                    @endforeach
                                </span>
                            </div>
                        @endif
                    </div>
                </label>
            </div>
        </div>
    </div>
</x-shop::layouts>
