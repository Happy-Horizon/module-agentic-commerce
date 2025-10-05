<?php

namespace MaxMage\AgenticCommerce\Model\Idempotency;


use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\CouldNotSaveException;
use MaxMage\AgenticCommerce\Api\IdempotencyRepositoryInterface;
use MaxMage\AgenticCommerce\Api\Data\IdempotencyRecordInterface;
use MaxMage\AgenticCommerce\Model\Idempotency\ResourceModel\Idempotency as IdempotencyResource;
use MaxMage\AgenticCommerce\Model\Idempotency\Idempotency;
use MaxMage\AgenticCommerce\Model\Idempotency\IdempotencyFactory;

class IdempotencyRepository implements IdempotencyRepositoryInterface
{
    public function __construct(
        private readonly IdempotencyFactory $idempotencyFactory,
        private readonly IdempotencyResource $idempotencyResource
    ) {}

    public function getByKey(string $idempotencyKey): ?IdempotencyRecordInterface
    {
        $record = $this->idempotencyFactory->create();
        $this->idempotencyResource->load($record, $idempotencyKey, IdempotencyRecordInterface::KEY);
        return $record->getId() ? $record : null;
    }

    public function saveResponse(
        string $idempotencyKey,
        string $httpMethod,
        string $requestPath,
        string $bodySha256,
        int $statusCode,
        array $responsePayload
    ): IdempotencyRecordInterface {
        $existing = $this->getByKey($idempotencyKey);
        $responseJson = json_encode($responsePayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($existing) {
            $mismatch =
                $existing->getMethod()   !== strtoupper($httpMethod) ||
                $existing->getPath()     !== $requestPath ||
                $existing->getBodyHash() !== $bodySha256;

            if ($mismatch) {
                throw new AlreadyExistsException(__('Idempotency-Key reuse with a different request.'));
            }

            $existing->setStatusCode($statusCode)->setResponseJson($responseJson);
            $this->idempotencyResource->save($existing);
            return $existing;
        }

        $record = $this->idempotencyFactory->create();
        $record->setIdempotencyKey($idempotencyKey)
            ->setMethod($httpMethod)
            ->setPath($requestPath)
            ->setBodyHash($bodySha256)
            ->setStatusCode($statusCode)
            ->setResponseJson($responseJson);

        try {
            $this->idempotencyResource->save($record);
        } catch (\Throwable $e) {
            throw new CouldNotSaveException(__('Could not save idempotency record.'));
        }

        return $record;
    }
}
