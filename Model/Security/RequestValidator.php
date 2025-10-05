<?php

namespace MaxMage\AgenticCommerce\Model\Security;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class RequestValidator
{

    public function __construct(
        private ScopeConfigInterface $scopeConfig,
        private SignatureVerifier $signer
    ) {}

    public function validate(SpecHeaders $h, string $rawBody): void
    {
        // Required headers per spec
        $required = [
            'Authorization'   => $h->authorization,
            'Idempotency-Key' => $h->idempotencyKey,
            'Request-Id'      => $h->requestId,
            'Content-Type'    => $h->contentType,
            'Signature'       => $h->signature,
            'Timestamp'       => $h->timestamp,
            'API-Version'     => $h->apiVersion,
        ];
        foreach ($required as $name => $val) {
            if ($val === '') {
                throw new LocalizedException(__("Missing required header: %1", $name));
            }
        }
        if (stripos($h->contentType, 'application/json') !== 0) {
            throw new LocalizedException(__('Content-Type must be application/json'));
        }

        // API Version
        $expectedVersion = (string)$this->scopeConfig->getValue('agentic/security/api_version', ScopeInterface::SCOPE_STORE);
        if ($expectedVersion && $h->apiVersion !== $expectedVersion) {
            throw new LocalizedException(__('Unsupported API-Version'));
        }

        // Timestamp skew (RFC 3339)
        $skew = (int)$this->scopeConfig->getValue('agentic/security/timestamp_skew_seconds', ScopeInterface::SCOPE_STORE) ?: 300;
        $ts = \DateTimeImmutable::createFromFormat(\DateTimeInterface::RFC3339_EXTENDED, $h->timestamp)
            ?: \DateTimeImmutable::createFromFormat(\DateTimeInterface::RFC3339, $h->timestamp);
        if (!$ts) {
            throw new LocalizedException(__('Invalid Timestamp format'));
        }
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
//        if (abs($now->getTimestamp() - $ts->getTimestamp()) > $skew) {
//            throw new LocalizedException(__('Timestamp outside allowed skew'));
//        }

        // Signature over raw body (Base64(HMAC-SHA256(body, secret)))
        if (!$this->signer->verify($rawBody, $h->signature)) {
            throw new LocalizedException(__('Invalid Signature'));
        }

        // Authorization: your policy (e.g., must be Bearer <integration-token> or custom)
        if (stripos($h->authorization, 'Bearer ') !== 0) {
            throw new LocalizedException(__('Invalid Authorization header'));
        }
    }
}
