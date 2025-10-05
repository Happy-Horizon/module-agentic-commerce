<?php

namespace MaxMage\AgenticCommerce\Model\Idempotency;

use Magento\Framework\Model\AbstractModel;
use MaxMage\AgenticCommerce\Api\Data\IdempotencyRecordInterface;

class Idempotency extends AbstractModel implements IdempotencyRecordInterface
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\Idempotency::class);
    }

    public function getId(): ?int { return $this->getData(self::ID) ? (int)$this->getData(self::ID) : null; }

    public function getIdempotencyKey(): string { return (string)$this->getData(self::KEY); }
    public function setIdempotencyKey(string $idempotencyKey): self { return $this->setData(self::KEY, $idempotencyKey); }

    public function getMethod(): string { return (string)$this->getData(self::METHOD); }
    public function setMethod(string $httpMethod): self { return $this->setData(self::METHOD, strtoupper($httpMethod)); }

    public function getPath(): string { return (string)$this->getData(self::PATH); }
    public function setPath(string $requestPath): self { return $this->setData(self::PATH, $requestPath); }

    public function getBodyHash(): string { return (string)$this->getData(self::BODY_HASH); }
    public function setBodyHash(string $bodySha256): self { return $this->setData(self::BODY_HASH, $bodySha256); }

    public function getStatusCode(): int { return (int)$this->getData(self::STATUS_CODE); }
    public function setStatusCode(int $statusCode): self { return $this->setData(self::STATUS_CODE, $statusCode); }

    public function getResponseJson(): string { return (string)$this->getData(self::RESPONSE_JSON); }
    public function setResponseJson(string $responseJson): self { return $this->setData(self::RESPONSE_JSON, $responseJson); }
}
