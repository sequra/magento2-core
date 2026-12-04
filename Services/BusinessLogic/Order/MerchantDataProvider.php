<?php

namespace Sequra\Core\Services\BusinessLogic\Order;

use Magento\Framework\UrlInterface;
use SeQura\Core\BusinessLogic\Domain\Integration\Order\MerchantDataProviderInterface;
use SeQura\Core\BusinessLogic\Domain\Order\Models\OrderRequest\Options;
use Sequra\Core\Model\Comeback\ReturnToken;

class MerchantDataProvider implements MerchantDataProviderInterface
{
    /**
     * @var UrlInterface
     */
    private UrlInterface $urlBuilder;

    /**
     * @var ReturnToken
     */
    private ReturnToken $returnToken;

    /**
     * @param UrlInterface $urlBuilder
     * @param ReturnToken $returnToken
     */
    public function __construct(UrlInterface $urlBuilder, ReturnToken $returnToken)
    {
        $this->urlBuilder = $urlBuilder;
        $this->returnToken = $returnToken;
    }

    /**
     * Returns approved callback
     *
     * @return ?string
     */
    public function getApprovedCallback(): ?string
    {
        return null;
    }

    /**
     * Returns rejected callback
     *
     * @return ?string
     */
    public function getRejectedCallback(): ?string
    {
        return null;
    }

    /**
     * Returns part payment details
     *
     * @return ?string
     */
    public function getPartPaymentDetailsGetter(): ?string
    {
        return null;
    }

    /**
     * Returns notify url
     *
     * @return ?string
     */
    public function getNotifyUrl(): ?string
    {
        return $this->urlBuilder->getUrl('sequra/webhook');
    }

    /**
     * Returns return url for given cart id
     *
     * @param string $cartId
     *
     * @return ?string
     */
    public function getReturnUrlForCartId(string $cartId): ?string
    {
        return $this->urlBuilder->getUrl('sequra/comeback', [
            ReturnToken::PARAM_CART_ID => $cartId,
            ReturnToken::PARAM_TOKEN => $this->returnToken->forCartId($cartId),
        ]);
    }

    /**
     * Returns edit url
     *
     * @return ?string
     */
    public function getEditUrl(): ?string
    {
        return null;
    }

    /**
     * Returns abort url
     *
     * @return ?string
     */
    public function getAbortUrl(): ?string
    {
        return null;
    }

    /**
     * Returns approved url
     *
     * @return ?string
     */
    public function getApprovedUrl(): ?string
    {
        return null;
    }

    /**
     * Returns options
     *
     * None, for every flow: integration-core declares `addresses_may_be_missing` on the Express
     * Checkout create-order request itself, and regular checkout keeps SeQura's server-side refusal
     * of an order whose address block arrived broken or empty.
     *
     * @return Options|null
     */
    public function getOptions(): ?Options
    {
        return null;
    }

    /**
     * Returns events webhook url
     *
     * @return string
     */
    public function getEventsWebhookUrl(): string
    {
        return $this->urlBuilder->getUrl('sequra/webhook');
    }

    /**
     * Returns notifications parameters for cart id
     *
     * @param string $cartId
     *
     * @return string[]
     */
    public function getNotificationParametersForCartId(string $cartId): array
    {
        return ['cartId' => $cartId];
    }

    /**
     * Returns events webhook parameters for cart id
     *
     * @param string $cartId
     *
     * @return string[]
     */
    public function getEventsWebhookParametersForCartId(string $cartId): array
    {
        return ['cartId' => $cartId];
    }
}
