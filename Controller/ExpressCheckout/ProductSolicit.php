<?php

namespace Sequra\Core\Controller\ExpressCheckout;

use Exception;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Sequra\Core\Api\ExpressCheckout\ProductSolicitInterface;
use Sequra\Core\Model\ExpressCheckout\RateLimitGuard;

/**
 * Class ProductSolicit
 *
 * No login is required: the temporary quote is built for whoever is browsing, guest or customer,
 * and the express screen collects the address and email the merchant could not supply.
 */
class ProductSolicit implements HttpGetActionInterface
{
    use ResponseTrait;

    /**
     * @var HttpRequest
     */
    private HttpRequest $request;
    /**
     * @var RawFactory
     */
    private RawFactory $resultRawFactory;
    /**
     * @var ProductSolicitInterface
     */
    private ProductSolicitInterface $solicitService;
    /**
     * @var RateLimitGuard
     */
    private RateLimitGuard $rateLimitGuard;

    /**
     * ProductSolicit constructor.
     *
     * @param HttpRequest $request
     * @param RawFactory $resultRawFactory
     * @param ProductSolicitInterface $solicitService
     * @param RateLimitGuard $rateLimitGuard
     */
    public function __construct(
        HttpRequest $request,
        RawFactory $resultRawFactory,
        ProductSolicitInterface $solicitService,
        RateLimitGuard $rateLimitGuard
    ) {
        $this->request = $request;
        $this->resultRawFactory = $resultRawFactory;
        $this->solicitService = $solicitService;
        $this->rateLimitGuard = $rateLimitGuard;
    }

    /**
     * Solicits the Express Checkout order for the query-string add-to-cart data.
     *
     * @return Raw
     */
    public function execute(): Raw
    {
        $result = $this->resultRawFactory->create();
        $this->noStore($result);

        try {
            // Before the temporary quote is built, so a throttled shopper builds none.
            $this->rateLimitGuard->assertNotThrottled();

            return $this->jsonAnswer($result, $this->solicitService->solicit($this->request->getParams()));
        } catch (Exception $e) {
            return $result
                ->setHttpResponseCode($this->failureCode($e, 'Express Checkout product solicit'))
                ->setContents('');
        }
    }
}
