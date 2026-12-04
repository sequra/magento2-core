<?php

namespace Sequra\Core\Controller\ExpressCheckout;

use Exception;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Webapi\Exception as WebapiException;
use Sequra\Core\Api\ExpressCheckout\SolicitInterface;
use Sequra\Core\Model\ExpressCheckout\RateLimitGuard;

/**
 * Class CartSolicit
 *
 * No login is required: express runs on whatever the session cart already holds, and the
 * express screen collects the address and email the merchant could not supply.
 */
class CartSolicit implements HttpGetActionInterface
{
    use ResponseTrait;

    /**
     * @var RawFactory
     */
    private RawFactory $resultRawFactory;
    /**
     * @var CheckoutSession
     */
    private CheckoutSession $checkoutSession;
    /**
     * @var SolicitInterface
     */
    private SolicitInterface $solicitService;
    /**
     * @var RateLimitGuard
     */
    private RateLimitGuard $rateLimitGuard;

    /**
     * CartSolicit constructor.
     *
     * @param RawFactory $resultRawFactory
     * @param CheckoutSession $checkoutSession
     * @param SolicitInterface $solicitService
     * @param RateLimitGuard $rateLimitGuard
     */
    public function __construct(
        RawFactory $resultRawFactory,
        CheckoutSession $checkoutSession,
        SolicitInterface $solicitService,
        RateLimitGuard $rateLimitGuard
    ) {
        $this->resultRawFactory = $resultRawFactory;
        $this->checkoutSession = $checkoutSession;
        $this->solicitService = $solicitService;
        $this->rateLimitGuard = $rateLimitGuard;
    }

    /**
     * Solicits the Express Checkout order for the current session cart.
     *
     * @return Raw
     */
    public function execute(): Raw
    {
        $result = $this->resultRawFactory->create();
        $this->noStore($result);

        try {
            $this->rateLimitGuard->assertNotThrottled();

            $rawQuoteId = $this->checkoutSession->getQuote()->getId();
            $quoteId = is_scalar($rawQuoteId) ? (string)$rawQuoteId : '';
            if ($quoteId === '') {
                return $result->setHttpResponseCode(WebapiException::HTTP_BAD_REQUEST)->setContents('');
            }

            return $this->jsonAnswer($result, $this->solicitService->solicit($quoteId));
        } catch (Exception $e) {
            return $result
                ->setHttpResponseCode($this->failureCode($e, 'Express Checkout cart solicit'))
                ->setContents('');
        }
    }
}
