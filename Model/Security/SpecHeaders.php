<?php

namespace MaxMage\AgenticCommerce\Model\Security;

final class SpecHeaders
{
    public string $authorization = '';
    public string $acceptLanguage = '';
    public string $userAgent = '';
    public string $idempotencyKey = '';
    public string $requestId = '';
    public string $contentType = '';
    public string $signature = '';
    public string $timestamp = '';
    public string $apiVersion = '';

    public static function fromRequest(\Magento\Framework\App\RequestInterface $req): self
    {
        $h = new self();
        $h->authorization   = (string)$req->getHeader('Authorization');
        $h->acceptLanguage  = (string)$req->getHeader('Accept-Language');
        $h->userAgent       = (string)$req->getHeader('User-Agent');
        $h->idempotencyKey  = (string)$req->getHeader('Idempotency-Key');
        $h->requestId       = (string)$req->getHeader('Request-Id');
        $h->contentType     = (string)$req->getHeader('Content-Type');
        $h->signature       = (string)$req->getHeader('Signature');
        $h->timestamp       = (string)$req->getHeader('Timestamp');
        $h->apiVersion      = (string)$req->getHeader('API-Version');
        return $h;
    }
}
