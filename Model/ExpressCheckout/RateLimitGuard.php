<?php

namespace Sequra\Core\Model\ExpressCheckout;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Store\Model\StoreManagerInterface;
use SeQura\Core\BusinessLogic\AdminAPI\Response\Response;
use SeQura\Core\BusinessLogic\CheckoutAPI\CheckoutAPI;
use SeQura\Core\BusinessLogic\CheckoutAPI\ExpressCheckout\Controller\ExpressCheckoutController;
use SeQura\Core\BusinessLogic\CheckoutAPI\ExpressCheckout\Responses\ExpressCheckoutThrottledResponse;

/**
 * Class RateLimitGuard
 *
 * Refuses an Express Checkout request up front once integration-core's throttle is spent, before
 * the endpoint builds or changes anything. The check counts nothing: core counts a request only
 * when it solicits or updates a cart.
 */
class RateLimitGuard
{
    public const HTTP_TOO_MANY_REQUESTS = 429;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * RateLimitGuard constructor.
     *
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(StoreManagerInterface $storeManager)
    {
        $this->storeManager = $storeManager;
    }

    /**
     * Throws unless core lets the request through.
     *
     * Neither refusal is logged: the endpoints answer a WebapiException with its own status, and
     * core has already logged an unsuccessful answer of its own.
     *
     * @return void
     *
     * @throws WebapiException HTTP 429 when throttled, HTTP 500 when core could not tell.
     * @throws NoSuchEntityException When the request's store cannot be resolved.
     */
    public function assertNotThrottled(): void
    {
        /** @var ExpressCheckoutController $controller */
        $controller = CheckoutAPI::get()->expressCheckout($this->getRequestStoreId());
        /** @var Response $response */
        $response = $controller->checkRateLimit();

        if ($response instanceof ExpressCheckoutThrottledResponse) {
            throw new WebapiException(
                __('Too many SeQura Express Checkout requests.'),
                0,
                self::HTTP_TOO_MANY_REQUESTS
            );
        }

        if (!$response->isSuccessful()) {
            throw new WebapiException(
                __('SeQura Express Checkout could not be started.'),
                0,
                WebapiException::HTTP_INTERNAL_ERROR
            );
        }
    }

    /**
     * The id of the store the request runs in.
     *
     * @return string
     *
     * @throws NoSuchEntityException When the request's store cannot be resolved.
     */
    public function getRequestStoreId(): string
    {
        $storeId = $this->storeManager->getStore()->getId();

        return is_scalar($storeId) ? (string)$storeId : '';
    }
}
