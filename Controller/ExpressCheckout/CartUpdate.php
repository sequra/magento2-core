<?php

namespace Sequra\Core\Controller\ExpressCheckout;

use Exception;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Webapi\Exception as WebapiException;
use SeQura\Core\BusinessLogic\AdminAPI\Response\Response;
use SeQura\Core\BusinessLogic\CheckoutAPI\CheckoutAPI;
use SeQura\Core\BusinessLogic\CheckoutAPI\ExpressCheckout\Controller\ExpressCheckoutController;
use SeQura\Core\BusinessLogic\CheckoutAPI\ExpressCheckout\Requests\ExpressCheckoutCartUpdateRequest;
use SeQura\Core\BusinessLogic\CheckoutAPI\ExpressCheckout\Responses\ExpressCheckoutCartUpdateRejectedResponse;
use SeQura\Core\BusinessLogic\CheckoutAPI\ExpressCheckout\Responses\ExpressCheckoutCartUpdateResponse;
use SeQura\Core\BusinessLogic\CheckoutAPI\ExpressCheckout\Responses\ExpressCheckoutThrottledResponse;
use Sequra\Core\Model\Config\PaymentMethodStatus;
use Sequra\Core\Model\ExpressCheckout\RateLimitGuard;

/**
 * Class CartUpdate
 *
 * Express Checkout cart-update endpoint: the other half of the Cart Summary round trip. The
 * checkout-form posts a `Sequra.cartUpdate` message to the host page whenever the shopper saves
 * an address, picks a carrier or saves an email; the script CartSummaryFormDecorator injects
 * relays it here with the flow token its own solicit minted, and integration-core validates the
 * change, applies it to the cart that token names and answers with the refreshed cart data.
 *
 * CSRF: this is a state-changing frontend POST and is validated. The injected script sends the
 * session form key minted server-side alongside the payload, which is what
 * Magento\Framework\Data\Form\FormKey\Validator checks. CsrfAwareActionInterface is implemented
 * only to shape the rejection, never to skip it: validateForCsrf() returns null so that default
 * check still decides, while createCsrfValidationException() replaces Magento's 302-to-referer
 * with a JSON 403. The redirect would otherwise reach the injected script's fetch as an ok
 * response carrying HTML, which parses as a failure the shopper never sees.
 *
 * No login is required: core resolves the cart from the token against this session's map, so a
 * guest updates their own express cart exactly as a logged in customer does.
 */
class CartUpdate implements HttpPostActionInterface, CsrfAwareActionInterface
{
    use ResponseTrait;

    private const HTTP_NOT_ELIGIBLE = 422;

    /**
     * HTTP status of each reason core rejects a cart update for.
     */
    private const REJECTION_CODES = [
        ExpressCheckoutCartUpdateRejectedResponse::REASON_INVALID_REQUEST => WebapiException::HTTP_BAD_REQUEST,
        ExpressCheckoutCartUpdateRejectedResponse::REASON_CART_UNAVAILABLE => WebapiException::HTTP_BAD_REQUEST,
        ExpressCheckoutCartUpdateRejectedResponse::REASON_NOT_ELIGIBLE => self::HTTP_NOT_ELIGIBLE,
    ];

    /**
     * @var HttpRequest
     */
    private HttpRequest $request;
    /**
     * @var JsonFactory
     */
    private JsonFactory $resultJsonFactory;
    /**
     * @var RateLimitGuard
     */
    private RateLimitGuard $rateLimitGuard;
    /**
     * @var PaymentMethodStatus
     */
    private PaymentMethodStatus $paymentMethodStatus;

    /**
     * CartUpdate constructor.
     *
     * @param HttpRequest $request
     * @param JsonFactory $resultJsonFactory
     * @param RateLimitGuard $rateLimitGuard
     * @param PaymentMethodStatus $paymentMethodStatus
     */
    public function __construct(
        HttpRequest $request,
        JsonFactory $resultJsonFactory,
        RateLimitGuard $rateLimitGuard,
        PaymentMethodStatus $paymentMethodStatus
    ) {
        $this->request = $request;
        $this->resultJsonFactory = $resultJsonFactory;
        $this->rateLimitGuard = $rateLimitGuard;
        $this->paymentMethodStatus = $paymentMethodStatus;
    }

    /**
     * Hands the shopper's change to integration-core and answers with the refreshed cart data.
     *
     * The flow token and the payload go through as posted: core owns their validation. Bodies other
     * than the 200 are empty, and core logs its own unsuccessful answers.
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();
        $this->noStore($result);

        try {
            $this->rateLimitGuard->assertNotThrottled();

            if (!$this->paymentMethodStatus->isActive()) {
                return $result->setHttpResponseCode(self::HTTP_NOT_ELIGIBLE)->setData([]);
            }

            /** @var ExpressCheckoutController $controller */
            $controller = CheckoutAPI::get()->expressCheckout($this->rateLimitGuard->getRequestStoreId());
            /** @var Response $response */
            $response = $controller->updateCart(new ExpressCheckoutCartUpdateRequest(
                $this->request->getParam('flow_token'),
                $this->request->getParam('payload')
            ));

            if ($response instanceof ExpressCheckoutCartUpdateResponse) {
                return $result->setData($response->toArray());
            }

            return $result->setHttpResponseCode($this->rejectionCode($response))->setData([]);
        } catch (Exception $e) {
            return $result
                ->setHttpResponseCode($this->failureCode($e, 'Express Checkout cart update'))
                ->setData([]);
        }
    }

    /**
     * The HTTP status of an answer from core that is not the refreshed cart data.
     *
     * Throttled is told apart first: it is unsuccessful too.
     *
     * @param Response $response
     *
     * @return int
     */
    private function rejectionCode(Response $response): int
    {
        if ($response instanceof ExpressCheckoutThrottledResponse) {
            return RateLimitGuard::HTTP_TOO_MANY_REQUESTS;
        }

        if ($response instanceof ExpressCheckoutCartUpdateRejectedResponse) {
            return self::REJECTION_CODES[$response->getReason()] ?? WebapiException::HTTP_INTERNAL_ERROR;
        }

        return WebapiException::HTTP_INTERNAL_ERROR;
    }

    /**
     * Answers a failed form-key check with a JSON 403 instead of Magento's redirect to the referer.
     *
     * @param RequestInterface $request
     *
     * @return InvalidRequestException|null
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        $result = $this->resultJsonFactory->create();
        $this->noStore($result);

        return new InvalidRequestException($result->setHttpResponseCode(403)->setData([]));
    }

    /**
     * Defers to Magento's default form-key validation.
     *
     * @param RequestInterface $request
     *
     * @return bool|null
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return null;
    }
}
