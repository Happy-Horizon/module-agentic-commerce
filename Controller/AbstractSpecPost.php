<?php

namespace MaxMage\AgenticCommerce\Controller;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use MaxMage\AgenticCommerce\Model\Security\{SpecHeaders, RequestValidator};
use MaxMage\AgenticCommerce\Model\Idempotency\IdempotencyRepository;

abstract class AbstractSpecPost  implements ActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        protected RequestInterface $request,
        protected JsonFactory $jsonFactory,
        protected RequestValidator $validator,
        protected IdempotencyRepository $idempotencyRepository
    ) {}

    // CSRF: this is an API endpoint (no form_key)
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException { return null; }
    public function validateForCsrf(RequestInterface $request): ?bool { return true; }

    final protected function getRawBody(): string { return (string)$this->request->getContent(); }
    final protected function getJsonBody(): array { $raw = $this->getRawBody(); return $raw !== '' ? (json_decode($raw, true) ?: []) : []; }

    /**
     * Validates required headers and returns header DTO. Throws \LocalizedException on errors.
     */
    final protected function validateHeaders(): SpecHeaders
    {
        $h = SpecHeaders::fromRequest($this->request);
        $this->validator->validate($h, $this->getRawBody());
        return $h;
    }

    /**
     * Idempotency short-circuit. If found, returns a Json result; otherwise null.
     */
    protected function replayIfIdempotentHit(SpecHeaders $headers): ?\Magento\Framework\Controller\Result\Json
    {
        $hit = $this->idempotencyRepository->getByKey($headers->idempotencyKey);
        if (!$hit) {
            return null;
        }

        $result = $this->jsonFactory->create();
        $result->setHeader('Idempotency-Key', $headers->idempotencyKey, true);
        $result->setHeader('Request-Id', $headers->requestId, true);
        $result->setHttpResponseCode($hit->getStatusCode());
        $result->setData(json_decode($hit->getResponseJson(), true) ?: []);
        return $result;
    }

    /**
     * Persist response to idempotency cache and echo headers.
     */
    protected function finalizeAndPersist(
        SpecHeaders $headers,
        int $statusCode,
        array $responsePayload
    ): \Magento\Framework\Controller\Result\Json {
        $this->idempotencyRepository->saveResponse(
            idempotencyKey: $headers->idempotencyKey,
            httpMethod:     $this->request->getMethod(),
            requestPath:    $this->request->getPathInfo(),
            bodySha256:     hash('sha256', $this->getRawBody()),
            statusCode:     $statusCode,
            responsePayload:$responsePayload
        );

        $result = $this->jsonFactory->create();
        $result->setHeader('Idempotency-Key', $headers->idempotencyKey, true);
        $result->setHeader('Request-Id', $headers->requestId, true);
        return $result->setHttpResponseCode($statusCode)->setData($responsePayload);
    }
}
