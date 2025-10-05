<?php

namespace MaxMage\AgenticCommerce\Model\Security;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class SignatureVerifier
{

    public function __construct(private ScopeConfigInterface $scopeConfig) {}

    public function verify(string $rawBody, string $providedB64): bool
    {
        $secret = (string)$this->scopeConfig->getValue('agentic/security/shared_secret', ScopeInterface::SCOPE_STORE);
        if ($secret === '' || $providedB64 === '') {
            return false;
        }

        $calc = base64_encode(hash_hmac('sha256', $rawBody, $secret, true));
        // Constant-time compare
        if (strlen($calc) !== strlen($providedB64)) {
            return false;
        }
        $res = 0;
        for ($i=0; $i<strlen($calc); $i++) {
            $res |= (ord($calc[$i]) ^ ord($providedB64[$i]));
        }
        return $res === 0;
    }
}
