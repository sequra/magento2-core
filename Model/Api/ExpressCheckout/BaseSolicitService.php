<?php

namespace Sequra\Core\Model\Api\ExpressCheckout;

use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Webapi\Exception as WebapiException;
use SeQura\Core\BusinessLogic\CheckoutAPI\CheckoutAPI;
use SeQura\Core\BusinessLogic\CheckoutAPI\ExpressCheckout\Controller\ExpressCheckoutController;
use SeQura\Core\BusinessLogic\CheckoutAPI\ExpressCheckout\Responses\ExpressCheckoutCartSummaryResponse;
use SeQura\Core\BusinessLogic\CheckoutAPI\ExpressCheckout\Responses\ExpressCheckoutThrottledResponse;
use SeQura\Core\BusinessLogic\CheckoutAPI\ExpressCheckout\Responses\ExpressCheckoutUnavailableResponse;
use Sequra\Core\Model\Api\CartProvider\CartProvider;
use Sequra\Core\Model\Config\PaymentMethodStatus;
use Sequra\Core\Model\ExpressCheckout\QuoteShippingResolver;
use Sequra\Core\Model\ExpressCheckout\RateLimitGuard;

class BaseSolicitService
{
    /**
     * HTTP status of a shopper who cannot use Express Checkout: an inactive payment method, an
     * unsupported delivery country or an address no carrier serves. The storefront shows it as
     * "not available" rather than as a server error.
     */
    private const HTTP_NOT_ELIGIBLE = 422;

    /**
     * @var CartProvider
     */
    private CartProvider $cartProvider;
    /**
     * @var QuoteShippingResolver
     */
    private QuoteShippingResolver $shippingResolver;
    /**
     * @var FormKey
     */
    private FormKey $formKey;
    /**
     * @var PaymentMethodStatus
     */
    private PaymentMethodStatus $paymentMethodStatus;

    /**
     * BaseSolicitService constructor.
     *
     * @param CartProvider $cartProvider
     * @param QuoteShippingResolver $shippingResolver
     * @param FormKey $formKey
     * @param PaymentMethodStatus $paymentMethodStatus
     */
    public function __construct(
        CartProvider $cartProvider,
        QuoteShippingResolver $shippingResolver,
        FormKey $formKey,
        PaymentMethodStatus $paymentMethodStatus
    ) {
        $this->cartProvider = $cartProvider;
        $this->shippingResolver = $shippingResolver;
        $this->formKey = $formKey;
        $this->paymentMethodStatus = $paymentMethodStatus;
    }

    /**
     * Refuses the request as not eligible when the payment method is inactive in the store.
     *
     * Callers that build a temporary cart call it first, so nothing is written for a disabled method.
     *
     * @return void
     *
     * @throws WebapiException If the payment method is inactive (HTTP 422)
     */
    public function assertPaymentMethodActive(): void
    {
        if (!$this->paymentMethodStatus->isActive()) {
            throw $this->notEligible();
        }
    }

    /**
     * Solicits the Cart Summary for the cart and returns it.
     *
     * @param string $cartId Cart ID to solicit the Express Checkout order for
     *
     * @return mixed[]
     *
     * @throws WebapiException 422 when the shopper is not eligible, 429 when throttled, 500 when
     *                         SeQura could not answer.
     * @throws LocalizedException If the quote cannot be prepared.
     */
    public function solicit(string $cartId): array
    {
        $this->assertPaymentMethodActive();

        $quote = $this->cartProvider->getQuote($cartId);

        if (!$this->shippingResolver->resolve($quote)) {
            throw $this->notEligible();
        }

        /** @var ExpressCheckoutController $controller */
        $controller = CheckoutAPI::get()->expressCheckout((string)$quote->getStore()->getId());
        $response = $controller->solicitCartSummary($cartId);

        if ($response instanceof ExpressCheckoutThrottledResponse) {
            throw new WebapiException(
                __('Too many SeQura Express Checkout requests.'),
                0,
                RateLimitGuard::HTTP_TOO_MANY_REQUESTS
            );
        }

        if ($response instanceof ExpressCheckoutUnavailableResponse) {
            throw $this->notEligible();
        }

        if (!$response instanceof ExpressCheckoutCartSummaryResponse) {
            throw new WebapiException(
                __('SeQura Express Checkout could not be started.'),
                0,
                WebapiException::HTTP_INTERNAL_ERROR
            );
        }

        return array_merge($response->toArray(), [
            'updateUrl' => $quote->getStore()->getUrl('sequra/expresscheckout/cartupdate'),
            'csrf' => ['name' => 'form_key', 'value' => $this->formKey->getFormKey()],
        ]);
    }

    /**
     * Builds the HTTP 422 exception the storefront turns into the inline
     * "SeQura is not available for your account" message.
     *
     * @return WebapiException
     */
    private function notEligible(): WebapiException
    {
        return new WebapiException(
            __('SeQura Express Checkout is not available for this account.'),
            0,
            self::HTTP_NOT_ELIGIBLE
        );
    }
}
