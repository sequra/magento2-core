<?php

namespace Sequra\Core\Model\Comeback;

use Magento\Framework\Encryption\EncryptorInterface;

class ReturnToken
{
    public const PARAM_CART_ID = 'cartId';
    public const PARAM_TOKEN = 'token';

    private const HASH_PREFIX = 'sequra_comeback|';

    /**
     * @var EncryptorInterface
     */
    private EncryptorInterface $encryptor;

    /**
     * @param EncryptorInterface $encryptor
     */
    public function __construct(EncryptorInterface $encryptor)
    {
        $this->encryptor = $encryptor;
    }

    /**
     * Builds the return token bound to the cart.
     *
     * @param string $cartId
     *
     * @return string
     */
    public function forCartId(string $cartId): string
    {
        return $this->encryptor->hash(self::HASH_PREFIX . $cartId);
    }

    /**
     * Tells whether the token was issued for the cart.
     *
     * @param string $cartId
     * @param string $token
     *
     * @return bool
     */
    public function matches(string $cartId, string $token): bool
    {
        return hash_equals($this->forCartId($cartId), $token);
    }
}
